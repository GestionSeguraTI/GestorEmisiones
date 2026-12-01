<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AgencyProductGoalTargetsSeeder extends Seeder
{
    /**
     * Metas iniciales para agencias hoja. El período es explícito para que una
     * reejecución del seeder no cree versiones en meses distintos.
     */
    private const GOALS = [
        [
            'agency_root' => 'EEUU',
            'product_identifier' => 'AFS-SEPREVI-EEUU',
            'effective_year' => 2026,
            'effective_month' => 1,
            'target_units' => 1,
        ],
        [
            'agency_root' => 'ESPANA',
            'product_identifier' => 'AFS-SEPREVI-ESPANA',
            'effective_year' => 2026,
            'effective_month' => 1,
            'target_units' => 1,
        ],
    ];

    public function run(): void
    {
        $afs = DB::connection('mysql');
        $identifiers = collect(self::GOALS)->pluck('product_identifier')->unique()->all();
        $products = DB::connection('core')
            ->table('pro_products')
            ->whereIn('identifier', $identifiers)
            ->get(['id', 'identifier'])
            ->groupBy('identifier');

        foreach ($identifiers as $identifier) {
            if ($products->get($identifier, collect())->count() !== 1) {
                throw new RuntimeException("Se esperaba exactamente un producto Core con identifier [{$identifier}].");
            }
        }

        $afs->transaction(function () use ($afs, $products): void {
            $agencies = $afs->table('agencies')
                ->whereNull('deleted_at')
                ->get(['id', 'name', 'parent_agency_id']);
            $children = $agencies->groupBy(fn ($agency) => $agency->parent_agency_id ?? 0);
            $now = now();

            foreach (self::GOALS as $goal) {
                $roots = $agencies
                    ->whereNull('parent_agency_id')
                    ->where('name', $goal['agency_root'])
                    ->values();

                if ($roots->count() !== 1) {
                    throw new RuntimeException("Se esperaba exactamente una agencia raíz [{$goal['agency_root']}].");
                }

                $leafIds = $this->leafAgencyIds((int) $roots->first()->id, $children);
                if ($leafIds === []) {
                    throw new RuntimeException("La agencia raíz [{$goal['agency_root']}] no tiene agencias hoja activas.");
                }

                $productId = (int) $products->get($goal['product_identifier'])->first()->id;
                $versionRows = collect($leafIds)->map(fn (int $agencyId): array => [
                    'agency_id' => $agencyId,
                    'effective_year' => $goal['effective_year'],
                    'effective_month' => $goal['effective_month'],
                    'valid_to' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                $afs->table('agency_product_goal_versions')->upsert(
                    $versionRows,
                    ['agency_id', 'effective_year', 'effective_month'],
                    ['updated_at'],
                );

                $versionIds = $afs->table('agency_product_goal_versions')
                    ->whereIn('agency_id', $leafIds)
                    ->where('effective_year', $goal['effective_year'])
                    ->where('effective_month', $goal['effective_month'])
                    ->pluck('id', 'agency_id');

                $itemRows = collect($leafIds)->map(fn (int $agencyId): array => [
                    'version_id' => (int) $versionIds[$agencyId],
                    'product_id' => $productId,
                    'target_units' => $goal['target_units'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                $afs->table('agency_product_goal_items')->upsert(
                    $itemRows,
                    ['version_id', 'product_id'],
                    ['target_units', 'updated_at'],
                );
            }
        });
    }

    /** @return list<int> */
    private function leafAgencyIds(int $rootId, $children): array
    {
        $leafIds = [];
        $pending = [$rootId];

        while ($pending !== []) {
            $parentId = array_pop($pending);
            $directChildren = $children->get($parentId, collect());

            if ($directChildren->isEmpty()) {
                if ($parentId !== $rootId) {
                    $leafIds[] = $parentId;
                }
                continue;
            }

            foreach ($directChildren as $child) {
                $pending[] = (int) $child->id;
            }
        }

        sort($leafIds);

        return $leafIds;
    }
}
