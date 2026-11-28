<?php

namespace App\Exports;

use App\Services\RefundCommissionService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class RefundCommissionsExport implements
    FromCollection,
    WithHeadings,
    WithMapping,
    WithColumnFormatting,
    ShouldAutoSize
{
    public function __construct(
        private readonly RefundCommissionService $service,
        private readonly array $filters,
        private readonly bool $showInsurer = false
    ) {
    }

    public function collection(): Collection
    {
        return $this->service->allItems($this->filters);
    }

    public function headings(): array
    {
        $headings = [
            'FECHA SOLICITUD',
            'FECHA DESEMBOLSO',
            'INICIO CREDITO',
            'FIN CREDITO',
            '# OPERACION',
            'FECHA CANCELACION OP',
            'POLIZA',
            'NC NÚMERO',
            'FECHA EMISION',
            'PRIMA COMPANIA',
            'ASEGURADO',
            'CEDULA',
            'PRIMA NETA NC',
            'PRIMA TOTAL',
            '% COMISION',
            'COMISION CALCULADA',
            'ESTADO',
        ];

        if ($this->showInsurer) {
            array_splice($headings, 1, 0, 'ASEGURADORA');
        }

        return $headings;
    }

    public function map($row): array
    {
        $mapped = [
            $row->request_date_ba_gs ?? $row->request_date_gs_ba ?? null,
            $row->transfer_sent_date,
            $row->desembolso,
            $row->vencimiento,
            $row->operation_number,
            $row->credit_note_request_date,
            $row->company_policy_number ?: $row->policy_number,
            $row->credit_note_number,
            $row->company_issue_date,
            $row->company_premium === null
                ? null
                : round((float) $row->company_premium, 2),
            $row->client_name,
            $row->identification,
            round((float) $row->outstanding_balance, 2),
            round((float) $row->settled_amount, 2),
            $row->commission_percentage === null
                ? null
                : round((float) $row->commission_percentage, 4),
            round((float) $row->calculated_commission, 2),
            $this->statusLabel($row->refund_status),
        ];

        if ($this->showInsurer) {
            array_splice($mapped, 1, 0, [$row->insurer_name ?? '']);
        }

        return $mapped;
    }

    public function columnFormats(): array
    {
        if ($this->showInsurer) {
            return [
                'F' => NumberFormat::FORMAT_TEXT,
                'H' => NumberFormat::FORMAT_TEXT,
                'K' => '$#,##0.00',
                'M' => NumberFormat::FORMAT_TEXT,
                'N' => '$#,##0.00',
                'O' => '$#,##0.00',
                'P' => '0.0000',
                'Q' => '$#,##0.00',
            ];
        }

        return [
            'E' => NumberFormat::FORMAT_TEXT,
            'G' => NumberFormat::FORMAT_TEXT,
            'I' => '$#,##0.00',
            'K' => NumberFormat::FORMAT_TEXT,
            'L' => '$#,##0.00',
            'M' => '$#,##0.00',
            'N' => '0.0000',
            'O' => '$#,##0.00',
        ];
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            '1' => 'PENDIENTE',
            '2' => 'LIQUIDADO',
            '3' => 'NO APLICA',
            default => '',
        };
    }
}
