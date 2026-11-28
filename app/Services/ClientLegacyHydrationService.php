<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;

class ClientLegacyHydrationService
{
    public const STEP_TYPES = 'types';

    public const STEP_NAMES = 'names';

    public function __construct(
        private readonly ClientDisplayNameService $names,
        private readonly ClientIdentificationClassifier $classifier,
    ) {}

    /**
     * Aplica en memoria: tipo de identificación/persona y corte de nombres.
     * Pensado para reutilizarlo en imports, feeds o un cliente suelto.
     *
     * @param  array<int, string>  $steps
     * @return array{changed: bool, names: bool, types: bool, identification_type: ?string, person_kind: ?string}
     */
    public function hydrate(Client $client, array $steps = [self::STEP_TYPES, self::STEP_NAMES]): array
    {
        $classified = $this->classifier->classify($client->identification);
        $typesChanged = false;
        $namesChanged = false;

        if (in_array(self::STEP_TYPES, $steps, true)) {
            $typesChanged = $this->classifier->applyTo($client);
        }

        if (in_array(self::STEP_NAMES, $steps, true) && $this->shouldSplitNames($client, $classified)) {
            $namesChanged = $this->names->hydrateFromLegacyName($client);
        }

        return [
            'changed' => $typesChanged || $namesChanged,
            'names' => $namesChanged,
            'types' => $typesChanged,
            'identification_type' => $classified['identification_type'] ?? null,
            'person_kind' => $classified['person_kind'] ?? null,
        ];
    }

    /**
     * Hidrata un arreglo de importación (Excel) y devuelve los campos de cliente listos para persistir.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function hydrateAttributes(array $attributes): array
    {
        $client = new Client($attributes);
        $this->hydrate($client);

        foreach ([
            'name',
            'first_name',
            'middle_name',
            'first_surname',
            'second_surname',
            'identification_type_id',
            'person_type_id',
        ] as $field) {
            $attributes[$field] = $client->{$field};
        }

        return $attributes;
    }

    /**
     * Hidrata y guarda un cliente. No toca updated_at salvo que se pida.
     *
     * @param  array<int, string>  $steps
     * @return array{changed: bool, names: bool, types: bool, identification_type: ?string, person_kind: ?string}
     */
    public function persist(Client $client, array $steps = [self::STEP_TYPES, self::STEP_NAMES], bool $touchTimestamps = false): array
    {
        $result = $this->hydrate($client, $steps);

        if ($result['changed']) {
            $client->timestamps = $touchTimestamps;
            $client->save();
        }

        return $result;
    }

    /**
     * Recorre el query (por defecto todos los clients) y aplica hydrate.
     *
     * @param  array<int, string>  $steps
     * @param  callable(Client, array{changed: bool, names: bool, types: bool, identification_type: ?string, person_kind: ?string}): void|null  $onChanged
     * @return array{updated: int, skipped: int, names: int, types: int}
     */
    public function processAll(
        ?Builder $query = null,
        bool $dryRun = false,
        int $chunk = 200,
        array $steps = [self::STEP_TYPES, self::STEP_NAMES],
        ?callable $onChanged = null,
    ): array {
        $stats = [
            'updated' => 0,
            'skipped' => 0,
            'names' => 0,
            'types' => 0,
        ];

        ($query ?? Client::query())
            ->with('personType')
            ->orderBy('id')
            ->chunkById(max(1, $chunk), function ($clients) use ($dryRun, $steps, $onChanged, &$stats) {
                foreach ($clients as $client) {
                    $result = $this->hydrate($client, $steps);

                    if (! $result['changed']) {
                        $stats['skipped']++;
                        continue;
                    }

                    $stats['updated']++;
                    $stats['names'] += $result['names'] ? 1 : 0;
                    $stats['types'] += $result['types'] ? 1 : 0;

                    if ($onChanged !== null) {
                        $onChanged($client, $result);
                    }

                    if (! $dryRun) {
                        $client->timestamps = false;
                        $client->save();
                    }
                }
            });

        return $stats;
    }

    /**
     * @param  array{identification_type: string, person_kind: string|null}|null  $classified
     */
    private function shouldSplitNames(Client $client, ?array $classified): bool
    {
        if (($classified['person_kind'] ?? null) === 'juridica') {
            return false;
        }

        $juridicaId = $this->classifier->personTypeId('juridica');

        return ! ($juridicaId && (int) $client->person_type_id === (int) $juridicaId);
    }
}
