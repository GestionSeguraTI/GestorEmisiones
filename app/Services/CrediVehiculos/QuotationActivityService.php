<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\CrediVehiculos\QuotationLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class QuotationActivityService
{
    public function record(
        Quotation $quotation,
        ?User $user,
        string $event,
        string $description,
        array $metadata = [],
    ): QuotationLog {
        $connection = $quotation->getConnectionName() ?? 'mysql';
        $userField = Schema::connection($connection)->hasColumn('cot_quotation_logs', 'user_uuid')
            ? 'user_uuid'
            : 'user_id';
        $userValue = $userField === 'user_uuid' ? $user?->uuid : $user?->id;

        return $quotation->logs()->create([
            $userField     => $userValue,
            'event'       => $event,
            'description' => $description,
            'metadata'    => $metadata !== [] ? $metadata : null,
        ]);
    }

    public function recordSiseResult(Quotation $quotation, ?User $user, array $result): QuotationLog
    {
        $policyResponse = (array) ($result['policy_response'] ?? []);
        $policyNumber = $policyResponse['nro_pol']
            ?? config('credivehiculos.sise.policy.fields.nro_pol');
        $sent = (bool) ($result['sent'] ?? false);

        return $this->record(
            quotation: $quotation,
            user: $user,
            event: $sent ? 'sise_sent' : 'sise_failed',
            description: $sent
                ? 'Cotización enviada correctamente a SISE.'
                : 'Falló el envío de la cotización a SISE.',
            metadata: [
                'policy_number' => $policyNumber,
                'status'        => $result['status'] ?? null,
                'message'       => $result['message'] ?? null,
            ],
        );
    }

    public function recordStatusChange(
        Quotation $quotation,
        ?User $user,
        ?string $fromStatus,
        string $toStatus,
        string $trigger,
        array $metadata = [],
    ): QuotationLog {
        return $this->record(
            quotation: $quotation,
            user: $user,
            event: 'status_changed',
            description: "Estado actualizado a {$toStatus}.",
            metadata: array_merge([
                'from_status' => $fromStatus,
                'to_status'   => $toStatus,
                'trigger'     => $trigger,
            ], $metadata),
        );
    }

    public function entries(Quotation $quotation): Collection
    {
        $userColumns = ($quotation->getConnectionName() ?? 'mysql') === 'mysql'
            ? 'user:uuid,name'
            : 'user:id,name';

        return $quotation->logs()
            ->with($userColumns)
            ->get()
            ->map(fn (QuotationLog $log) => [
                'id'          => $log->id,
                'event'       => $log->event,
                'description' => $log->description,
                'metadata'    => $log->metadata ?? [],
                'user'        => $log->user?->name,
                'created_at'  => $log->created_at?->toISOString(),
            ]);
    }
}
