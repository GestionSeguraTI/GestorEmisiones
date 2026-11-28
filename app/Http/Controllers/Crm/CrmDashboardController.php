<?php

namespace App\Http\Controllers\Crm;

use App\Exports\CrmAnnualOpportunitiesReportExport;
use App\Exports\CrmOpportunitiesReportExport;
use App\Http\Controllers\Controller;
use App\Models\Crm\CrmBusinessCategory;
use App\Models\Crm\CrmOpportunity;
use App\Models\Crm\CrmOpportunityLog;
use App\Models\Crm\CrmOpportunityStatus;
use App\Models\Crm\CrmUserBudget;
use App\Models\User;
use App\Services\Crm\DashboardAnalyticsService;
use App\Services\Crm\OpportunityService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class CrmDashboardController extends Controller
{
    public function __construct(
        private readonly OpportunityService $opportunityService,
        private readonly DashboardAnalyticsService $dashboardAnalyticsService
    ) {}

    private const MONTH_LABELS = [
        1  => 'Enero',
        2  => 'Febrero',
        3  => 'Marzo',
        4  => 'Abril',
        5  => 'Mayo',
        6  => 'Junio',
        7  => 'Julio',
        8  => 'Agosto',
        9  => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];

    public function index(Request $request)
    {
        return $this->renderDashboard($request, 'CRM/Dashboard/Index');
    }

    public function export(Request $request)
    {
        $canManageAll = $this->canManageAll($request);
        $categoryGroup = $this->categoryGroup($request);
        $closedStatusIds = $this->statusIds(config('crm.dashboard.closed_status_slugs', ['finalizado']));
        $availableMonths = $this->availableMonths($request, $canManageAll, $closedStatusIds, $categoryGroup);
        $period = $this->selectedPeriod($request, $availableMonths);
        $selectedUserId = $this->selectedUserId($request, $canManageAll);

        $opportunities = $this->forRegisteredPeriod(
            $this->opportunityScope($request, $canManageAll, $selectedUserId, $categoryGroup),
            $period,
            $closedStatusIds
        )
            ->with([
                'executive:id,name',
                'type:id,name,slug',
                'movement:id,name,slug',
                'status:id,name,slug',
                'businessCategory:id,name,slug',
                'paymentMethod:id,name,slug',
                'ramo:id,name,slug',
                'insurer:id,name',
            ])
            ->orderBy('registered_at')
            ->orderBy('id')
            ->get();
        $periodCode = $period['type'] === 'year'
            ? ($period['is_ytd'] ? 'YTD_' : 'ANUAL_').$period['year']
            : $period['from']->format('Ym');
        $title = $period['type'] === 'year'
            ? ($period['is_ytd'] ? 'Detalle YTD ' : 'Detalle Anual ').$period['year']
            : 'Detalle';
        $filename = 'CRM_OPORTUNIDADES_'.$periodCode.'_'.now()->format('Ymd_Hi').'.xlsx';

        return Excel::download(new CrmOpportunitiesReportExport($opportunities, $title), $filename);
    }

    public function exportAnnual(Request $request)
    {
        $canManageAll = $this->canManageAll($request);
        $categoryGroup = $this->categoryGroup($request);
        $closedStatusSlugs = config('crm.dashboard.closed_status_slugs', ['finalizado']);
        $closedStatusIds = $this->statusIds($closedStatusSlugs);
        $availableMonths = $this->availableMonths($request, $canManageAll, $closedStatusIds, $categoryGroup);
        $period = $this->selectedPeriod($request, $availableMonths);
        $selectedUserId = $this->selectedUserId($request, $canManageAll);
        $executive = $selectedUserId
            ? User::query()->with('regional:id,nombre')->find($selectedUserId)
            : null;
        $opportunities = $this->forRegisteredYear($this->opportunityScope($request, $canManageAll, $selectedUserId, $categoryGroup), $period['year'])
            ->with([
                'executive:id,name',
                'type:id,name,slug',
                'movement:id,name,slug',
                'status:id,name,slug',
                'businessCategory:id,name,slug',
                'paymentMethod:id,name,slug',
                'ramo:id,name,slug',
                'insurer:id,name',
            ])
            ->orderBy('registered_at')
            ->orderBy('id')
            ->get();
        $annualBudget = $this->annualBudget($period['year'], $selectedUserId, $canManageAll);
        $filename = 'CRM_OPORTUNIDADES_ANUAL_'.$period['year'].'_'.now()->format('Ymd_Hi').'.xlsx';

        return Excel::download(
            new CrmAnnualOpportunitiesReportExport(
                $opportunities,
                $period['year'],
                $executive,
                $annualBudget,
                $closedStatusSlugs,
                config('crm.dashboard.open_status_slugs', []),
                config('crm.dashboard.lost_status_slugs', ['perdido'])
            ),
            $filename
        );
    }

    private function renderDashboard(Request $request, string $component)
    {
        $canManageAll = $this->canManageAll($request);
        $categoryGroup = $this->categoryGroup($request);
        $closedStatusSlugs = config('crm.dashboard.closed_status_slugs', ['finalizado']);
        $openStatusSlugs = config('crm.dashboard.open_status_slugs', []);
        $gestionStatusIds = $this->statusIds(config('crm.dashboard.gestion_status_slugs', ['prospecto']));
        $closedStatusIds = $this->statusIds($closedStatusSlugs);
        $openStatusIds = $this->statusIds($openStatusSlugs);
        $lostStatusIds = $this->statusIds(config('crm.dashboard.lost_status_slugs', ['perdido']));
        $availableMonths = $this->availableMonths($request, $canManageAll, $closedStatusIds, $categoryGroup);
        $period = $this->selectedPeriod($request, $availableMonths);
        $selectedUserId = $this->selectedUserId($request, $canManageAll);
        $users = $canManageAll ? $this->usersWithOpportunities($period, $closedStatusIds, $categoryGroup) : collect();
        $scope = $this->opportunityScope($request, $canManageAll, $selectedUserId, $categoryGroup);
        $periodScope = $this->forRegisteredPeriod((clone $scope), $period, $closedStatusIds);
        $createdCount = (clone $periodScope)->count();
        $openCount = ($this->forGestion((clone $scope), $gestionStatusIds))->count();
        $closedScope = $this->forCompletedPeriod((clone $scope), $period, $closedStatusIds);
        $closedOpportunities = (clone $closedScope)
            ->with(['businessCategory:id,slug', 'type:id,slug'])
            ->get(['id', 'business_category_id', 'opportunity_type_id', 'calculated_commission', 'accounting_document_type']);
        $closedCount = $closedOpportunities->count();
        $executiveCommission = $this->opportunityService->sumExecutiveCommission($closedOpportunities);
        $budgetCommission = (clone $closedScope)
            ->sum(DB::raw("
                            CASE
                                WHEN accounting_document_type = 'nota_credito'
                                    THEN -ABS(calculated_commission)
                                ELSE ABS(calculated_commission)
                            END
                        "));
        // $budgetCommission = $this->opportunityService->sumAgencyCommission($closedOpportunities);

        $periodBudget = $this->periodBudget($period, $selectedUserId, $canManageAll);

        $statuses = CrmOpportunityStatus::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return Inertia::render($component, [
            'filters' => [
                'month'   => $period['value'],
                'user_id' => $selectedUserId,
                'category_group' => $categoryGroup,
            ],
            'can' => [
                'manageAll' => $canManageAll,
            ],
            'months'  => $availableMonths,
            'users'   => $users,
            'categoryGroups' => $this->categoryGroupOptions(),
            'summary' => [
                'period_label'          => $period['label'],
                'period_type'           => $period['type'],
                'period_is_ytd'         => $period['is_ytd'],
                'open_count'            => $openCount,
                'created_count'         => $createdCount,
                'closed_count'          => $closedCount,
                'executive_commission'  => $executiveCommission,
                'budget_commission'     => $budgetCommission,
                'period_budget'         => $periodBudget,
                'completion_percentage' => $periodBudget > 0 ? round(($budgetCommission / $periodBudget) * 100, 2) : 0,
                'closure_rate'          => $createdCount > 0 ? round(($closedCount / $createdCount) * 100, 2) : 0,
            ],
            'funnel' => [
                'current' => $this->currentStatusFunnel((clone $periodScope), $statuses),
                'history' => $this->historyStatusFunnel((clone $scope), $period, $statuses),
            ],
            'categories' => $this->categorySummary(
                (clone $scope),
                $period,
                $closedStatusIds,
                $openStatusIds,
                $lostStatusIds,
                $categoryGroup
            ),
            'lossAnalysis'    => $this->dashboardAnalyticsService->losses((clone $scope), $period),
            'commissionTrend' => $this->dashboardAnalyticsService->commissionTrend(
                (clone $scope),
                $period,
                $closedStatusIds,
                $selectedUserId
            ),
        ]);
    }

    private function opportunityScope(Request $request, bool $canManageAll, ?int $selectedUserId, ?string $categoryGroup = null): Builder
    {
        $query = CrmOpportunity::query()
            ->when(! $canManageAll, fn (Builder $query) => $query->where('executive_id', $request->user()->id))
            ->when($canManageAll && $selectedUserId, fn (Builder $query) => $query->where('executive_id', $selectedUserId));

        return $categoryGroup === null ? $query : $this->applyBusinessCategoryGroup($query, $categoryGroup);
    }

    private function availableMonths(Request $request, bool $canManageAll, array $closedStatusIds, string $categoryGroup = 'opportunities'): Collection
    {
        $effectiveDate = $this->effectiveRegisteredDateExpression($closedStatusIds);
        $rows = $this->applyBusinessCategoryGroup(
            CrmOpportunity::query()
                ->when(! $canManageAll, fn (Builder $query) => $query->where('executive_id', $request->user()->id)),
            $categoryGroup
        )
            ->whereRaw("{$effectiveDate} is not null")
            ->selectRaw("YEAR({$effectiveDate}) as year, MONTH({$effectiveDate}) as month")
            ->groupByRaw("YEAR({$effectiveDate}), MONTH({$effectiveDate})")
            ->orderByRaw("YEAR({$effectiveDate}) desc, MONTH({$effectiveDate}) desc")
            ->get();

        return $rows
            ->groupBy('year')
            ->flatMap(function (Collection $yearRows, $year) {
                $year = (int) $year;
                $options = collect([[
                    'value' => (string) $year,
                    'label' => (string) $year,
                    'type'  => 'year',
                ]]);

                return $options->concat(
                    $yearRows->map(function ($row) {
                        $month = Carbon::create((int) $row->year, (int) $row->month, 1)->startOfMonth();

                        return [
                            'value' => $month->format('Y-m'),
                            'label' => $this->monthLabel($month),
                            'type'  => 'month',
                        ];
                    })
                );
            })
            ->values();
    }

    private function selectedPeriod(Request $request, Collection $availableMonths): array
    {
        $requestedPeriod = (string) $request->get('month', '');
        $selected = $availableMonths->firstWhere('value', $requestedPeriod)
            ?? $availableMonths->firstWhere('type', 'month')
            ?? $availableMonths->first();
        if (! $selected) {
            $selected = [
                'value' => now()->format('Y-m'),
                'label' => $this->monthLabel(now()),
                'type'  => 'month',
            ];
        }

        return $this->makePeriod($selected['value']);
    }

    private function makePeriod(string $value): array
    {
        if (preg_match('/^\d{4}$/', $value) === 1) {
            $year = (int) $value;
            $from = Carbon::create($year, 1, 1)->startOfDay();
            $isYtd = $year === now()->year;
            $to = Carbon::create($year)->endOfYear();

            return [
                'value'  => $value,
                'type'   => 'year',
                'year'   => $year,
                'from'   => $from,
                'to'     => $to,
                'label'  => (string) $year,
                'is_ytd' => $isYtd,
            ];
        }

        $month = Carbon::createFromFormat('!Y-m', $value)->startOfMonth();

        return [
            'value'  => $value,
            'type'   => 'month',
            'year'   => $month->year,
            'from'   => $month->copy()->startOfDay(),
            'to'     => $month->copy()->endOfMonth()->endOfDay(),
            'label'  => $this->monthLabel($month),
            'is_ytd' => false,
        ];
    }

    private function selectedUserId(Request $request, bool $canManageAll): ?int
    {
        if (! $canManageAll) {
            return (int) $request->user()->id;
        }

        return $request->integer('user_id') ?: null;
    }

    private function usersWithOpportunities(array $period, array $closedStatusIds, string $categoryGroup = 'opportunities'): Collection
    {
        $executiveIds = $this->forRegisteredPeriod(
            $this->applyBusinessCategoryGroup(
                CrmOpportunity::query()->whereNotNull('executive_id'),
                $categoryGroup
            ),
            $period,
            $closedStatusIds
        )->distinct()->pluck('executive_id');

        return User::query()
            ->whereIn('id', $executiveIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => $user->only(['id', 'name']));
    }

    private function forRegisteredPeriod(Builder $query, array $period, array $closedStatusIds): Builder
    {
        $from = $period['from']->toDateString();
        $to = $period['to']->toDateString();

        return $query->where(function (Builder $query) use ($from, $to, $closedStatusIds) {
            $query->where(function (Builder $query) use ($from, $to, $closedStatusIds) {
                $query->whereIn('status_id', $closedStatusIds)
                    ->whereBetween('actual_completed_at', [$from, $to]);
            })->orWhere(function (Builder $query) use ($from, $to, $closedStatusIds) {
                $query->whereNotIn('status_id', $closedStatusIds)
                    ->whereBetween('registered_at', [$from, $to]);
            });
        });
    }

    private function forGestion(Builder $query, array $statusIds): Builder
    {
        return $query->whereIn('status_id', $statusIds);
    }

    private function forRegisteredYear(Builder $query, int $year): Builder
    {
        return $query->whereBetween('registered_at', [
            Carbon::create($year, 1, 1)->toDateString(),
            Carbon::create($year, 12, 31)->toDateString(),
        ]);
    }

    private function forCompletedPeriod(Builder $query, array $period, array $closedStatusIds): Builder
    {
        return $query
            ->whereNotNull('actual_completed_at')
            ->whereBetween('actual_completed_at', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->when($closedStatusIds !== [], fn (Builder $query) => $query->whereIn('status_id', $closedStatusIds));
    }

    private function periodBudget(array $period, ?int $selectedUserId, bool $canManageAll): float
    {
        $throughMonth = $period['type'] === 'month' ? $period['from']->month : $period['to']->month;
        $monthColumns = $period['type'] === 'month'
            ? [CrmUserBudget::MONTHS[$throughMonth - 1]]
            : array_slice(CrmUserBudget::MONTHS, 0, $throughMonth);

        return (float) CrmUserBudget::query()
            ->where('year', $period['year'])
            ->when($selectedUserId, fn (Builder $query) => $query->where('user_id', $selectedUserId))
            ->when(! $canManageAll && $selectedUserId, fn (Builder $query) => $query->where('user_id', $selectedUserId))
            ->get()
            ->sum(fn (CrmUserBudget $budget) => collect($monthColumns)->sum(
                fn (string $month) => (float) $budget->{$month}
            ));
    }

    private function annualBudget(int $year, ?int $selectedUserId, bool $canManageAll): float
    {
        return (float) CrmUserBudget::query()
            ->where('year', $year)
            ->when($selectedUserId, fn (Builder $query) => $query->where('user_id', $selectedUserId))
            ->when(! $canManageAll && $selectedUserId, fn (Builder $query) => $query->where('user_id', $selectedUserId))
            ->get()
            ->sum(fn (CrmUserBudget $budget) => $budget->total());
    }

    private function currentStatusFunnel(Builder $query, Collection $statuses): array
    {
        $counts = $query
            ->select('status_id', DB::raw('count(*) as total'))
            ->groupBy('status_id')
            ->pluck('total', 'status_id');

        $total = (int) $counts->sum();

        return $this->formatFunnel($statuses, $counts, $total);
    }

    private function historyStatusFunnel(Builder $opportunityScope, array $period, Collection $statuses): array
    {
        $opportunityIds = $opportunityScope->pluck('id');

        $counts = CrmOpportunityLog::query()
            ->whereIn('opportunity_id', $opportunityIds)
            ->whereNotNull('to_status_id')
            ->whereBetween('created_at', [$period['from'], $period['to']])
            ->select('to_status_id', DB::raw('count(distinct opportunity_id) as total'))
            ->groupBy('to_status_id')
            ->pluck('total', 'to_status_id');
        $total = (int) $counts->sum();

        return $this->formatFunnel($statuses, $counts, $total);
    }

    private function formatFunnel(Collection $statuses, Collection $counts, int $total): array
    {
        return $statuses
            ->map(function (CrmOpportunityStatus $status) use ($counts, $total) {
                $count = (int) ($counts[$status->id] ?? 0);

                return [
                    'id'         => $status->id,
                    'name'       => $status->name,
                    'slug'       => $status->slug,
                    'count'      => $count,
                    'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
                ];
            })
            ->values()
            ->all();
    }

    private function categorySummary(
        Builder $scope,
        array $period,
        array $closedStatusIds,
        array $openStatusIds,
        array $lostStatusIds,
        string $categoryGroup
    ): array {
        $categories = CrmBusinessCategory::query()
            ->where('is_active', true)
            ->where('is_group', false)
            ->whereIn('id', $this->categoryGroupCategoryIds($categoryGroup))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);
        $registeredPeriodScope = $this->forRegisteredPeriod((clone $scope), $period, $closedStatusIds);
        $completedPeriodScope = $this->forCompletedPeriod((clone $scope), $period, $closedStatusIds);
        $openCounts = (clone $registeredPeriodScope)
            ->when($openStatusIds !== [], fn (Builder $query) => $query->whereIn('status_id', $openStatusIds))
            ->select('crm_opportunities.business_category_id', DB::raw('count(*) as total'))
            ->groupBy('crm_opportunities.business_category_id')
            ->pluck('total', 'business_category_id');
        $orderedCounts = (clone $registeredPeriodScope)
            ->whereIn('status_id', $lostStatusIds)
            ->select('crm_opportunities.business_category_id', DB::raw('count(*) as total'))
            ->groupBy('crm_opportunities.business_category_id')
            ->pluck('total', 'business_category_id');
        $closedRows = $completedPeriodScope
            ->with(['businessCategory:id,slug', 'type:id,slug'])
            ->get(['id', 'business_category_id', 'opportunity_type_id', 'calculated_commission', 'accounting_document_type'])
            ->groupBy('business_category_id');

        return $categories
            ->map(function (CrmBusinessCategory $category) use ($openCounts, $orderedCounts, $closedRows) {
                $closed = $closedRows->get($category->id, collect());

                return [
                    'id'                   => $category->id,
                    'name'                 => $category->name,
                    'slug'                 => $category->slug,
                    'open_count'           => (int) ($openCounts[$category->id] ?? 0),
                    'pedido_count'         => (int) ($orderedCounts[$category->id] ?? 0),
                    'closed_count'         => $closed->count(),
                    'executive_commission' => $this->opportunityService->sumExecutiveCommission($closed),
                ];
            })
            ->values()
            ->all();
    }

    private function categoryGroup(Request $request): string
    {
        return $request->input('category_group') === 'captive' ? 'captive' : 'opportunities';
    }

    private function categoryGroupOptions(): array
    {
        return CrmBusinessCategory::query()
            ->groups()
            ->whereIn('slug', ['grupo-oportunidades', 'grupo-cautivos'])
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug'])
            ->mapWithKeys(fn (CrmBusinessCategory $group) => [
                $group->slug === 'grupo-cautivos' ? 'captive' : 'opportunities' => [
                    'label' => $group->name,
                    'slug' => $group->slug,
                ],
            ])
            ->all();
    }

    private function categoryGroupCategoryIds(string $categoryGroup): array
    {
        $rootSlug = $categoryGroup === 'captive' ? 'grupo-cautivos' : 'grupo-oportunidades';
        $rootId = CrmBusinessCategory::query()->where('slug', $rootSlug)->where('is_group', true)->value('id');

        if (! $rootId) {
            return [];
        }

        $nodes = CrmBusinessCategory::query()->get(['id', 'parent_id', 'is_group']);
        $children = $nodes->groupBy('parent_id');
        $ids = [];
        $visit = function (int $parentId) use (&$visit, &$ids, $children): void {
            foreach ($children->get($parentId, collect()) as $node) {
                if (! $node->is_group) {
                    $ids[] = (int) $node->id;
                }
                $visit((int) $node->id);
            }
        };
        $visit((int) $rootId);

        return array_values(array_unique($ids));
    }

    private function applyBusinessCategoryGroup(Builder $query, string $categoryGroup): Builder
    {
        $ids = $this->categoryGroupCategoryIds($categoryGroup);

        return $query->where(function (Builder $categoryQuery) use ($ids, $categoryGroup) {
            $categoryQuery->whereIn('business_category_id', $ids);

            if ($categoryGroup === 'opportunities') {
                $categoryQuery->orWhereNull('business_category_id');
            }
        });
    }

    private function monthLabel(Carbon $period): string
    {
        return self::MONTH_LABELS[$period->month].' '.$period->year;
    }

    private function statusIds(array $slugs): array
    {
        return CrmOpportunityStatus::query()
            ->whereIn('slug', $slugs)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function effectiveRegisteredDateExpression(array $closedStatusIds): string
    {
        if ($closedStatusIds === []) {
            return 'registered_at';
        }

        $statusIds = implode(',', array_map('intval', $closedStatusIds));

        return "CASE WHEN status_id IN ({$statusIds}) THEN actual_completed_at ELSE registered_at END";
    }

    private function canManageAll(Request $request): bool
    {
        return $request->user()?->can('crm.auditor') || $request->user()?->can('crm.admin') || $request->user()?->hasRole('SuperAdmin');
    }
}
