<?php

namespace App\Services;

use App\Models\AgencyVisit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AgencyVisitCalendarService
{
    public function filters(array $filters): array
    {
        $month = $filters['month'] ?? now()->format('Y-m');

        try {
            $selectedMonth = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonth = now()->startOfMonth();
        }

        return [
            'month'         => $selectedMonth->format('Y-m'),
            'selectedMonth' => $selectedMonth,
            'agency_id'     => filled($filters['agency_id'] ?? null) ? (int) $filters['agency_id'] : null,
            'user_id'       => filled($filters['user_id'] ?? null) ? (int) $filters['user_id'] : null,
            'insurer_id'    => filled($filters['insurer_id'] ?? null) ? (int) $filters['insurer_id'] : null,
        ];
    }

    public function filtersFromRequest(Request $request): array
    {
        return $this->filters($request->only(['month', 'agency_id', 'user_id', 'insurer_id']));
    }

    public function availableMonths(): Collection
    {
        return AgencyVisit::query()
            ->whereNotNull('scheduled_date')
            ->orderBy('scheduled_date', 'desc')
            ->pluck('scheduled_date')
            ->map(fn ($date) => Carbon::parse($date)->format('Y-m'))
            ->unique()
            ->values()
            ->map(fn (string $month) => [
                'value' => $month,
                'label' => Carbon::createFromFormat('Y-m', $month)->locale('es')->translatedFormat('F Y'),
            ]);
    }

    public function query(array $filters): Builder
    {
        /** @var Carbon $selectedMonth */
        $selectedMonth = $filters['selectedMonth'];

        return AgencyVisit::query()
            ->with([
                'agency:id,name,bank_code',
                'user:id,name,email,identificacion,proveedor_id',
                'insurer:id,name',
                'modifiedBy:id,name',
                'justifiedBy:id,name',
                'marcaciones' => fn ($query) => $query
                    ->select([
                        'id',
                        'agency_visit_id',
                        'usuarioId',
                        'fecha',
                        'hora_entrada1',
                        'hora_salida1',
                        'observacion',
                    ])
                    ->whereNotNull('observacion')
                    ->where('observacion', '<>', '')
                    ->orderByDesc('fecha')
                    ->orderByDesc('hora_entrada1')
                    ->orderByDesc('id'),
                'marcaciones.usuario:id,name',
            ])
            ->withCount('marcaciones')
            ->whereBetween('scheduled_date', [
                $selectedMonth->toDateString(),
                $selectedMonth->copy()->endOfMonth()->toDateString(),
            ])
            ->when($filters['agency_id'], fn ($query) => $query->where('agency_id', $filters['agency_id']))
            ->when($filters['user_id'], fn ($query) => $query->where('user_id', $filters['user_id']))
            ->when($filters['insurer_id'], fn ($query) => $query->where('insurer_id', $filters['insurer_id']))
            ->orderBy('scheduled_date')
            ->orderBy('start_time');
    }

    public function items(array $filters): Collection
    {
        $visits = $this->query($filters)->get();
        $nearbyAgencyVisitIds = $this->nearbyAgencyVisitIds($visits, $filters);
        $sameDayAgencyVisitIds = $this->sameDayAgencyVisitIds($visits, $filters);

        return $visits->map(fn (AgencyVisit $visit) => $this->serialize($visit, $nearbyAgencyVisitIds, $sameDayAgencyVisitIds));
    }

    public function stats(Collection $items): array
    {
        $total = $items->count();
        $completed = $items->where('visit_state', 'completed')->count();
        $justified = $items->where('visit_state', 'justified')->count();

        return [
            'visits'         => $total,
            'agencies'       => $items->pluck('agency.id')->filter()->unique()->count(),
            'users'          => $items->pluck('user.id')->filter()->unique()->count(),
            'completed'      => $completed,
            'justified'      => $justified,
            'overdue'        => $items->where('visit_state', 'overdue')->count(),
            'pending'        => $items->where('visit_state', 'pending')->count(),
            'modified'       => $items->where('is_modified', true)->count(),
            'completionRate' => $total > 0 ? round((($completed + $justified) / $total) * 100, 2) : 0,
        ];
    }

    public function serialize(AgencyVisit $visit, ?array $nearbyAgencyVisitIds = null, ?array $sameDayAgencyVisitIds = null): array
    {
        $user = $visit->user;
        $insurerSoftControl = config("promotoria.insuerer_soft_control");
        $isGestionSegura = in_array(
                            $user->proveedor_id,
                            $insurerSoftControl,
                            true
                        );

        $visitState = $this->visitState($visit);
        $nearbyAgencyVisitIds ??= $this->nearbyAgencyVisitIds(collect([$visit]));
        $sameDayAgencyVisitIds ??= $this->sameDayAgencyVisitIds(collect([$visit]));

        return [
            'id'                      => $visit->id,
            'scheduled_date'          => $visit->scheduled_date?->toDateString(),
            'start'                   => $this->calendarStart($visit),
            'end'                     => $this->calendarEnd($visit),
            'start_time'              => $visit->start_time,
            'end_time'                => $visit->end_time,
            'target_team'             => $visit->target_team,
            'modality'                => $visit->modality ?: 'P',
            'modality_label'          => $this->modalityLabel($visit->modality ?: 'P'),
            'insurer_id'              => $visit->insurer_id,
            'status'                  => $visit->status,
            'visit_state'             => $visitState,
            'visit_color'             => $this->visitColor($visitState, (bool) $visit->is_modified),
            'has_nearby_agency_visit' => $isGestionSegura ? false : in_array($visit->id, $nearbyAgencyVisitIds, true),
            'has_same_day_agency_visit' => $isGestionSegura ? false : in_array($visit->id, $sameDayAgencyVisitIds, true),
            'checkin_at'              => $visit->checkin_at?->toIso8601String(),
            'justified_at'            => $visit->justified_at?->toIso8601String(),
            'justified_by'            => $visit->justifiedBy ? [
                'id'   => $visit->justifiedBy->id,
                'name' => $visit->justifiedBy->name,
            ] : null,
            'justification_note'      => $visit->justification_note,
            'checkout_at'             => $visit->checkout_at?->toIso8601String(),
            'notes'                   => $visit->notes,
            'created_at'              => $visit->created_at?->toIso8601String(),
            'is_modified'             => (bool) $visit->is_modified,
            'modified_at'             => $visit->modified_at?->toIso8601String(),
            'modified_by'             => $visit->modifiedBy ? [
                'id'   => $visit->modifiedBy->id,
                'name' => $visit->modifiedBy->name,
            ] : null,
            'has_marks'      => ($visit->marcaciones_count ?? 0) > 0,
            'comments_count' => $visit->relationLoaded('marcaciones')
                ? $visit->marcaciones->count()
                : 0,
            'comments' => $visit->relationLoaded('marcaciones')
                ? $visit->marcaciones->map(fn ($mark) => [
                    'id'         => $mark->id,
                    'comment'    => $mark->observacion,
                    'date'       => $mark->fecha,
                    'entry_time' => $mark->hora_entrada1,
                    'exit_time'  => $mark->hora_salida1,
                    'user'       => $mark->usuario ? [
                        'id'   => $mark->usuario->id,
                        'name' => $mark->usuario->name,
                    ] : null,
                ])->values()
                : [],
            'agency' => $visit->agency ? [
                'id'        => $visit->agency->id,
                'name'      => $visit->agency->name,
                'bank_code' => $visit->agency->bank_code,
            ] : null,
            'insurer' => $visit->insurer ? [
                'id'   => $visit->insurer->id,
                'name' => $visit->insurer->name,
            ] : null,
            'user' => $visit->user ? [
                'id'             => $visit->user->id,
                'name'           => $visit->user->name,
                'email'          => $visit->user->email,
                'identificacion' => $visit->user->identificacion,
            ] : null,
        ];
    }

    public function visitState(AgencyVisit $visit): string
    {
        if ($visit->justified_at) {
            return 'justified';
        }

        if ($visit->checkin_at) {
            return 'completed';
        }

        $scheduledLimit = $this->scheduledLimit($visit);

        if ($scheduledLimit && $scheduledLimit->lt(now())) {
            return 'overdue';
        }

        return 'pending';
    }

    public function visitColor(string $state, bool $isModified = false): ?string
    {
        if ($state === 'completed') {
            return '#16a34a';
        }

        if ($state === 'justified') {
            return '#16a34a';
        }

        if ($state === 'overdue') {
            return '#dc2626';
        }

        return $isModified ? '#2563eb' : null;
    }

    public function scheduleWasChanged(AgencyVisit $visit, array $data): bool
    {
        $scheduledDate = isset($data['scheduled_date'])
            ? Carbon::parse($data['scheduled_date'])->toDateString()
            : $visit->scheduled_date?->toDateString();

        $startTime = array_key_exists('start_time', $data)
            ? $this->normalizeTime($data['start_time'])
            : $this->normalizeTime($visit->start_time);

        $endTime = array_key_exists('end_time', $data)
            ? $this->normalizeTime($data['end_time'])
            : $this->normalizeTime($visit->end_time);

        return $scheduledDate !== $visit->scheduled_date?->toDateString()
            || $startTime !== $this->normalizeTime($visit->start_time)
            || $endTime !== $this->normalizeTime($visit->end_time);
    }

    public function visitWasChanged(AgencyVisit $visit, array $data): bool
    {
        return $this->scheduleWasChanged($visit, $data)
            || (array_key_exists('agency_id', $data) && (int) $data['agency_id'] !== (int) $visit->agency_id)
            || (array_key_exists('user_id', $data) && (int) $data['user_id'] !== (int) $visit->user_id)
            || (array_key_exists('insurer_id', $data) && (int) $data['insurer_id'] !== (int) $visit->insurer_id)
            || (array_key_exists('modality', $data) && (string) $data['modality'] !== (string) ($visit->modality ?: 'P'));
    }

    private function nearbyAgencyVisitIds(Collection $visits, ?array $filters = null): array
    {
        if ($visits->isEmpty()) {
            return [];
        }

        if ($filters) {
            /** @var Carbon $selectedMonth */
            $selectedMonth = $filters['selectedMonth'];
            $agencyIds = $visits->pluck('agency_id')->filter()->unique()->values();

            $candidates = AgencyVisit::query()
                ->whereIn('agency_id', $agencyIds)
                ->whereBetween('scheduled_date', [
                    $selectedMonth->copy()->startOfMonth()->toDateString(),
                    $selectedMonth->copy()->endOfMonth()->toDateString(),
                ])
                ->get(['id', 'agency_id', 'scheduled_date']);

            return $this->nearbyAgencyVisitIdsFromCandidates($visits, $candidates);
        }

        return $this->nearbyAgencyVisitIdsFromCandidates($visits, $visits);
    }

    private function sameDayAgencyVisitIds(Collection $visits, ?array $filters = null): array
    {
        if ($visits->isEmpty()) {
            return [];
        }

        if ($filters) {
            /** @var Carbon $selectedMonth */
            $selectedMonth = $filters['selectedMonth'];
            $agencyIds = $visits->pluck('agency_id')->filter()->unique()->values();

            $candidates = AgencyVisit::query()
                ->whereIn('agency_id', $agencyIds)
                ->whereBetween('scheduled_date', [
                    $selectedMonth->copy()->startOfMonth()->toDateString(),
                    $selectedMonth->copy()->endOfMonth()->toDateString(),
                ])
                ->get(['id', 'agency_id', 'scheduled_date']);

            return $this->sameDayAgencyVisitIdsFromCandidates($visits, $candidates);
        }

        return $this->sameDayAgencyVisitIdsFromCandidates($visits, $visits);
    }

    private function nearbyAgencyVisitIdsFromCandidates(Collection $visits, Collection $candidates): array
    {
        $ids = [];

        $candidatesByAgency = $candidates
            ->filter(fn (AgencyVisit $visit) => $visit->agency_id && $visit->scheduled_date)
            ->groupBy('agency_id');

        foreach ($visits as $visit) {
            if (! $visit->agency_id || ! $visit->scheduled_date) {
                continue;
            }

            $agencyCandidates = $candidatesByAgency->get($visit->agency_id, collect());

            foreach ($agencyCandidates as $otherVisit) {
                if ((int) $visit->id === (int) $otherVisit->id) {
                    continue;
                }

                if ($this->sameBusinessWeek($visit->scheduled_date, $otherVisit->scheduled_date)) {
                    $ids[] = $visit->id;
                    break;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    private function sameDayAgencyVisitIdsFromCandidates(Collection $visits, Collection $candidates): array
    {
        $ids = [];

        $candidatesByAgency = $candidates
            ->filter(fn (AgencyVisit $visit) => $visit->agency_id && $visit->scheduled_date)
            ->groupBy('agency_id');

        foreach ($visits as $visit) {
            if (! $visit->agency_id || ! $visit->scheduled_date) {
                continue;
            }

            $agencyCandidates = $candidatesByAgency->get($visit->agency_id, collect());

            foreach ($agencyCandidates as $otherVisit) {
                if ((int) $visit->id === (int) $otherVisit->id) {
                    continue;
                }

                if ($visit->scheduled_date->isSameDay($otherVisit->scheduled_date)) {
                    $ids[] = $visit->id;
                    break;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    private function sameBusinessWeek(Carbon $date, Carbon $otherDate): bool
    {
        if ($date->month !== $otherDate->month || $date->year !== $otherDate->year) {
            return false;
        }

        if ($date->isWeekend() || $otherDate->isWeekend()) {
            return false;
        }

        return $date->copy()->startOfWeek(Carbon::MONDAY)->isSameDay(
            $otherDate->copy()->startOfWeek(Carbon::MONDAY)
        );
    }

    private function modalityLabel(string $modality): string
    {
        return match ($modality) {
            'V'     => 'Virtual',
            default => 'Presencial',
        };
    }

    private function calendarStart(AgencyVisit $visit): ?string
    {
        if (! $visit->scheduled_date) {
            return null;
        }

        $time = $visit->start_time ?: '09:00:00';

        return Carbon::parse($visit->scheduled_date->toDateString().' '.$time)->toIso8601String();
    }

    private function calendarEnd(AgencyVisit $visit): ?string
    {
        if (! $visit->scheduled_date) {
            return null;
        }

        if ($visit->end_time) {
            return Carbon::parse($visit->scheduled_date->toDateString().' '.$visit->end_time)->toIso8601String();
        }

        return Carbon::parse($visit->scheduled_date->toDateString().' '.($visit->start_time ?: '09:00:00'))
            ->addHour()
            ->toIso8601String();
    }

    private function scheduledLimit(AgencyVisit $visit): ?Carbon
    {
        if (! $visit->scheduled_date) {
            return null;
        }

        $time = $visit->end_time ?: $visit->start_time ?: '23:59:59';

        return Carbon::parse($visit->scheduled_date->toDateString().' '.$time);
    }

    private function normalizeTime(?string $time): ?string
    {
        if (blank($time)) {
            return null;
        }

        return Carbon::parse($time)->format('H:i:s');
    }
}
