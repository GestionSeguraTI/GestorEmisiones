<?php

namespace App\Services;

use App\Models\General\Agency;
use App\Models\General\AgencyExecutiveAssignment;
use App\Models\General\Executive;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AgencyService
{
    public function options(?string $connectionName = null, ?string $asOf = null): Collection
    {
        if ($connectionName === 'mysql') {
            $agencyIds = $this->assignedAgencyIds(
                auth()->user()?->identificacion,
                $asOf ?? today()->toDateString(),
            );

            return Agency::on('mysql')
                ->whereNull('deleted_at')
                ->whereIn('id', $agencyIds)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        $query = $connectionName ? Agency::on($connectionName) : Agency::query();

        return $query
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function userCanSelect(int $agencyId, ?string $connectionName = null, ?string $asOf = null): bool
    {
        if ($connectionName !== 'mysql') {
            return true;
        }

        return $this->assignedAgencyIds(
            auth()->user()?->identificacion,
            $asOf ?? today()->toDateString(),
        )->contains($agencyId);
    }

    public function assignedAgencyIdsForCurrentUser(?string $asOf = null): Collection
    {
        return $this->assignedAgencyIds(
            auth()->user()?->identificacion,
            $asOf ?? today()->toDateString(),
        );
    }

    private function assignedAgencyIds(?string $identification, string $asOf): Collection
    {
        $identification = trim((string) $identification);
        if ($identification === '') {
            return collect();
        }

        $executiveId = Executive::on('mysql')
            ->where('cedula', $identification)
            ->value('id');

        if (! $executiveId) {
            return collect();
        }

        return AgencyExecutiveAssignment::on('mysql')
            ->activeAt($asOf)
            ->where('executive_id', $executiveId)
            ->whereIn('agency_id', Agency::on('mysql')->select('id')->whereNull('deleted_at'))
            ->distinct()
            ->pluck('agency_id');
    }

    public function filters(array $filters): array
    {
        return [
            'q' => isset($filters['q']) ? trim((string) $filters['q']) : null,
        ];
    }

    public function query(array $filters): Builder
    {
        $filters = $this->filters($filters);

        return Agency::query()
            ->select(['id', 'name', 'latitud', 'longitud', 'bank_code', 'updated_at'])
            ->when($filters['q'], function (Builder $query, string $search) {
                $query->where(function (Builder $where) use ($search) {
                    $where->where('name', 'like', "%{$search}%")
                        ->orWhere('bank_code', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->orderBy('id');
    }

    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->query($filters)
            ->paginate($perPage)
            ->withQueryString();
    }

    public function items(array $filters): Collection
    {
        return $this->query($filters)->get();
    }
}
