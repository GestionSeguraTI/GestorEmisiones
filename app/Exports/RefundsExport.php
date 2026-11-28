<?php

namespace App\Exports;

use App\Services\RefundRequestService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class RefundsExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping
{
    public function __construct(
        private readonly array $filters
    ) {}

    public function collection(): Collection
    {
        return RefundRequestService::obtenerRefunds($this->filters);
    }

    public function headings(): array
    {
        return [
            'REGIONAL',
            'AGENCIA',
            'CÉDULA',
            'NOMBRE DEL CLIENTE',
            'EJECUTIVO SOLICITANTE',
            'N° OPERACIÓN',
            'N° CUENTA',
            'TIPO DE CUENTA',
            'BANCO',
            'FECHA DE CREACIÓN',
            'FECHA DE REQUERIMIENTO',
            'FECHA REQUERIMIENTO B.A.–G.S.',
            'FECHA REQUERIMIENTO G.S.–CARTERA B.A.',
            'FECHA RESPUESTA CARTERA B.A.',
            'VALOR SALDO INSOLUTO',
            'FECHA SOLICITUD N/C–S.U.',
            'VALOR LIQUIDADO',
            'ID. TICKET',
            'N° NOTA DE CRÉDITO',
            'ESTADO DE DEVOLUCIÓN',
            'FECHA DE SOLICITUD DE TRANSFERENCIA',
            'FECHA DE ENVÍO DE TRANSFERENCIA',
            'OBSERVACIONES G.S.',
            'DETALLE DE OBSERVACIÓN',
            'TIEMPO DE RESPUESTA',
        ];
    }

    public function map($row): array
    {
        return [
            $row->regional_nombre,
            $row->subsidiary,
            $row->identification,
            $row->client_name,
            $row->requesting_executive,
            $row->operation_number,
            $row->account_number,
            $row->account_type,
            $row->bank_name,
            $row->created_at,
            $row->application_date,
            $row->request_date_ba_gs,
            $row->request_date_gs_ba,
            $row->response_date_ba,
            round((float) $row->outstanding_balance, 2),
            $row->credit_note_request_date,
            round((float) $row->settled_amount, 2),
            $row->ticket_id,
            $row->credit_note_number,
            $this->statusLabel($row->refund_status),
            $row->transfer_request_date,
            $row->transfer_sent_date,
            $row->observations,
            $row->observation_detail,
            $this->responseTime($row->request_date_gs_ba, $row->transfer_sent_date),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT,
            'F' => NumberFormat::FORMAT_TEXT,
            'G' => NumberFormat::FORMAT_TEXT,
            'N' => '$#,##0.00',
            'P' => '$#,##0.00',
            'R' => NumberFormat::FORMAT_TEXT,
            'S' => NumberFormat::FORMAT_TEXT,
            'Y' => '0',
        ];
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            '1'     => 'PENDIENTE',
            '2'     => 'LIQUIDADO',
            '3'     => 'NO APLICA',
            default => '',
        };
    }

    private function responseTime(?string $requestDate, ?string $sentDate): ?int
    {
        if (! $requestDate || ! $sentDate) {
            return null;
        }

        return (int) Carbon::parse($requestDate)
            ->startOfDay()
            ->diffInDays(Carbon::parse($sentDate)->startOfDay(), false);
    }
}
