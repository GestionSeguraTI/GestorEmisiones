<?php

namespace App\Services\General;

use App\Models\General\Agency;
use App\Models\General\AgencyProductGoalItem;
use App\Models\General\AgencyProductGoalVersion;
use App\Models\Product\Product;
use App\Services\Cotizador\CotizadorProductService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgencyProductGoalService
{
    public function __construct(private readonly CotizadorProductService $products) {}

    public function productOptions(): Collection
    {
        return $this->products->goalOptions()->values();
    }

    public function productIdsForAgenciesInPeriod(array|Collection $agencyIds, CarbonImmutable $period): Collection
    {
        $agencyIds = collect($agencyIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($agencyIds->isEmpty()) {
            return collect();
        }

        $versions = AgencyProductGoalVersion::on('mysql')
            ->whereIn('agency_id', $agencyIds)
            ->where(function ($query) use ($period): void {
                $query->where('effective_year', '<', (int) $period->year)
                    ->orWhere(function ($query) use ($period): void {
                        $query->where('effective_year', (int) $period->year)
                            ->where('effective_month', '<=', (int) $period->month);
                    });
            })
            ->orderBy('agency_id')
            ->orderByDesc('effective_year')
            ->orderByDesc('effective_month')
            ->orderByDesc('id')
            ->get(['id', 'agency_id'])
            ->unique('agency_id')
            ->pluck('id');

        if ($versions->isEmpty()) {
            return collect();
        }

        return AgencyProductGoalItem::on('mysql')
            ->whereIn('version_id', $versions)
            ->distinct()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    public function versionsForAgency(?int $agencyId): array
    {
        if (! $agencyId || ! $this->isLeafAgency($agencyId)) {
            return [];
        }

        $versions = AgencyProductGoalVersion::on('mysql')
            ->where('agency_id', $agencyId)
            ->with('items')
            ->orderByDesc('effective_year')
            ->orderByDesc('effective_month')
            ->orderByDesc('id')
            ->get();

        $productIds = $versions->flatMap(fn (AgencyProductGoalVersion $version) => $version->items->pluck('product_id'))
            ->unique()
            ->values();
        $productNames = $productIds->isEmpty()
            ? collect()
            : Product::on('core')->whereIn('id', $productIds)->pluck('name', 'id');
        $availableProductIds = $this->productOptions()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $currentMonth = CarbonImmutable::now()->startOfMonth();

        return $versions->map(function (AgencyProductGoalVersion $version) use ($productNames, $availableProductIds, $currentMonth): array {
            $start = CarbonImmutable::createFromDate(
                (int) $version->effective_year,
                (int) $version->effective_month,
                1
            )->startOfMonth();
            $validTo = $version->valid_to ? CarbonImmutable::parse($version->valid_to) : null;
            $isCurrent = $validTo === null;
            $rangeLabel = $validTo
                ? 'No vigente · Aplicó desde '.$this->monthLabel($start).' hasta '.$this->monthLabel($validTo)
                : 'Vigente desde '.$this->monthLabel($start).' (aplica hasta nuevo cambio)';

            if ($start->greaterThan($currentMonth)) {
                $status = $isCurrent ? 'Vigente desde '.$this->monthLabel($start) : 'Programada';
            } else {
                $status = $isCurrent ? 'Vigente' : 'No vigente';
            }

            $items = $version->items->map(fn ($item): array => [
                'id'           => (int) $item->id,
                'product_id'   => (int) $item->product_id,
                'product_name' => $productNames->get($item->product_id) ?? 'Producto #'.$item->product_id,
                'target_units' => (int) $item->target_units,
                'available'    => in_array((int) $item->product_id, $availableProductIds, true),
            ])->values();

            return [
                'id'              => (int) $version->id,
                'effective_year'  => (int) $version->effective_year,
                'effective_month' => (int) $version->effective_month,
                'period_label'    => $this->monthLabel($start),
                'valid_to'        => $validTo?->toDateString(),
                'is_current'      => $isCurrent,
                'status'          => $status,
                'range_label'     => $rangeLabel,
                'items'           => $items,
                'total_units'     => $items->sum('target_units'),
            ];
        })->all();
    }

    public function create(int $agencyId, array $data): AgencyProductGoalVersion
    {
        $this->assertLeafAgency($agencyId);
        $this->assertProductsAreAllowed($data['items'] ?? []);
        $newPeriodKey = $this->periodKey((int) $data['effective_year'], (int) $data['effective_month']);

        return DB::connection('mysql')->transaction(function () use ($agencyId, $data, $newPeriodKey): AgencyProductGoalVersion {
            Agency::on('mysql')->whereKey($agencyId)->lockForUpdate()->firstOrFail();
            $latest = $this->latestVersion($agencyId, true);

            if ($latest && $newPeriodKey <= $this->periodKey($latest->effective_year, $latest->effective_month)) {
                throw ValidationException::withMessages([
                    'effective_month' => 'La nueva vigencia debe ser posterior al último período registrado para esta agencia.',
                ]);
            }

            $version = AgencyProductGoalVersion::on('mysql')->create([
                'agency_id'       => $agencyId,
                'effective_year'  => $data['effective_year'],
                'effective_month' => $data['effective_month'],
            ]);

            $version->items()->createMany($this->normalizeItems($data['items'] ?? []));
            $this->recalculateValidity($agencyId);

            return $version->fresh('items');
        });
    }

    public function update(int $agencyId, int $versionId, array $data): AgencyProductGoalVersion
    {
        $this->assertLeafAgency($agencyId);
        $version = AgencyProductGoalVersion::on('mysql')
            ->where('agency_id', $agencyId)
            ->with('items')
            ->findOrFail($versionId);

        $this->assertProductsAreAllowed($data['items'] ?? [], $version);

        $duplicatePeriod = AgencyProductGoalVersion::on('mysql')
            ->where('agency_id', $agencyId)
            ->where('id', '!=', $versionId)
            ->where('effective_year', $data['effective_year'])
            ->where('effective_month', $data['effective_month'])
            ->exists();

        if ($duplicatePeriod) {
            throw ValidationException::withMessages([
                'effective_month' => 'Ya existe una vigencia para ese mes y año en esta agencia.',
            ]);
        }

        return DB::connection('mysql')->transaction(function () use ($agencyId, $version, $data): AgencyProductGoalVersion {
            $version->update([
                'effective_year'  => $data['effective_year'],
                'effective_month' => $data['effective_month'],
            ]);
            $version->items()->delete();
            $version->items()->createMany($this->normalizeItems($data['items'] ?? []));
            $this->recalculateValidity($agencyId);

            return $version->fresh('items');
        });
    }

    public function delete(int $agencyId, int $versionId): void
    {
        $version = AgencyProductGoalVersion::on('mysql')
            ->where('agency_id', $agencyId)
            ->findOrFail($versionId);

        DB::connection('mysql')->transaction(function () use ($agencyId, $version): void {
            $version->delete();
            $this->recalculateValidity($agencyId);
        });
    }

    private function assertLeafAgency(int $agencyId): Agency
    {
        $agency = Agency::on('mysql')->findOrFail($agencyId);
        if ($agency->children()->exists()) {
            throw ValidationException::withMessages([
                'agency' => 'Las agencias padre no admiten configuración de metas.',
            ]);
        }

        return $agency;
    }

    private function isLeafAgency(int $agencyId): bool
    {
        $agency = Agency::on('mysql')->find($agencyId);

        return $agency !== null && ! $agency->children()->exists();
    }

    private function assertProductsAreAllowed(array $items, ?AgencyProductGoalVersion $version = null): void
    {
        $allowedIds = $this->productOptions()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $previouslyAssignedIds = $version?->items->pluck('product_id')->map(fn ($id) => (int) $id)->all() ?? [];
        $allowedIds = array_unique([...$allowedIds, ...$previouslyAssignedIds]);
        $invalidIds = collect($items)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => in_array($id, $allowedIds, true));

        if ($invalidIds->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Uno o más productos no pertenecen al sponsor AFS configurado o ya no están disponibles.',
            ]);
        }
    }

    private function latestVersion(int $agencyId, bool $lockForUpdate = false): ?AgencyProductGoalVersion
    {
        return AgencyProductGoalVersion::on('mysql')
            ->where('agency_id', $agencyId)
            ->orderByDesc('effective_year')
            ->orderByDesc('effective_month')
            ->when($lockForUpdate, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    private function recalculateValidity(int $agencyId): void
    {
        $versions = AgencyProductGoalVersion::on('mysql')
            ->where('agency_id', $agencyId)
            ->orderBy('effective_year')
            ->orderBy('effective_month')
            ->orderBy('id')
            ->get();

        foreach ($versions as $index => $version) {
            $next = $versions->get($index + 1);
            $validTo = $next
                ? CarbonImmutable::createFromDate((int) $next->effective_year, (int) $next->effective_month, 1)
                    ->startOfMonth()
                    ->subDay()
                    ->toDateString()
                : null;

            if ($version->valid_to?->toDateString() !== $validTo) {
                $version->valid_to = $validTo;
                $version->save();
            }
        }
    }

    private function normalizeItems(array $items): array
    {
        return collect($items)
            ->map(fn (array $item): array => [
                'product_id'   => (int) $item['product_id'],
                'target_units' => (int) $item['target_units'],
            ])
            ->all();
    }

    private function periodKey(int $year, int $month): int
    {
        return ($year * 100) + $month;
    }

    private function monthLabel(CarbonImmutable $date): string
    {
        $label = $date->locale('es')->translatedFormat('F Y');

        return mb_convert_case($label, MB_CASE_TITLE, 'UTF-8');
    }
}
