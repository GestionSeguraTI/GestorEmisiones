<?php

namespace App\Services\General;

use App\Models\General\Agency;
use App\Models\General\AgencyExecutiveAssignment;
use App\Models\General\AgencyProductGoalVersion;
use App\Models\General\Executive;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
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
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $agencyNameFilter = trim((string) ($filters['agency_name'] ?? ''));
        $bankCodeFilter = trim((string) ($filters['bank_code'] ?? ''));
        $parentFilters = array_values(array_unique(array_filter(array_map('strval', $filters['parent_id'] ?? []))));
        $hasExecutives = (string) ($filters['has_executives'] ?? '');
        $perPage = max(10, (int) ($filters['per_page'] ?? 20));
        $rawSort = (string) ($filters['sort_by'] ?? 'name');
        $sort = match ($rawSort) {
            'agency_name' => 'name',
            'name', 'bank_code', 'executives_count', 'children_count', 'updated_at' => $rawSort,
            default => 'name',
        };
        $direction = ($filters['sort_direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        $rows = Agency::on($connection)
            ->select(['id', 'parent_agency_id', 'name', 'bank_code', 'latitud', 'longitud', 'updated_at'])
            ->selectSub(AgencyExecutiveAssignment::on($connection)
                ->selectRaw('COUNT(DISTINCT executive_id)')
                ->whereColumn('agency_id', 'agencies.id')
                ->activeAt($date), 'executives_count')
            ->selectSub(Agency::on($connection)->selectRaw('COUNT(*)')
                ->whereColumn('parent_agency_id', 'agencies.id')->whereNull('deleted_at'), 'children_count')
            ->whereNull('deleted_at')
            ->orderBy('name')->orderBy('id')
            ->get();

        $byId = [];
        foreach ($rows as $agency) {
            $byId[$agency->id] = [
                'id'               => $agency->id,
                'parent_agency_id' => $agency->parent_agency_id,
                'name'             => $agency->name,
                'bank_code'        => $agency->bank_code,
                'latitud'          => $agency->latitud,
                'longitud'         => $agency->longitud,
                'updated_at'       => $agency->updated_at?->toISOString(),
                'executives_count' => (int) ($agency->executives_count ?? 0),
                'children_count'   => (int) ($agency->children_count ?? 0),
                'depth'            => 0,
                'full_path'        => $agency->name,
                'parent_name'      => null,
                'is_matched'       => true,
            ];
        }

        // Compute depth, parent_name and hierarchical full_path with cycle guard
        foreach ($byId as $id => &$node) {
            $parts = [$node['name']];
            $visited = [$id => true];
            $parentId = $node['parent_agency_id'];
            $depth = 0;
            $parentName = $parentId && isset($byId[$parentId]) ? $byId[$parentId]['name'] : null;

            while ($parentId && isset($byId[$parentId]) && ! isset($visited[$parentId])) {
                $visited[$parentId] = true;
                array_unshift($parts, $byId[$parentId]['name']);
                $parentId = $byId[$parentId]['parent_agency_id'];
                $depth++;
            }

            $node['depth'] = $depth;
            $node['parent_name'] = $parentName;
            $node['full_path'] = implode(' / ', $parts);
        }
        unset($node);

        $hasActiveFilters = $search !== ''
            || $agencyNameFilter !== ''
            || $bankCodeFilter !== ''
            || $parentFilters !== []
            || in_array($hasExecutives, ['with', 'without'], true);

        $includedIds = [];
        if (! $hasActiveFilters) {
            foreach (array_keys($byId) as $id) {
                $includedIds[$id] = true;
            }
        } else {
            $matchedIds = [];
            foreach ($byId as $id => $node) {
                $matches = true;

                if ($search !== '') {
                    $needle = mb_strtolower($search, 'UTF-8');
                    $haystack = mb_strtolower("{$node['name']} {$node['bank_code']} {$node['full_path']}", 'UTF-8');
                    $matches = str_contains($haystack, $needle);
                }

                if ($matches && $agencyNameFilter !== '') {
                    $matches = str_contains(
                        mb_strtolower((string) $node['name'], 'UTF-8'),
                        mb_strtolower($agencyNameFilter, 'UTF-8')
                    );
                }

                if ($matches && $bankCodeFilter !== '') {
                    $matches = str_contains(
                        mb_strtolower((string) ($node['bank_code'] ?? ''), 'UTF-8'),
                        mb_strtolower($bankCodeFilter, 'UTF-8')
                    );
                }

                if ($matches && $parentFilters !== []) {
                    $matchesRoot = in_array('root', $parentFilters, true) && $node['parent_agency_id'] === null;
                    $matchesParentId = $node['parent_agency_id'] !== null && in_array((string) $node['parent_agency_id'], $parentFilters, true);
                    $matches = $matchesRoot || $matchesParentId;
                }

                if ($matches && $hasExecutives === 'with') {
                    $matches = $node['executives_count'] > 0;
                } elseif ($matches && $hasExecutives === 'without') {
                    $matches = $node['executives_count'] === 0;
                }

                if ($matches) {
                    $matchedIds[$id] = true;
                    $includedIds[$id] = true;
                    // Retain full ancestor chain so child matches preserve hierarchy context
                    $visited = [$id => true];
                    $ancestorId = $node['parent_agency_id'];
                    while ($ancestorId && isset($byId[$ancestorId]) && ! isset($visited[$ancestorId])) {
                        $visited[$ancestorId] = true;
                        $includedIds[$ancestorId] = true;
                        $ancestorId = $byId[$ancestorId]['parent_agency_id'];
                    }
                }
            }

            foreach ($byId as $id => &$node) {
                $node['is_matched'] = isset($matchedIds[$id]);
            }
            unset($node);
        }

        // Group included nodes by effective parent (orphan safety: promote to root if parent missing)
        $childrenByParent = [];
        foreach ($byId as $id => $node) {
            if (! isset($includedIds[$id])) {
                continue;
            }
            $parentKey = ($node['parent_agency_id'] && isset($includedIds[$node['parent_agency_id']]))
                ? (int) $node['parent_agency_id']
                : 0;
            $childrenByParent[$parentKey][] = $node;
        }

        foreach ($childrenByParent as $parentKey => $siblings) {
            usort($siblings, fn (array $a, array $b): int => $this->compareAgencyNodes($a, $b, $sort, $direction));
            $childrenByParent[$parentKey] = $siblings;
        }

        $rootNodes = $childrenByParent[0] ?? [];
        $rootCount = count($rootNodes);

        $flattenBranch = function (array $root) use (&$flattenBranch, $childrenByParent): array {
            $list = [$root];
            foreach ($childrenByParent[$root['id']] ?? [] as $child) {
                array_push($list, ...$flattenBranch($child));
            }

            return $list;
        };

        $currentPage = Paginator::resolveCurrentPage('page');

        if ($rootCount <= $perPage) {
            $allFlattened = [];
            foreach ($rootNodes as $root) {
                array_push($allFlattened, ...$flattenBranch($root));
            }
            $totalRows = count($allFlattened);

            return (new Paginator(
                collect($allFlattened),
                $totalRows,
                max($perPage, $totalRows, 1),
                1,
                ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']
            ))->withQueryString();
        }

        // Root-branch pagination so parent and children are never cut across pages
        $lastPage = max(1, (int) ceil($rootCount / $perPage));
        $safePage = min(max(1, $currentPage), $lastPage);
        $rootSlice = array_slice($rootNodes, ($safePage - 1) * $perPage, $perPage);

        $pageFlattened = [];
        foreach ($rootSlice as $root) {
            array_push($pageFlattened, ...$flattenBranch($root));
        }

        return (new Paginator(
            collect($pageFlattened),
            $rootCount,
            $perPage,
            $safePage,
            ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']
        ))->withQueryString();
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
        $agencies = Agency::on($connection)
            ->whereNull('deleted_at')->orderBy('name')->orderBy('id')
            ->get(['id', 'parent_agency_id', 'name', 'bank_code', 'latitud', 'longitud', 'updated_at']);
        $counts = AgencyExecutiveAssignment::on($connection)
            ->activeAt($date)->whereIn('agency_id', $agencies->pluck('id'))
            ->select('agency_id')->selectRaw('COUNT(DISTINCT executive_id) AS executives_count')
            ->groupBy('agency_id')->pluck('executives_count', 'agency_id');

        $nodes = $agencies->keyBy('id')->map(fn (Agency $agency): array => [
            'id'               => $agency->id,
            'parent_agency_id' => $agency->parent_agency_id,
            'name'             => $agency->name,
            'bank_code'        => $agency->bank_code,
            'latitud'          => $agency->latitud,
            'longitud'         => $agency->longitud,
            'updated_at'       => $agency->updated_at?->toISOString(),
            'executives_count' => (int) $counts->get($agency->id, 0),
            'children'         => collect(),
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
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $execName = trim((string) ($filters['exec_name'] ?? ''));
        $cedula = trim((string) ($filters['cedula'] ?? ''));
        $email = trim((string) ($filters['email'] ?? ''));
        $agencyFilters = array_values(array_unique(array_filter(array_map('strval', $filters['agency_id'] ?? []))));
        $assignmentStatus = (string) ($filters['assignment_status'] ?? '');

        $rawSort = (string) ($filters['sort_by'] ?? 'name');
        $sort = match ($rawSort) {
            'exec_name'        => 'name',
            'agency_name_exec' => 'agency_name',
            'name', 'cedula', 'email', 'agency_name', 'updated_at' => $rawSort,
            default => 'name',
        };
        $direction = ($filters['sort_direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        $activeAgencyIdSub = AgencyExecutiveAssignment::on($connection)
            ->select('agency_id')
            ->whereColumn('executive_id', 'executives.id')
            ->activeAt($date)
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->limit(1);

        $activeAgencyNameSub = AgencyExecutiveAssignment::on($connection)
            ->join('agencies', 'agencies.id', '=', 'agency_executive_assignments.agency_id')
            ->select('agencies.name')
            ->whereColumn('agency_executive_assignments.executive_id', 'executives.id')
            ->activeAt($date)
            ->orderByDesc('agency_executive_assignments.valid_from')
            ->orderByDesc('agency_executive_assignments.id')
            ->limit(1);

        $query = Executive::on($connection)
            ->select(['id', 'name', 'cedula', 'email', 'updated_at'])
            ->selectSub($activeAgencyIdSub, 'current_agency_id')
            ->selectSub($activeAgencyNameSub, 'current_agency_name')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $b) => $b
                ->where('name', 'like', "%{$search}%")
                ->orWhere('cedula', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($execName !== '', fn (Builder $q) => $q->where('name', 'like', "%{$execName}%"))
            ->when($cedula !== '', fn (Builder $q) => $q->where('cedula', 'like', "%{$cedula}%"))
            ->when($email !== '', fn (Builder $q) => $q->where('email', 'like', "%{$email}%"))
            ->when($assignmentStatus === 'active', fn (Builder $q) => $q->whereHas(
                'agencyAssignments',
                fn (Builder $a) => $a->activeAt($date)
            ))
            ->when($assignmentStatus === 'unassigned', fn (Builder $q) => $q->whereDoesntHave(
                'agencyAssignments',
                fn (Builder $a) => $a->activeAt($date)
            ))
            ->when($agencyFilters !== [], function (Builder $q) use ($agencyFilters, $date): void {
                $includeUnassigned = in_array('unassigned', $agencyFilters, true);
                $numericIds = array_values(array_filter(array_map(
                    static fn (string $val): ?int => ctype_digit($val) ? (int) $val : null,
                    $agencyFilters
                )));

                $q->where(function (Builder $sub) use ($includeUnassigned, $numericIds, $date): void {
                    if ($includeUnassigned) {
                        $sub->whereDoesntHave('agencyAssignments', fn (Builder $a) => $a->activeAt($date));
                    }
                    if ($numericIds !== []) {
                        $method = $includeUnassigned ? 'orWhereHas' : 'whereHas';
                        $sub->{$method}('agencyAssignments', fn (Builder $a) => $a->activeAt($date)->whereIn('agency_id', $numericIds));
                    }
                });
            });

        if ($sort === 'agency_name') {
            $query->orderByRaw("CASE WHEN ({$activeAgencyNameSub->toSql()}) IS NULL THEN 1 ELSE 0 END asc")
                ->addBinding($activeAgencyNameSub->getBindings(), 'order')
                ->orderBy('current_agency_name', $direction)
                ->orderBy('name', 'asc')
                ->orderBy('id', 'asc');
        } else {
            $query->orderBy($sort, $direction)->orderBy('id', 'asc');
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'executives_page')->withQueryString();

        $allAgencies = $this->agencyOptions($connection)->keyBy('id');
        $page->getCollection()->transform(function (Executive $executive) use ($allAgencies): Executive {
            $agencyId = $executive->getAttribute('current_agency_id');
            $agency = $agencyId ? $allAgencies->get((int) $agencyId) : null;
            $executive->setAttribute('agency_id', $agency?->id);
            $executive->setAttribute('agency_name', $agency?->name);
            $executive->setAttribute('bank_code', $agency?->bank_code);
            $executive->setAttribute('agency_path', $agency ? $this->buildAgencyPath($agency->id, $allAgencies) : null);
            $executive->setAttribute('assignment_status', $agency ? 'active' : 'unassigned');

            return $executive;
        });

        return $page;
    }

    public function assignedExecutives(int|string|null $agencyId, string $date, array $filters = [], ?string $connectionName = null): LengthAwarePaginator
    {
        $connection = $this->connection($connectionName);
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));

        $activeIds = $agencyId
            ? AgencyExecutiveAssignment::on($connection)
                ->activeAt($date)
                ->whereIn('agency_id', $this->agencyBranchIds((int) $agencyId, $connection))
                ->distinct()
                ->pluck('executive_id')
            : null;

        $activeAgencyIdSub = AgencyExecutiveAssignment::on($connection)
            ->select('agency_id')
            ->whereColumn('executive_id', 'executives.id')
            ->activeAt($date)
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->limit(1);

        $page = Executive::on($connection)
            ->select(['id', 'name', 'cedula', 'email'])
            ->selectSub($activeAgencyIdSub, 'current_agency_id')
            ->when($activeIds !== null, fn (Builder $query) => $query->whereIn('id', $activeIds))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $builder) => $builder
                ->where('name', 'like', "%{$search}%")
                ->orWhere('cedula', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->orderBy('name')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'hierarchy_page')->withQueryString();

        $allAgencies = $this->agencyOptions($connection)->keyBy('id');
        $page->getCollection()->transform(function (Executive $executive) use ($allAgencies): Executive {
            $currentAgencyId = $executive->getAttribute('current_agency_id');
            $agency = $currentAgencyId ? $allAgencies->get((int) $currentAgencyId) : null;
            $executive->setAttribute('agency_id', $agency?->id);
            $executive->setAttribute('agency_name', $agency?->name);
            $executive->setAttribute('agency_path', $agency ? $this->buildAgencyPath($agency->id, $allAgencies) : null);

            return $executive;
        });

        return $page;
    }

    private function agencyBranchIds(int $agencyId, string $connection): Collection
    {
        $rootExists = Agency::on($connection)->whereNull('deleted_at')->whereKey($agencyId)->exists();
        if (! $rootExists) {
            return collect();
        }

        $branchIds = collect([$agencyId]);
        $frontier = collect([$agencyId]);

        do {
            $children = Agency::on($connection)
                ->whereNull('deleted_at')
                ->whereIn('parent_agency_id', $frontier)
                ->pluck('id')
                ->map(fn ($id) => (int) $id);
            $newIds = $children->diff($branchIds)->values();
            $branchIds = $branchIds->merge($newIds)->unique()->values();
            $frontier = $newIds;
        } while ($frontier->isNotEmpty());

        return $branchIds;
    }

    private function compareAgencyNodes(array $a, array $b, string $sort, string $direction): int
    {
        $factor = $direction === 'desc' ? -1 : 1;

        $primary = match ($sort) {
            'bank_code'        => $this->compareText((string) ($a['bank_code'] ?? ''), (string) ($b['bank_code'] ?? '')),
            'executives_count' => $a['executives_count'] <=> $b['executives_count'],
            'children_count'   => $a['children_count'] <=> $b['children_count'],
            'updated_at'       => strcmp((string) ($a['updated_at'] ?? ''), (string) ($b['updated_at'] ?? '')),
            default            => $this->compareText((string) $a['name'], (string) $b['name']),
        };

        if ($primary !== 0) {
            return $primary * $factor;
        }

        $byName = $this->compareText((string) $a['name'], (string) $b['name']);

        return $byName !== 0 ? $byName : ($a['id'] <=> $b['id']);
    }

    private function compareText(string $a, string $b): int
    {
        if (class_exists(\Collator::class)) {
            static $collator = null;
            if ($collator === null) {
                $collator = new \Collator('es');
                $collator->setStrength(\Collator::PRIMARY);
                $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
            }
            $res = $collator->compare($a, $b);
            if ($res !== false) {
                return $res;
            }
        }

        return strnatcasecmp($a, $b);
    }

    private function buildAgencyPath(int $agencyId, Collection $byId): string
    {
        $parts = [];
        $visited = [];
        $current = $byId->get($agencyId);

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            array_unshift($parts, $current->name);
            $current = $current->parent_agency_id ? $byId->get($current->parent_agency_id) : null;
        }

        return implode(' / ', $parts);
    }

    public function executiveHistory(int $executiveId, ?string $date = null, ?string $connectionName = null): array
    {
        $connection = $this->connection($connectionName);
        $executive = Executive::on($connection)->findOrFail($executiveId);
        $history = AgencyExecutiveAssignment::on($connection)->where('executive_id', $executiveId)
            ->with('agency:id,name,bank_code')->orderByDesc('valid_from')->orderByDesc('id')->get()
            ->map(fn (AgencyExecutiveAssignment $assignment): array => [
                'id'          => $assignment->id,
                'agency_id'   => $assignment->agency_id,
                'agency_name' => $assignment->agency?->name ?? 'Agencia no disponible',
                'bank_code'   => $assignment->agency?->bank_code,
                'valid_from'  => $assignment->valid_from?->toDateString(),
                'valid_to'    => $assignment->valid_to?->toDateString(),
                'is_active'   => ($assignment->valid_from === null || $assignment->valid_from->toDateString() <= ($date ?? today()->toDateString()))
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
        if (! $parentId) {
            return;
        }
        $parent = Agency::on($connection)->whereNull('deleted_at')->findOrFail($parentId);
        if (AgencyProductGoalVersion::on($connection)->where('agency_id', $parent->id)->exists()) {
            throw ValidationException::withMessages([
                'parent_agency_id' => 'Una agencia con metas mensuales no puede convertirse en agencia padre.',
            ]);
        }
        if ($agencyId === null) {
            return;
        }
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
        if ($active && (int) $active->agency_id === $agencyId) {
            return $active;
        }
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
            'agency_id'    => $agencyId,
            'valid_from'   => $start->toDateString(),
            'valid_to'     => $next?->valid_from?->subDay()->toDateString(),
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
