<?php

namespace App\Services\General;

use App\Models\General\Agency;
use App\Models\General\AgencyExecutiveAssignment;
use App\Models\General\Executive;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgencyOrganizationService
{
    public function __construct(private readonly ?string $connectionName = null) {}

    public function connection(?string $connectionName = null): string
    {
        return $connectionName ?? $this->connectionName ?? 'mysql';
    }

    public function agencies(array $filters = [], ?string $connectionName = null): LengthAwarePaginator
    {
        $connection = $this->connection($connectionName);
        $date = $filters['as_of'] ?? today()->toDateString();
        $search = trim((string) ($filters['q'] ?? ''));
        $sort = in_array($filters['sort_by'] ?? null, ['name', 'bank_code', 'updated_at'], true) ? $filters['sort_by'] : 'name';
        $direction = ($filters['sort_direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        return Agency::on($connection)
            ->select(['id', 'parent_agency_id', 'name', 'bank_code', 'latitud', 'longitud', 'updated_at'])
            ->selectSub(AgencyExecutiveAssignment::on($connection)
                ->selectRaw('COUNT(DISTINCT executive_id)')
                ->whereColumn('agency_id', 'agencies.id')
                ->activeAt($date), 'executives_count')
            ->selectSub(Agency::on($connection)->selectRaw('COUNT(*)')
                ->whereColumn('parent_agency_id', 'agencies.id')->whereNull('deleted_at'), 'children_count')
            ->whereNull('deleted_at')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $builder) => $builder
                ->where('name', 'like', "%{$search}%")
                ->orWhere('bank_code', 'like', "%{$search}%")))
            ->orderBy($sort, $direction)->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();
    }

    public function agencyOptions(?string $connectionName = null): Collection
    {
        return Agency::on($this->connection($connectionName))
            ->whereNull('deleted_at')->orderBy('name')->orderBy('id')
            ->get(['id', 'parent_agency_id', 'name', 'bank_code']);
    }

    public function tree(string $date, ?string $connectionName = null): Collection
    {
        $connection = $this->connection($connectionName);
        $agencies = $this->agencyOptions($connection);
        $counts = AgencyExecutiveAssignment::on($connection)
            ->activeAt($date)->whereIn('agency_id', $agencies->pluck('id'))
            ->select('agency_id')->selectRaw('COUNT(DISTINCT executive_id) AS executives_count')
            ->groupBy('agency_id')->pluck('executives_count', 'agency_id');

        $nodes = $agencies->keyBy('id')->map(fn (Agency $agency): array => [
            'id' => $agency->id,
            'parent_agency_id' => $agency->parent_agency_id,
            'name' => $agency->name,
            'bank_code' => $agency->bank_code,
            'executives_count' => (int) $counts->get($agency->id, 0),
            'children' => collect(),
        ]);
        $tree = collect();
        foreach ($agencies as $agency) {
            $node = $nodes->get($agency->id);
            $parent = $agency->parent_agency_id ? $nodes->get($agency->parent_agency_id) : null;
            if ($parent) {
                $parent['children']->push($node);
            } else {
                $tree->push($node);
            }
        }

        return $tree;
    }

    public function executives(array $filters = [], ?string $connectionName = null): LengthAwarePaginator
    {
        $connection = $this->connection($connectionName);
        $date = $filters['as_of'] ?? today()->toDateString();
        $search = trim((string) ($filters['q'] ?? ''));
        $page = Executive::on($connection)->select(['id', 'name', 'cedula', 'email'])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $builder) => $builder
                ->where('name', 'like', "%{$search}%")
                ->orWhere('cedula', 'like', "%{$search}%")))
            ->orderBy('name')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        $assignments = AgencyExecutiveAssignment::on($connection)->whereIn('executive_id', $page->getCollection()->pluck('id'))
            ->activeAt($date)->get(['executive_id', 'agency_id']);
        $agencies = Agency::on($connection)->whereIn('id', $assignments->pluck('agency_id')->unique())
            ->get(['id', 'name', 'bank_code'])->keyBy('id');
        $assignmentByExecutive = $assignments->keyBy('executive_id');
        $page->getCollection()->transform(function (Executive $executive) use ($assignmentByExecutive, $agencies): Executive {
            $assignment = $assignmentByExecutive->get($executive->id);
            $agency = $assignment ? $agencies->get($assignment->agency_id) : null;
            $executive->setAttribute('agency_id', $assignment?->agency_id);
            $executive->setAttribute('agency_name', $agency?->name);
            $executive->setAttribute('bank_code', $agency?->bank_code);
            return $executive;
        });
        return $page;
    }

    public function assignedExecutives(int|string|null $agencyId, string $date, array $filters = [], ?string $connectionName = null): LengthAwarePaginator
    {
        $connection = $this->connection($connectionName);
        $ids = $agencyId
            ? AgencyExecutiveAssignment::on($connection)->activeAt($date)->where('agency_id', $agencyId)->pluck('executive_id')
            : collect();
        $search = trim((string) ($filters['q'] ?? ''));
        return Executive::on($connection)->select(['id', 'name', 'cedula', 'email'])
            ->whereIn('id', $ids)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $builder) => $builder
                ->where('name', 'like', "%{$search}%")->orWhere('cedula', 'like', "%{$search}%")))
            ->orderBy('name')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'executives_page')->withQueryString();
    }

    public function executiveHistory(int $executiveId, ?string $date = null, ?string $connectionName = null): array
    {
        $connection = $this->connection($connectionName);
        $executive = Executive::on($connection)->findOrFail($executiveId);
        $history = AgencyExecutiveAssignment::on($connection)->where('executive_id', $executiveId)
            ->with('agency:id,name,bank_code')->orderByDesc('valid_from')->orderByDesc('id')->get()
            ->map(fn (AgencyExecutiveAssignment $assignment): array => [
                'id' => $assignment->id,
                'agency_id' => $assignment->agency_id,
                'agency_name' => $assignment->agency?->name ?? 'Agencia no disponible',
                'bank_code' => $assignment->agency?->bank_code,
                'valid_from' => $assignment->valid_from?->toDateString(),
                'valid_to' => $assignment->valid_to?->toDateString(),
                'is_active' => ($assignment->valid_from === null || $assignment->valid_from->toDateString() <= ($date ?? today()->toDateString()))
                    && ($assignment->valid_to === null || $assignment->valid_to->toDateString() >= ($date ?? today()->toDateString())),
                'created_at' => $assignment->created_at?->format('Y-m-d H:i'),
            ]);
        return ['executive' => $executive->only(['id', 'name', 'cedula', 'email']), 'assignments' => $history->values()->all()];
    }

    public function createAgency(array $data, ?string $connectionName = null): Agency
    {
        $connection = $this->connection($connectionName);
        $this->validateParent(null, $data['parent_agency_id'] ?? null, $connection);
        return Agency::on($connection)->create($data);
    }

    public function updateAgency(int $agencyId, array $data, ?string $connectionName = null): Agency
    {
        $connection = $this->connection($connectionName);
        $agency = Agency::on($connection)->whereNull('deleted_at')->findOrFail($agencyId);
        $this->validateParent($agencyId, $data['parent_agency_id'] ?? null, $connection);
        $agency->fill($data)->save();
        return $agency->refresh();
    }

    private function validateParent(int|string|null $agencyId, int|string|null $parentId, string $connection): void
    {
        if (! $parentId) return;
        $parent = Agency::on($connection)->whereNull('deleted_at')->findOrFail($parentId);
        if ($agencyId === null) return;
        if ((int) $parentId === (int) $agencyId) {
            throw ValidationException::withMessages(['parent_agency_id' => 'Una agencia no puede ser su propia agencia padre.']);
        }
        $descendants = collect([(int) $agencyId]);
        do {
            $children = Agency::on($connection)->whereIn('parent_agency_id', $descendants)->pluck('id');
            $new = $children->diff($descendants);
            $descendants = $descendants->merge($new)->unique()->values();
        } while ($new->isNotEmpty());
        if ($descendants->contains((int) $parent->id)) {
            throw ValidationException::withMessages(['parent_agency_id' => 'No puedes mover una agencia dentro de sí misma o de sus descendientes.']);
        }
    }

    public function createExecutive(array $data, ?string $connectionName = null): Executive
    {
        $connection = $this->connection($connectionName);
        return DB::connection($connection)->transaction(function () use ($data, $connection): Executive {
            $executive = Executive::on($connection)->create(collect($data)->only(['name', 'cedula', 'email'])->all());
            $this->assignExecutive($executive->id, (int) $data['agency_id'], $data['valid_from'] ?? null, (bool) ($data['cover_all_dates'] ?? false), $connection);
            return $executive;
        });
    }

    public function updateExecutive(int $executiveId, array $data, ?string $connectionName = null): Executive
    {
        $connection = $this->connection($connectionName);
        return DB::connection($connection)->transaction(function () use ($executiveId, $data, $connection): Executive {
            $executive = Executive::on($connection)->lockForUpdate()->findOrFail($executiveId);
            $executive->fill(collect($data)->only(['name', 'cedula', 'email'])->all())->save();
            if (array_key_exists('agency_id', $data)) {
                $this->assignExecutive($executiveId, (int) $data['agency_id'], $data['valid_from'] ?? null, (bool) ($data['cover_all_dates'] ?? false), $connection);
            }
            return $executive->refresh();
        });
    }

    public function moveExecutive(int $executiveId, int $agencyId, string $validFrom, ?string $connectionName = null): AgencyExecutiveAssignment
    {
        $connection = $this->connection($connectionName);
        return DB::connection($connection)->transaction(function () use ($executiveId, $agencyId, $validFrom, $connection): AgencyExecutiveAssignment {
            Executive::on($connection)->lockForUpdate()->findOrFail($executiveId);
            return $this->assignExecutive($executiveId, $agencyId, $validFrom, false, $connection);
        });
    }

    private function assignExecutive(int $executiveId, int $agencyId, ?string $validFrom, bool $allDates, string $connection): AgencyExecutiveAssignment
    {
        Agency::on($connection)->whereNull('deleted_at')->lockForUpdate()->findOrFail($agencyId);
        $history = AgencyExecutiveAssignment::on($connection)->where('executive_id', $executiveId)
            ->orderBy('valid_from')->orderBy('id')->lockForUpdate()->get();
        if ($allDates) {
            if ($validFrom || $history->isNotEmpty()) {
                throw ValidationException::withMessages(['cover_all_dates' => 'Solo la primera asignación puede cubrir todas las fechas.']);
            }
            return AgencyExecutiveAssignment::on($connection)->create(['executive_id' => $executiveId, 'agency_id' => $agencyId]);
        }
        if (! $validFrom) {
            throw ValidationException::withMessages(['valid_from' => 'Indica desde qué fecha entra en vigencia la agencia.']);
        }

        $start = CarbonImmutable::parse($validFrom)->startOfDay();
        $active = $history->first(fn (AgencyExecutiveAssignment $item): bool => ($item->valid_from === null || $item->valid_from->lte($start)) && ($item->valid_to === null || $item->valid_to->gte($start)));
        if ($active && (int) $active->agency_id === $agencyId) return $active;
        if ($active) {
            if ($active->valid_from?->toDateString() === $start->toDateString()) {
                $active->agency_id = $agencyId;
                $active->save();
                return $active;
            }
            $active->valid_to = $start->subDay()->toDateString();
            $active->save();
        } else {
            $previous = $history->filter(fn (AgencyExecutiveAssignment $item): bool => $item->valid_to && $item->valid_to->lt($start))->last();
            if ($previous && $previous->valid_to->addDay()->lt($start)) {
                throw ValidationException::withMessages(['valid_from' => 'La fecha dejaría un intervalo sin agencia en el historial.']);
            }
        }
        $next = $history->first(fn (AgencyExecutiveAssignment $item): bool => $item->valid_from && $item->valid_from->gt($start));
        return AgencyExecutiveAssignment::on($connection)->create([
            'executive_id' => $executiveId,
            'agency_id' => $agencyId,
            'valid_from' => $start->toDateString(),
            'valid_to' => $next?->valid_from?->subDay()->toDateString(),
        ]);
    }

    public function deleteAssignment(int $assignmentId, ?string $connectionName = null): void
    {
        AgencyExecutiveAssignment::on($this->connection($connectionName))->findOrFail($assignmentId)->delete();
    }

    public function deleteAgency(int $agencyId, ?string $connectionName = null): bool
    {
        $connection = $this->connection($connectionName);
        return DB::connection($connection)->transaction(function () use ($agencyId, $connection): bool {
            $agency = Agency::on($connection)->whereNull('deleted_at')->lockForUpdate()->findOrFail($agencyId);
            $hasActiveChildren = Agency::on($connection)->whereNull('deleted_at')->where('parent_agency_id', $agencyId)->exists();
            if ($hasActiveChildren) {
                throw ValidationException::withMessages(['agency' => 'Traslada o elimina primero las agencias hijas.']);
            }
            $hasReferences = Agency::on($connection)->withTrashed()->where('parent_agency_id', $agencyId)->exists()
                || AgencyExecutiveAssignment::on($connection)->where('agency_id', $agencyId)->exists()
                || DB::connection($connection)->table('cot_quotations')->where('agency_id', $agencyId)->exists()
                || (\Illuminate\Support\Facades\Schema::connection($connection)->hasTable('agency_visits') && DB::connection($connection)->table('agency_visits')->where('agency_id', $agencyId)->exists());
            if ($hasReferences) {
                $agency->delete();
                return true;
            }
            $agency->forceDelete();
            return false;
        });
    }
}
