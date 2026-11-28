<?php

namespace App\Services\Crm;

use App\Models\Crm\CrmOpportunity;
use App\Models\Crm\CrmUserBudget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    private const MONTH_LABELS = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
    ];

    public function losses(Builder $scope, array $period): array
    {
        $inactiveSlugs = array_values(config('crm.dashboard.inactive_status_slugs', []));
        $lostSlugs = array_values(config('crm.dashboard.lost_status_slugs', []));
        $causeLimit = max(1, (int) config('crm.dashboard.analytics.losses.cause_limit', 6));

        $opportunities = (clone $scope)
            ->whereHas('status', fn (Builder $query) => $query->whereIn('slug', $inactiveSlugs))
            ->whereBetween(
                DB::raw('COALESCE(expected_close_date, registered_at)'),
                [$period['from']->toDateString(), $period['to']->toDateString()]
            )
            ->with(['status:id,name,slug', 'ramo:id,name'])
            ->get([
                'id', 'status_id', 'ramo_id', 'lost_reason', 'net_premium',
                'calculated_commission', 'expected_close_date', 'registered_at',
            ]);

        $potential = $opportunities->filter(
            fn (CrmOpportunity $opportunity) => in_array($opportunity->status?->slug, $lostSlugs, true)
        );
        $cancelled = $opportunities->reject(
            fn (CrmOpportunity $opportunity) => in_array($opportunity->status?->slug, $lostSlugs, true)
        );

        $causes = $opportunities
            ->filter(fn (CrmOpportunity $opportunity) => $opportunity->lost_reason !== null && $opportunity->lost_reason !== '')
            ->groupBy(fn (CrmOpportunity $opportunity) => $opportunity->lost_reason)
            ->map(function (Collection $rows, $reason) {
                return [
                    'cause'       => $reason,
                    'count'       => $rows->count(),
                    'net_premium' => round($rows->sum(fn (CrmOpportunity $row) => abs((float) $row->net_premium)), 2),
                ];
            })
            ->sortByDesc('net_premium')
            ->take($causeLimit)
            ->values();

        $byRamo = $potential
            ->groupBy('ramo_id')
            ->map(function (Collection $rows) {
                return [
                    'ramo_id'              => $rows->first()->ramo_id,
                    'label'                => $rows->first()->ramo?->name ?? 'Sin ramo',
                    'count'                => $rows->count(),
                    'net_premium'          => round($rows->sum(fn (CrmOpportunity $row) => abs((float) $row->net_premium)), 2),
                    'potential_commission' => round($rows->sum(fn (CrmOpportunity $row) => abs((float) $row->calculated_commission)), 2),
                ];
            })
            ->sortByDesc('net_premium')
            ->values();

        return [
            'summary' => [
                'total_events'         => $opportunities->count(),
                'cancelled_events'     => $cancelled->count(),
                'cancelled_commission' => round(-$cancelled->sum(fn (CrmOpportunity $row) => abs((float) $row->calculated_commission)), 2),
                'potential_events'     => $potential->count(),
                'potential_commission' => round($potential->sum(fn (CrmOpportunity $row) => abs((float) $row->calculated_commission)), 2),
            ],
            'causes'  => $causes,
            'by_ramo' => $byRamo,
        ];
    }

    public function commissionTrend(
        Builder $scope,
        array $period,
        array $closedStatusIds,
        ?int $selectedUserId
    ): array {
        $months = $this->periodMonths($period);
        $rows = (clone $scope)
            ->whereIn('status_id', $closedStatusIds)
            ->whereNotNull('actual_completed_at')
            ->whereYear('actual_completed_at', $period['year'])
            ->whereIn(DB::raw('MONTH(actual_completed_at)'), $months)
            ->get(['actual_completed_at', 'calculated_commission', 'accounting_document_type'])
            ->groupBy(fn (CrmOpportunity $opportunity) => $opportunity->actual_completed_at->month);

        $budgets = CrmUserBudget::query()
            ->where('year', $period['year'])
            ->when($selectedUserId, fn (Builder $query) => $query->where('user_id', $selectedUserId))
            ->get();

        return collect($months)->map(function (int $month) use ($rows, $budgets) {
            $actual = $rows->get($month, collect())->sum(function (CrmOpportunity $opportunity) {
                $commission = abs((float) $opportunity->calculated_commission);

                return $opportunity->accounting_document_type === 'nota_credito' ? -$commission : $commission;
            });
            $budgetColumn = CrmUserBudget::MONTHS[$month - 1];
            $budget = $budgets->sum(fn (CrmUserBudget $row) => (float) $row->{$budgetColumn});

            return [
                'month'                 => $month,
                'label'                 => self::MONTH_LABELS[$month],
                'actual_commission'     => round($actual, 2),
                'budget'                => round($budget, 2),
                'completion_percentage' => $budget > 0 ? round(($actual / $budget) * 100, 2) : 0,
            ];
        })->values()->all();
    }

    private function periodMonths(array $period): array
    {
        return range(1, 12);
    }
}
