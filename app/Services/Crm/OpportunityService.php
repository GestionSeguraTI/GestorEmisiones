<?php

namespace App\Services\Crm;

use App\Models\Crm\CrmOpportunity;
use App\Models\Crm\CrmOpportunityType;
use App\Services\Agenciamiento\AgencyContractService;
use App\Services\Endosos\EndosoFinancialCalculator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class OpportunityService
{
    public function __construct(
        private readonly AgencyContractService $agencyContractService = new AgencyContractService,
    ) {}

    public function agencyCommission(float $netPremium, float $commissionPercentage): float
    {
        return EndosoFinancialCalculator::commission($netPremium, $commissionPercentage);
    }

    /**
     * @return array<string, mixed>
     */
    public function lookupAgencyCommission(int $insurerId, int $ramoId, int|string|null $opportunityTypeId): array
    {
        $slug = null;
        if ($opportunityTypeId !== null && $opportunityTypeId !== '') {
            $slug = CrmOpportunityType::query()->whereKey((int) $opportunityTypeId)->value('slug');
        }

        return $this->agencyContractService->resolveApplicableCommission(
            $insurerId,
            $ramoId,
            $slug
        );
    }

    /**
     * Porcentaje que sugiere el contrato activo. No reemplaza el valor que guarda la oportunidad.
     *
     * @return array{apply:bool,commission_percentage:float|null,source:string|null}
     */
    public function resolvePersistedAgencyCommission(
        int $insurerId,
        int $ramoId,
        int|string|null $opportunityTypeId,
    ): array {
        $resolution = $this->lookupAgencyCommission($insurerId, $ramoId, $opportunityTypeId);

        if (! ($resolution['found'] ?? false) || ! ($resolution['can_autofill'] ?? false) || ($resolution['commission_pct'] ?? null) === null) {
            return [
                'apply'                 => false,
                'commission_percentage' => null,
                'source'                => null,
            ];
        }

        return [
            'apply'                 => true,
            'commission_percentage' => round((float) $resolution['commission_pct'], 4),
            'source'                => ($resolution['has_coverages'] ?? false) ? 'weighted_coverages' : 'contract_header',
        ];
    }

    /**
     * Desglose monetario en memoria (sin nueva consulta contractual).
     *
     * @param  array<string, mixed>  $resolution
     * @return array<string, mixed>
     */
    public function withAgencyMonetaryBreakdown(array $resolution, float $netPremium): array
    {
        return $this->agencyContractService->attachMonetaryBreakdown($resolution, $netPremium);
    }

    public function executiveCommissionRate(CrmOpportunity $opportunity): float
    {
        $rates = config('crm.dashboard.executive_commission_rates', []);
        $categorySlug = $opportunity->businessCategory?->slug;
        $typeSlug = $opportunity->type?->slug;

        if ($categorySlug && $typeSlug) {
            return (float) data_get(
                $rates,
                "business_categories.{$categorySlug}.{$typeSlug}",
                data_get($rates, "business_categories.{$categorySlug}.default", $rates['default'] ?? 0)
            );
        }

        return (float) ($rates['default'] ?? 0);
    }

    public function executiveCommission(CrmOpportunity $opportunity): float
    {
        $commission = round((float) $opportunity->calculated_commission * ($this->executiveCommissionRate($opportunity) / 100), 2);

        return $opportunity->accounting_document_type === 'nota_credito' ? -abs($commission) : $commission;
    }

    public function netAgencyCommission(CrmOpportunity $opportunity): float
    {
        $commission = (float) $opportunity->calculated_commission;

        return $opportunity->accounting_document_type === 'nota_credito'
            ? -abs($commission)
            : abs($commission);
    }

    public function netExecutiveCommission(CrmOpportunity $opportunity): float
    {
        $commission = $this->executiveCommission($opportunity);

        return $opportunity->accounting_document_type === 'nota_credito'
            ? -abs($commission)
            : abs($commission);
    }

    /**
     * @param  Collection<int, CrmOpportunity>  $opportunities
     */
    public function sumAgencyCommission(Collection $opportunities): float
    {
        return round($opportunities->sum(
            fn (CrmOpportunity $opportunity) => $this->netAgencyCommission($opportunity)
        ), 2);
    }

    /**
     * @param  Collection<int, CrmOpportunity>  $opportunities
     */
    public function sumExecutiveCommission(Collection $opportunities): float
    {
        return round($opportunities->sum(
            fn (CrmOpportunity $opportunity) => $this->netExecutiveCommission($opportunity)
        ), 2);
    }

    public function requiredFieldsForStatus(?string $statusSlug): array
    {
        return $statusSlug ? config("crm.status_requirements.{$statusSlug}", []) : [];
    }

    public function isClosed(CrmOpportunity $opportunity): bool
    {
        return in_array($opportunity->status?->slug, config('crm.dashboard.closed_status_slugs', ['finalizado']), true);
    }

    public function isOpen(CrmOpportunity $opportunity): bool
    {
        return in_array($opportunity->status?->slug, config('crm.dashboard.open_status_slugs', []), true);
    }

    public function isLost(CrmOpportunity $opportunity): bool
    {
        return in_array($opportunity->status?->slug, config('crm.dashboard.lost_status_slugs', ['perdido']), true);
    }

    public function urgencyAlert(CrmOpportunity $opportunity, ?Carbon $today = null): ?array
    {
        if (
            ! $opportunity->expected_close_date
            || ! in_array($opportunity->status?->slug, config('crm.dashboard.alerts.status_slugs', []), true)
        ) {
            return null;
        }

        $today = ($today ?? today())->copy()->startOfDay();
        $expectedCloseDate = Carbon::parse($opportunity->expected_close_date)->startOfDay();
        $daysRemaining = (int) $today->diffInDays($expectedCloseDate, false);

        foreach ($this->urgencyLevels() as $level) {
            $minimum = data_get($level, 'daysRemaining.min');
            $maximum = data_get($level, 'daysRemaining.max');
            $matchesMinimum = $minimum === null || $daysRemaining >= (int) $minimum;
            $matchesMaximum = $maximum === null || $daysRemaining <= (int) $maximum;

            if ($matchesMinimum && $matchesMaximum) {
                return [
                    'daysRemaining' => $daysRemaining,
                    'tag'           => (string) ($level['tag'] ?? ''),
                    'slug_tag'      => (string) ($level['slug_tag'] ?? ''),
                ];
            }
        }

        return null;
    }

    public function urgencyLevels(): array
    {
        return array_values(array_filter(
            config('crm.dashboard.alerts.levels', []),
            fn (mixed $level) => is_array($level) && ! empty($level['slug_tag'])
        ));
    }

    public function urgencyFilterOptions(): array
    {
        return array_map(fn (array $level) => [
            'value' => (string) $level['slug_tag'],
            'label' => (string) ($level['tag'] ?? $level['slug_tag']),
        ], $this->urgencyLevels());
    }

    public function applyUrgencyFilter(Builder $query, ?array $levels, ?Carbon $today = null): Builder
    {
        if (! $levels) {
            return $query;
        }

        $selectedLevels = collect($this->urgencyLevels())
            ->filter(fn (array $level) => in_array($level['slug_tag'], $levels, true));

        if ($selectedLevels->isEmpty()) {
            return $query;
        }

        $today = ($today ?? today())->copy()->startOfDay();

        return $query
            ->whereHas('status', fn (Builder $statusQuery) => $statusQuery->whereIn(
                'slug',
                config('crm.dashboard.alerts.status_slugs', [])
            ))
            ->whereNotNull('expected_close_date')
            ->where(function (Builder $levelQuery) use ($selectedLevels, $today) {
                foreach ($selectedLevels as $level) {
                    $minimum = data_get($level, 'daysRemaining.min');
                    $maximum = data_get($level, 'daysRemaining.max');

                    $levelQuery->orWhere(function (Builder $rangeQuery) use ($minimum, $maximum, $today) {
                        if ($minimum !== null) {
                            $rangeQuery->whereDate(
                                'expected_close_date',
                                '>=',
                                $today->copy()->addDays((int) $minimum)
                            );
                        }

                        if ($maximum !== null) {
                            $rangeQuery->whereDate(
                                'expected_close_date',
                                '<=',
                                $today->copy()->addDays((int) $maximum)
                            );
                        }
                    });
                }
            });
    }

    public function applyUrgencySorting(Builder $query, string $direction): Builder
    {
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $statusSlugs = array_values(config('crm.dashboard.alerts.status_slugs', []));

        if ($statusSlugs === []) {
            return $query->orderBy('crm_opportunities.id', 'desc');
        }

        $placeholders = implode(', ', array_fill(0, count($statusSlugs), '?'));

        return $query
            ->orderByRaw(
                "CASE WHEN crm_opportunities.expected_close_date IS NOT NULL
                    AND EXISTS (
                        SELECT 1
                        FROM crm_opportunity_statuses
                        WHERE crm_opportunity_statuses.id = crm_opportunities.status_id
                          AND crm_opportunity_statuses.slug IN ({$placeholders})
                    )
                THEN 0 ELSE 1 END ASC",
                $statusSlugs
            )
            ->orderBy('crm_opportunities.expected_close_date', $direction)
            ->orderBy('crm_opportunities.id', 'desc');
    }
}
