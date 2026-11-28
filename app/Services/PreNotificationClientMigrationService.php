<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\Client;
use App\Models\PreNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PreNotificationClientMigrationService
{
    /**
     * @param callable|null $report function(string $level, string $message): void
     */
    public function migrate(int $fromId = 27, int $chunkSize = 200, ?callable $report = null): array
    {
        $summary = [
            'from_id'                     => $fromId,
            'chunk_size'                  => $chunkSize,
            'total_scanned'               => 0,
            'total_processed'             => 0,
            'skipped_invalid_document'    => 0,
            'clients_created'             => 0,
            'clients_reused'              => 0,
            'clients_updated'             => 0,
            'pre_notifications_updated'   => 0,
            'cases_updated'               => 0,
            'duplicate_client_documents'  => 0,
            'errors'                      => 0,
            'started_at'                  => now()->toDateTimeString(),
            'finished_at'                 => null,
        ];

        PreNotification::query()
            ->where('id', '>', $fromId)
            ->orderBy('id')
            ->chunkById($chunkSize, function (EloquentCollection $chunk) use (&$summary, $report) {
                $summary['total_scanned'] += $chunk->count();

                $documentsByPreId = [];
                $documents = [];

                foreach ($chunk as $pre) {
                    $document = $this->normalizeDocument($pre->document ?? null);

                    if ($document === null) {
                        $summary['skipped_invalid_document']++;
                        $this->report(
                            $report,
                            'warn',
                            "PreNotification #{$pre->id} omitida: document vacío o inválido."
                        );
                        continue;
                    }

                    $documentsByPreId[$pre->id] = $document;
                    $documents[] = $document;
                }

                $clientsByDocument = $this->loadExistingClientsByDocument($documents, $summary, $report);

                foreach ($chunk as $pre) {
                    $document = $documentsByPreId[$pre->id] ?? null;

                    if ($document === null) {
                        continue;
                    }

                    try {
                        $this->migratePreNotification(
                            $pre,
                            $document,
                            $clientsByDocument,
                            $summary,
                            $report
                        );
                    } catch (Throwable $e) {
                        $summary['errors']++;

                        Log::error('Error migrando pre_notification a client', [
                            'pre_notification_id' => $pre->id,
                            'document'            => $pre->document,
                            'error'               => $e->getMessage(),
                        ]);

                        $this->report(
                            $report,
                            'error',
                            "Error en PreNotification #{$pre->id}: {$e->getMessage()}"
                        );
                    }
                }
            }, 'id');

        $summary['finished_at'] = now()->toDateTimeString();

        return $summary;
    }

    /**
     * @param array<string, Client> $clientsByDocument
     */
    private function migratePreNotification(
        PreNotification $pre,
        string $document,
        array &$clientsByDocument,
        array &$summary,
        ?callable $report = null
    ): void {
        DB::transaction(function () use ($pre, $document, &$clientsByDocument, &$summary, $report) {
            $client = $clientsByDocument[$document] ?? null;

            if (! $client) {
                $candidates = Client::query()
                    ->where('identification', $document)
                    ->orderBy('id')
                    ->get();

                if ($candidates->count() > 1) {
                    $summary['duplicate_client_documents']++;
                    $this->report(
                        $report,
                        'warn',
                        "Documento {$document} tiene {$candidates->count()} clientes; se reutiliza Client #{$candidates->first()->id}."
                    );
                }

                $client = $candidates->first();

                if ($client) {
                    $summary['clients_reused']++;
                } else {
                    $client = Client::create([
                        'identification' => $document,
                        'name'           => $this->normalizeName($pre->name ?? null),
                        'email'          => $this->normalizeEmail($pre->email ?? null),
                        'phone'          => $this->normalizePhone($pre->phone ?? null),
                    ]);

                    $summary['clients_created']++;

                    $this->report(
                        $report,
                        'info',
                        "Client #{$client->id} creado desde PreNotification #{$pre->id} (document: {$document})."
                    );
                }

                $clientsByDocument[$document] = $client;
            } else {
                $summary['clients_reused']++;
            }

            $clientUpdates = $this->buildClientUpdatesFromPreNotification($client, $pre);

            if (! empty($clientUpdates)) {
                $client->update($clientUpdates);
                $summary['clients_updated']++;
            }

            if ((int) $pre->user_id !== (int) $client->id) {
                $pre->update(['user_id' => $client->id]);
                $summary['pre_notifications_updated']++;
            }

            $updatedCases = CaseModel::query()
                ->where('pre_notification_id', $pre->id)
                ->where(function ($query) use ($client) {
                    $query->whereNull('client_id')
                        ->orWhere('client_id', '!=', $client->id);
                })
                ->update(['client_id' => $client->id]);

            $summary['cases_updated'] += $updatedCases;
            $summary['total_processed']++;
        });
    }

    /**
     * @param array<int, string> $documents
     * @return array<string, Client>
     */
    private function loadExistingClientsByDocument(array $documents, array &$summary, ?callable $report = null): array
    {
        $documents = array_values(array_unique(array_filter($documents)));

        if (empty($documents)) {
            return [];
        }

        $clients = Client::query()
            ->whereIn('identification', $documents)
            ->orderBy('id')
            ->get();

        $grouped = [];

        foreach ($clients as $client) {
            $doc = (string) $client->identification;
            $grouped[$doc] ??= [];
            $grouped[$doc][] = $client;
        }

        $result = [];

        foreach ($grouped as $doc => $items) {
            if (count($items) > 1) {
                $summary['duplicate_client_documents']++;
                $this->report(
                    $report,
                    'warn',
                    "Documento {$doc} con duplicados en clients (".count($items).'); se reutiliza Client #'.$items[0]->id
                );
            }

            $result[$doc] = $items[0];
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function buildClientUpdatesFromPreNotification(Client $client, PreNotification $pre): array
    {
        $updates = [];

        $incomingName = $this->normalizeName($pre->name ?? null);
        if ($incomingName !== null && $incomingName !== $client->name) {
            $updates['name'] = $incomingName;
        }

        $incomingEmail = $this->normalizeEmail($pre->email ?? null);
        if ($incomingEmail !== null && $incomingEmail !== $client->email) {
            $updates['email'] = $incomingEmail;
        }

        $incomingPhone = $this->normalizePhone($pre->phone ?? null);
        if ($incomingPhone !== null && $incomingPhone !== $client->phone) {
            $updates['phone'] = $incomingPhone;
        }

        return $updates;
    }

    private function normalizeDocument(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        $value = preg_replace('/\s+/', '', $value) ?? '';
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $invalidMarkers = ['-', 'N/A', 'NA', 'NULL', 'NONE', 'S/N'];
        if (in_array(strtoupper($value), $invalidMarkers, true)) {
            return null;
        }

        if (strlen($value) > 20) {
            return null;
        }

        return $value;
    }

    private function normalizeName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        if ($value === '') {
            return null;
        }

        return $value;
    }

    private function normalizeEmail(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = strtolower(trim($value));

        if ($value === '') {
            return null;
        }

        if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $value;
    }

    private function normalizePhone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (strlen($value) > 30) {
            return substr($value, 0, 30);
        }

        return $value;
    }

    /**
     * @param callable|null $report function(string $level, string $message): void
     */
    private function report(?callable $report, string $level, string $message): void
    {
        if ($report) {
            $report($level, $message);
        }
    }
}
