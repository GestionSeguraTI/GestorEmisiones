<?php

namespace App\Services\Promotoria;

use App\Models\AgencyVisit;
use App\Models\General\Agency;
use App\Models\General\AgencyExecutiveAssignment;
use App\Models\General\Executive;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AgencyVisitService
{
    public function filters(array $input): array
    {
        $month = $input['month'] ?? now()->format('Y-m');

        try {
            $selectedMonth = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonth = now()->startOfMonth();
        }

        $includeChildren = array_key_exists('include_children', $input)
            ? filter_var($input['include_children'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true
            : true;

        return [
            'month' => $selectedMonth->format('Y-m'),
            'selectedMonth' => $selectedMonth,
            'agency_id' => filled($input['agency_id'] ?? null) ? (int) $input['agency_id'] : null,
            'include_children' => $includeChildren,
            'executive_id' => filled($input['executive_id'] ?? null) ? (int) $input['executive_id'] : null,
            'state' => filled($input['state'] ?? null) ? (string) $input['state'] : null,
        ];
    }

    public function filtersFromRequest(Request $request): array
    {
        return $this->filters($request->only([
            'month',
            'agency_id',
            'include_children',
            'executive_id',
            'state',
        ]));
    }

    /**
     * Devuelve el catálogo completo de agencias ordenado jerárquicamente para selectores y filtros.
     */
    public function agencyTreeOptions(): array
    {
        $agencies = Agency::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'parent_agency_id', 'bank_code', 'name']);

        $byParent = $agencies->groupBy(fn (Agency $a) => $a->parent_agency_id ?? 0);
        $flat = [];

        $walk = function (int $parentId, int $depth, array $ancestors) use (&$walk, &$flat, $byParent): void {
            $children = $byParent->get($parentId, collect());
            foreach ($children as $agency) {
                $pathParts = [...$ancestors, $agency->name];
                $hasChildren = $byParent->has($agency->id);
                $flat[] = [
                    'id' => $agency->id,
                    'parent_agency_id' => $agency->parent_agency_id,
                    'bank_code' => $agency->bank_code,
                    'name' => $agency->name,
                    'depth' => $depth,
                    'path' => implode(' / ', $pathParts),
                    'has_children' => $hasChildren,
                ];
                if ($hasChildren) {
                    $walk($agency->id, $depth + 1, $pathParts);
                }
            }
        };

        $walk(0, 0, []);

        return $flat;
    }

    /**
     * Resuelve IDs descendientes de una agencia incluyendo la propia raíz.
     */
    public function descendantAgencyIds(int $rootAgencyId): array
    {
        $rows = Agency::query()
            ->whereNull('deleted_at')
            ->get(['id', 'parent_agency_id']);

        $childrenMap = [];
        foreach ($rows as $row) {
            if ($row->parent_agency_id !== null) {
                $childrenMap[(int) $row->parent_agency_id][] = (int) $row->id;
            }
        }

        $ids = [$rootAgencyId];
        $queue = [$rootAgencyId];
        $seen = [$rootAgencyId => true];

        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($childrenMap[$current] ?? [] as $childId) {
                if (! isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $ids[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $ids;
    }

    /**
     * Lista ejecutivos junto con sus agencias activas en la fecha dada.
     */
    public function executiveOptions(?string $asOfDate = null): array
    {
        $date = $asOfDate ?? today()->toDateString();
        $activeAssignments = AgencyExecutiveAssignment::query()
            ->activeAt($date)
            ->get(['executive_id', 'agency_id'])
            ->groupBy('executive_id');

        return Executive::query()
            ->orderBy('name')
            ->get(['id', 'name', 'cedula', 'email'])
            ->map(function (Executive $executive) use ($activeAssignments): array {
                $agencyIds = ($activeAssignments->get($executive->id) ?? collect())
                    ->pluck('agency_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                return [
                    'id' => $executive->id,
                    'name' => $executive->name,
                    'cedula' => $executive->cedula,
                    'email' => $executive->email,
                    'active_agency_ids' => $agencyIds,
                ];
            })
            ->values()
            ->all();
    }

    public function availableMonths(): Collection
    {
        return AgencyVisit::query()
            ->whereNotNull('scheduled_date')
            ->orderByDesc('scheduled_date')
            ->pluck('scheduled_date')
            ->map(fn ($date) => Carbon::parse($date)->format('Y-m'))
            ->unique()
            ->values()
            ->map(fn (string $month) => [
                'value' => $month,
                'label' => ucfirst(Carbon::createFromFormat('Y-m', $month)->locale('es')->translatedFormat('F Y')),
            ]);
    }

    public function items(array $filters): Collection
    {
        $visits = $this->baseQuery($filters)
            ->with([
                'agency:id,parent_agency_id,name,bank_code',
                'executive:id,name,cedula,email',
            ])
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        $agencyPaths = $this->agencyPathsMap();
        $userNames = $this->resolveCoreUserNames($visits);
        $nearbyIds = $this->nearbyAgencyVisitIds($visits, $filters);
        $sameDayIds = $this->sameDayAgencyVisitIds($visits, $filters);

        $serialized = $visits->map(
            fn (AgencyVisit $visit) => $this->serialize(
                $visit,
                $agencyPaths,
                $userNames,
                $nearbyIds,
                $sameDayIds
            )
        );

        if (! empty($filters['state'])) {
            $stateFilter = $filters['state'];
            $serialized = $serialized->filter(function (array $item) use ($stateFilter): bool {
                if ($stateFilter === 'conflict') {
                    return $item['has_nearby_agency_visit'] || $item['has_same_day_agency_visit'];
                }

                return $item['visit_state'] === $stateFilter;
            })->values();
        }

        return $serialized->values();
    }

    public function stats(Collection $visits): array
    {
        $total = $visits->count();
        $justified = $visits->where('visit_state', 'justified')->count();
        $overdue = $visits->where('visit_state', 'overdue')->count();
        $pending = $visits->where('visit_state', 'pending')->count();

        return [
            'total' => $total,
            'agencies' => $visits->pluck('agency.id')->filter()->unique()->count(),
            'executives' => $visits->pluck('executive.id')->filter()->unique()->count(),
            'justified' => $justified,
            'overdue' => $overdue,
            'pending' => $pending,
            'compliance_rate' => $total > 0 ? round(($justified / $total) * 100, 2) : 0,
        ];
    }

    public function serialize(
        AgencyVisit $visit,
        ?array $agencyPaths = null,
        ?array $userNames = null,
        ?array $nearbyIds = null,
        ?array $sameDayIds = null
    ): array {
        $agencyPaths ??= $this->agencyPathsMap();
        $userNames ??= $this->resolveCoreUserNames(collect([$visit]));
        $nearbyIds ??= $this->nearbyAgencyVisitIds(collect([$visit]));
        $sameDayIds ??= $this->sameDayAgencyVisitIds(collect([$visit]));

        $visit->loadMissing([
            'agency:id,parent_agency_id,name,bank_code',
            'executive:id,name,cedula,email',
        ]);

        $state = $this->visitState($visit);
        $modalityLabel = $visit->modality === 'V' ? 'Virtual' : 'Presencial';

        return [
            'id' => $visit->id,
            'scheduled_date' => $visit->scheduled_date?->toDateString(),
            'start_time' => $visit->start_time ? substr($visit->start_time, 0, 5) : null,
            'end_time' => $visit->end_time ? substr($visit->end_time, 0, 5) : null,
            'modality' => $visit->modality ?: 'P',
            'modality_label' => $modalityLabel,
            'target_team' => $visit->target_team,
            'status' => $visit->status,
            'visit_state' => $state,
            'visit_color' => $this->visitColor($state, (bool) $visit->is_modified),
            'has_nearby_agency_visit' => in_array($visit->id, $nearbyIds, true),
            'has_same_day_agency_visit' => in_array($visit->id, $sameDayIds, true),
            'justified_at' => $visit->justified_at?->toIso8601String(),
            'justified_by' => $visit->justified_by ? [
                'id' => $visit->justified_by,
                'name' => $userNames[$visit->justified_by] ?? 'Usuario #' . $visit->justified_by,
            ] : null,
            'justification_note' => $visit->justification_note,
            'notes' => $visit->notes,
            'is_modified' => (bool) $visit->is_modified,
            'modified_at' => $visit->modified_at?->toIso8601String(),
            'modified_by' => $visit->modified_by ? [
                'id' => $visit->modified_by,
                'name' => $userNames[$visit->modified_by] ?? 'Usuario #' . $visit->modified_by,
            ] : null,
            'agency' => $visit->agency ? [
                'id' => $visit->agency->id,
                'name' => $visit->agency->name,
                'bank_code' => $visit->agency->bank_code,
                'path' => $agencyPaths[$visit->agency->id] ?? $visit->agency->name,
            ] : null,
            'executive' => $visit->executive ? [
                'id' => $visit->executive->id,
                'name' => $visit->executive->name,
                'cedula' => $visit->executive->cedula,
                'email' => $visit->executive->email,
            ] : null,
        ];
    }

    public function store(array $data, int $userId): AgencyVisit
    {
        $this->ensureUniqueSlot(
            (int) $data['agency_id'],
            (int) $data['executive_id'],
            $data['scheduled_date']
        );

        return AgencyVisit::create([
            'agency_id' => (int) $data['agency_id'],
            'executive_id' => (int) $data['executive_id'],
            'scheduled_date' => $data['scheduled_date'],
            'start_time' => $this->normalizeTime($data['start_time'] ?? null),
            'end_time' => $this->normalizeTime($data['end_time'] ?? null),
            'modality' => $data['modality'] ?? 'P',
            'target_team' => filled($data['target_team'] ?? null) ? trim((string) $data['target_team']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            'status' => 'scheduled',
            'created_by' => $userId,
        ]);
    }

    public function update(AgencyVisit $visit, array $data, int $userId): AgencyVisit
    {
        if ($visit->justified_at) {
            throw ValidationException::withMessages([
                'agency_visit' => 'No se puede reprogramar una visita que ya fue justificada.',
            ]);
        }

        $this->ensureUniqueSlot(
            (int) $data['agency_id'],
            (int) $data['executive_id'],
            $data['scheduled_date'],
            $visit->id
        );

        $changed = $this->scheduleWasChanged($visit, $data);

        $visit->fill([
            'agency_id' => (int) $data['agency_id'],
            'executive_id' => (int) $data['executive_id'],
            'scheduled_date' => $data['scheduled_date'],
            'start_time' => $this->normalizeTime($data['start_time'] ?? null),
            'end_time' => $this->normalizeTime($data['end_time'] ?? null),
            'modality' => $data['modality'] ?? 'P',
            'target_team' => filled($data['target_team'] ?? null) ? trim((string) $data['target_team']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ]);

        if ($changed) {
            $visit->is_modified = true;
            $visit->modified_at = now();
            $visit->modified_by = $userId;
        }

        $visit->save();

        return $visit->refresh();
    }

    public function justify(AgencyVisit $visit, string $note, int $userId): AgencyVisit
    {
        if ($visit->justified_at) {
            throw ValidationException::withMessages([
                'agency_visit' => 'Esta visita ya fue justificada.',
            ]);
        }

        if ($this->visitState($visit) !== 'overdue') {
            throw ValidationException::withMessages([
                'agency_visit' => 'Solo se pueden justificar visitas cuya fecha y hora programada ya vencieron.',
            ]);
        }

        $visit->update([
            'status' => 'justified',
            'justified_at' => now(),
            'justified_by' => $userId,
            'justification_note' => trim($note),
        ]);

        return $visit->refresh();
    }

    public function destroy(AgencyVisit $visit): void
    {
        if ($visit->justified_at) {
            throw ValidationException::withMessages([
                'agency_visit' => 'No se puede eliminar una visita que ya fue justificada.',
            ]);
        }

        $visit->delete();
    }

    public function visitState(AgencyVisit $visit): string
    {
        if ($visit->justified_at) {
            return 'justified';
        }

        $limit = $this->scheduledLimit($visit);
        if ($limit && $limit->lt(now())) {
            return 'overdue';
        }

        return 'pending';
    }

    public function visitColor(string $state, bool $isModified = false): string
    {
        return match ($state) {
            'justified' => '#059669',
            'overdue' => '#dc2626',
            default => $isModified ? '#0369a1' : '#64748b',
        };
    }

    private function baseQuery(array $filters): Builder
    {
        $start = $filters['selectedMonth']->copy()->startOfMonth()->toDateString();
        $end = $filters['selectedMonth']->copy()->endOfMonth()->toDateString();

        $agencyIds = null;
        if (! empty($filters['agency_id'])) {
            $agencyIds = ! empty($filters['include_children'])
                ? $this->descendantAgencyIds((int) $filters['agency_id'])
                : [(int) $filters['agency_id']];
        }

        return AgencyVisit::query()
            ->whereBetween('scheduled_date', [$start, $end])
            ->when($agencyIds !== null, fn (Builder $q) => $q->whereIn('agency_id', $agencyIds))
            ->when($filters['executive_id'], fn (Builder $q, int $execId) => $q->where('executive_id', $execId));
    }

    private function ensureUniqueSlot(int $agencyId, int $executiveId, string $date, ?int $ignoreId = null): void
    {
        $exists = AgencyVisit::query()
            ->where('agency_id', $agencyId)
            ->where('executive_id', $executiveId)
            ->whereDate('scheduled_date', $date)
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'scheduled_date' => 'Ya existe una visita programada para esa agencia y ejecutivo en la fecha indicada.',
            ]);
        }
    }

    private function scheduleWasChanged(AgencyVisit $visit, array $data): bool
    {
        return (int) $visit->agency_id !== (int) $data['agency_id']
            || (int) $visit->executive_id !== (int) $data['executive_id']
            || $visit->scheduled_date?->toDateString() !== $data['scheduled_date']
            || $this->normalizeTime($visit->start_time) !== $this->normalizeTime($data['start_time'] ?? null)
            || $this->normalizeTime($visit->end_time) !== $this->normalizeTime($data['end_time'] ?? null)
            || ($visit->modality ?: 'P') !== ($data['modality'] ?? 'P')
            || (string) ($visit->notes ?? '') !== (string) ($data['notes'] ?? '');
    }

    private function agencyPathsMap(): array
    {
        $rows = Agency::query()->whereNull('deleted_at')->get(['id', 'parent_agency_id', 'name']);
        $byId = $rows->keyBy('id');
        $paths = [];

        foreach ($rows as $row) {
            $parts = [];
            $cur = $row;
            $guard = 0;
            while ($cur && $guard < 15) {
                array_unshift($parts, $cur->name);
                $cur = $cur->parent_agency_id ? $byId->get($cur->parent_agency_id) : null;
                $guard++;
            }
            $paths[$row->id] = implode(' / ', $parts);
        }

        return $paths;
    }

    private function resolveCoreUserNames(Collection $visits): array
    {
        $ids = $visits
            ->flatMap(fn (AgencyVisit $v) => [$v->justified_by, $v->modified_by])
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        try {
            return User::on('core')
                ->whereIn('id', $ids)
                ->pluck('name', 'id')
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function nearbyAgencyVisitIds(Collection $visits, ?array $filters = null): array
    {
        $candidates = $visits;
        if ($filters !== null) {
            $agencyIds = $visits->pluck('agency_id')->filter()->unique()->values();
            if ($agencyIds->isNotEmpty()) {
                $candidates = AgencyVisit::query()
                    ->whereBetween('scheduled_date', [
                        $filters['selectedMonth']->copy()->startOfMonth()->subWeek()->toDateString(),
                        $filters['selectedMonth']->copy()->endOfMonth()->addWeek()->toDateString(),
                    ])
                    ->whereIn('agency_id', $agencyIds)
                    ->get(['id', 'agency_id', 'scheduled_date']);
            }
        }

        $grouped = $candidates->filter(fn ($v) => $v->agency_id && $v->scheduled_date)->groupBy('agency_id');
        $flagged = [];

        foreach ($visits as $visit) {
            if (! $visit->agency_id || ! $visit->scheduled_date) {
                continue;
            }
            $visitDate = $visit->scheduled_date->copy()->startOfDay();
            $hasNearby = $grouped->get($visit->agency_id, collect())->contains(function ($other) use ($visit, $visitDate): bool {
                if ((int) $other->id === (int) $visit->id || ! $other->scheduled_date) {
                    return false;
                }
                $otherDate = $other->scheduled_date->copy()->startOfDay();
                if ($visitDate->isSameDay($otherDate) || $visitDate->isWeekend() || $otherDate->isWeekend()) {
                    return false;
                }

                return $visitDate->copy()->startOfWeek(Carbon::MONDAY)
                    ->isSameDay($otherDate->copy()->startOfWeek(Carbon::MONDAY));
            });

            if ($hasNearby) {
                $flagged[] = $visit->id;
            }
        }

        return $flagged;
    }

    private function sameDayAgencyVisitIds(Collection $visits, ?array $filters = null): array
    {
        $candidates = $visits;
        if ($filters !== null) {
            $agencyIds = $visits->pluck('agency_id')->filter()->unique()->values();
            if ($agencyIds->isNotEmpty()) {
                $candidates = AgencyVisit::query()
                    ->whereBetween('scheduled_date', [
                        $filters['selectedMonth']->copy()->startOfMonth()->toDateString(),
                        $filters['selectedMonth']->copy()->endOfMonth()->toDateString(),
                    ])
                    ->whereIn('agency_id', $agencyIds)
                    ->get(['id', 'agency_id', 'scheduled_date']);
            }
        }

        $grouped = $candidates->filter(fn ($v) => $v->agency_id && $v->scheduled_date)->groupBy('agency_id');
        $flagged = [];

        foreach ($visits as $visit) {
            if (! $visit->agency_id || ! $visit->scheduled_date) {
                continue;
            }
            $hasSameDay = $grouped->get($visit->agency_id, collect())->contains(
                fn ($other) => (int) $other->id !== (int) $visit->id
                    && $other->scheduled_date
                    && $visit->scheduled_date->isSameDay($other->scheduled_date)
            );

            if ($hasSameDay) {
                $flagged[] = $visit->id;
            }
        }

        return $flagged;
    }

    private function scheduledLimit(AgencyVisit $visit): ?Carbon
    {
        if (! $visit->scheduled_date) {
            return null;
        }

        $time = $visit->end_time ?: $visit->start_time ?: '23:59:59';

        return Carbon::parse($visit->scheduled_date->toDateString() . ' ' . $time);
    }

    private function normalizeTime(?string $time): ?string
    {
        if (blank($time)) {
            return null;
        }

        return Carbon::parse($time)->format('H:i:s');
    }
}
