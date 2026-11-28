<?php

namespace App\Exports;

use App\Models\Crm\CrmOpportunity;
use App\Models\User;
use App\Services\Crm\OpportunityService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CrmAnnualOpportunitiesReportExport implements WithMultipleSheets
{
    private OpportunityService $opportunityService;

    public function __construct(
        private readonly Collection $opportunities,
        private readonly int $year,
        private readonly ?User $executive,
        private readonly float $annualBudget,
        private readonly array $closedStatusSlugs,
        private readonly array $openStatusSlugs,
        private readonly array $lostStatusSlugs,
        ?OpportunityService $opportunityService = null
    ) {
        $this->opportunityService = $opportunityService ?? new OpportunityService;
    }

    public function sheets(): array
    {
        return [
            new CrmOpportunitiesReportExport($this->opportunities, 'Detalle Anual', $this->opportunityService),
            new CrmAnnualSummarySheet(
                $this->opportunities,
                $this->year,
                $this->executive,
                $this->annualBudget,
                $this->closedStatusSlugs,
                $this->openStatusSlugs,
                $this->lostStatusSlugs,
                $this->opportunityService
            ),
        ];
    }
}

class CrmAnnualSummarySheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(
        private readonly Collection $opportunities,
        private readonly int $year,
        private readonly ?User $executive,
        private readonly float $annualBudget,
        private readonly array $closedStatusSlugs,
        private readonly array $openStatusSlugs,
        private readonly array $lostStatusSlugs,
        private readonly OpportunityService $opportunityService
    ) {}

    public function title(): string
    {
        return 'Resumen Anual';
    }

    public function array(): array
    {
        $managed = $this->opportunities->count();
        $open = $this->opportunities->filter(fn (CrmOpportunity $opportunity) => in_array($opportunity->status?->slug, $this->openStatusSlugs, true))->count();
        $closed = $this->opportunities->filter(fn (CrmOpportunity $opportunity) => in_array($opportunity->status?->slug, $this->closedStatusSlugs, true))->count();
        $lost = $this->opportunities->filter(fn (CrmOpportunity $opportunity) => in_array($opportunity->status?->slug, $this->lostStatusSlugs, true))->count();
        $closedOpportunities = $this->opportunities
            ->filter(fn (CrmOpportunity $opportunity) => in_array($opportunity->status?->slug, $this->closedStatusSlugs, true));
        $agencyCommission = $this->opportunityService->sumAgencyCommission($closedOpportunities);
        $executiveCommission = $this->opportunityService->sumExecutiveCommission($closedOpportunities);

        return [
            ['Resumen anual de gestiones', $this->year],
            [],
            ['Ejecutivo', $this->executive?->name ?? 'Todos los ejecutivos'],
            ['Regional', $this->executive?->regional?->nombre ?? 'Todas'],
            [],
            ['Total de oportunidades gestionadas', $managed],
            ['Abiertas (en gestión)', $open],
            ['Finalizadas', $closed],
            ['Perdidas', $lost],
            ['Índice de cierre (Finalizadas / Gestionadas)', $managed > 0 ? $closed / $managed : 0],
            [],
            ['Presupuesto anual de comisión', $this->annualBudget],
            ['Comisión real neta de agencia (Finalizados)', $agencyCommission],
            ['Comisión del ejecutivo comercial (Finalizados)', $executiveCommission],
            ['Cumplimiento anual', $this->annualBudget > 0 ? $executiveCommission / $this->annualBudget : 0],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:B1')->getFont()->setBold(true);
        $sheet->getStyle('A6:A15')->getFont()->setBold(true);
        $sheet->getStyle('B10')->getNumberFormat()->setFormatCode('0.0%');
        $sheet->getStyle('B12:B14')->getNumberFormat()->setFormatCode('$#,##0.00');
        $sheet->getStyle('B15')->getNumberFormat()->setFormatCode('0.0%');

        return [];
    }
}
