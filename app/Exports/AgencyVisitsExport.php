<?php

namespace App\Exports;

use App\Services\AgencyVisitCalendarService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class AgencyVisitsExport implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping
{
    public function __construct(
        private readonly AgencyVisitCalendarService $service,
        private readonly array $filters
    ) {}

    public function collection(): Collection
    {
        return $this->service->items($this->filters);
    }

    public function headings(): array
    {
        return [
            'FECHA',
            'HORA INICIO',
            'HORA FIN',
            'MODALIDAD',
            'AGENCIA',
            'CODIGO BANCO',
            'PROVEEDOR',
            'USUARIO',
            'IDENTIFICACION',
            'ESTADO',
            'CHECKIN',
            'CHECKOUT',
            'MODIFICADA',
            'MODIFICADO POR',
            'FECHA MODIFICACION',
            'COMENTARIOS',
            'NOTAS',
            'JUSTIFICADA POR',
            'FECHA JUSTIFICACION',
            'NOTA JUSTIFICACION',
        ];
    }

    public function map($visit): array
    {
        return [
            $visit['scheduled_date'] ?? null,
            $this->time($visit['start_time'] ?? null),
            $this->time($visit['end_time'] ?? null),
            $visit['modality_label'] ?? null,
            $visit['agency']['name'] ?? null,
            $visit['agency']['bank_code'] ?? null,
            $visit['insurer']['name'] ?? null,
            $visit['user']['name'] ?? null,
            $visit['user']['identificacion'] ?? null,
            $this->stateLabel($visit['visit_state'] ?? null),
            $this->dateTime($visit['checkin_at'] ?? null),
            $this->dateTime($visit['checkout_at'] ?? null),
            ! empty($visit['is_modified']) ? 'SI' : 'NO',
            $visit['modified_by']['name'] ?? null,
            $this->dateTime($visit['modified_at'] ?? null),
            $visit['comments_count'] ?? 0,
            $visit['notes'] ?? null,
            $visit['justified_by']['name'] ?? null,
            $this->dateTime($visit['justified_at'] ?? null),
            $visit['justification_note'] ?? null,
        ];
    }

    private function time(?string $value): ?string
    {
        return $value ? substr($value, 0, 5) : null;
    }

    private function dateTime(?string $value): ?float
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

    public function columnFormats(): array
    {
        return [
            'I' => NumberFormat::FORMAT_TEXT,
            'K' => 'yyyy-mm-dd hh:mm',
            'L' => 'yyyy-mm-dd hh:mm',
            'O' => 'yyyy-mm-dd hh:mm',
            'S' => 'yyyy-mm-dd hh:mm',
        ];
    }

    private function stateLabel(?string $state): string
    {
        return match ($state) {
            'completed' => 'VISITA',
            'justified' => 'VISITA',
            'overdue'   => 'SIN VISITA',
            default     => 'PENDIENTE',
        };
    }
}
