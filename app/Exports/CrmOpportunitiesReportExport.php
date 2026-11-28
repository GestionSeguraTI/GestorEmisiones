<?php

namespace App\Exports;

use App\Models\Crm\CrmOpportunity;
use App\Services\Crm\OpportunityService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class CrmOpportunitiesReportExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithTitle
{
    private OpportunityService $opportunityService;

    public function __construct(
        private readonly Collection $opportunities,
        private readonly string $title = 'Detalle',
        ?OpportunityService $opportunityService = null
    ) {
        $this->opportunityService = $opportunityService ?? new OpportunityService;
    }

    public function collection(): Collection
    {
        return $this->opportunities
            ->values()
            ->push([
                'is_total'             => true,
                'net_premium'          => round((float) $this->opportunities->sum('net_premium'), 2),
                'agency_commission'    => $this->opportunityService->sumAgencyCommission($this->opportunities),
                'executive_commission' => $this->opportunityService->sumExecutiveCommission($this->opportunities),
            ]);
    }

    public function headings(): array
    {
        return [
            'ID Oportunidad',
            'Ejecutivo',
            'Cliente',
            'Tipo ID',
            'Identificación',
            'Celular',
            'Correo',
            'Tipo de Oportunidad',
            'Movimiento',
            'Estado',
            'Categoría de Negocio',
            'Nombre de Campaña',
            'Ramo',
            'Aseguradora',
            'Forma de Pago',
            'Fecha Inicio Oportunidad',
            'Fecha de Cierre (Ganado)',
            'Fecha de Cobro al Cliente',
            'Fecha de Finalización',
            'Inicio de Vigencia',
            'Fin de Vigencia',
            'Tipo Documento Contable',
            'No. Documento',
            'No. Póliza',
            'No. Anexo',
            'Prima Neta',
            'Comisión %',
            'Comisión Agencia $',
            '% Comisión Ejecutivo',
            'Comisión Ejecutivo $',
            'Causa de Pérdida o Cancelación',
        ];
    }

    public function title(): string
    {
        return $this->title;
    }

    public function map($row): array
    {
        if (is_array($row) && ($row['is_total'] ?? false)) {
            return [
                'TOTALES NETOS',
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                $row['net_premium'],
                null,
                $row['agency_commission'],
                null,
                $row['executive_commission'],
                null,
            ];
        }

        /** @var CrmOpportunity $row */
        $executiveRate = $this->opportunityService->executiveCommissionRate($row);

        return [
            $row->displayCode(),
            $row->executive?->name,
            $row->client_name,
            $this->identificationTypeLabel($row->client_identification_type),
            $row->client_identification,
            $row->client_phone,
            $row->client_email,
            $row->type?->name,
            $row->movement?->name,
            $row->status?->name,
            $row->businessCategory?->name,
            $row->campaign_name,
            $row->ramo?->name,
            $row->insurer?->name,
            $row->paymentMethod?->name,
            $this->date($row->registered_at),
            $this->date($row->expected_close_date),
            $this->date($row->client_payment_date),
            $this->date($row->actual_completed_at),
            $this->date($row->valid_from),
            $this->date($row->valid_to),
            $this->accountingDocumentTypeLabel($row->accounting_document_type),
            $row->accounting_document_number,
            $row->policy_number,
            $row->endorsement_number,
            (float) $row->net_premium,
            ((float) $row->commission_percentage) / 100,
            $this->opportunityService->netAgencyCommission($row),
            $executiveRate / 100,
            $this->opportunityService->netExecutiveCommission($row),
            $row->lost_reason,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'E'  => '@',
            'F'  => '@',
            'P'  => 'dd/mm/yyyy',
            'Q'  => 'dd/mm/yyyy',
            'R'  => 'dd/mm/yyyy',
            'S'  => 'dd/mm/yyyy',
            'T'  => 'dd/mm/yyyy',
            'U'  => 'dd/mm/yyyy',
            'Z'  => '$#,##0.00',
            'AA' => '0.00%',
            'AB' => '$#,##0.00',
            'AC' => '0.00%',
            'AD' => '$#,##0.00',
        ];
    }

    private function date($value): ?float
    {
        if (! $value) {
            return null;
        }

        try {
            return Date::dateTimeToExcel(Carbon::parse($value));
        } catch (\Throwable) {
            return null;
        }
    }

    private function identificationTypeLabel(?string $value): ?string
    {
        return config("crm.identification_types.{$value}", $value);
    }

    private function accountingDocumentTypeLabel(?string $value): ?string
    {
        return $value ? config("crm.accounting_document_types.{$value}", $value) : null;
    }
}
