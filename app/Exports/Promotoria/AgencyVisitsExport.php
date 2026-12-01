<?php

namespace App\Exports\Promotoria;

use App\Services\Promotoria\AgencyVisitService;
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
        private readonly AgencyVisitService $service,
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
            'RUTA REGIONAL',
            'CODIGO BANCO',
            'EJECUTIVO',
            'CEDULA',
            'CORREO',
            'ESTADO',
            'EDITADA',
            'MODIFICADO POR',
            'FECHA MODIFICACION',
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
            $visit['start_time'] ?? null,
            $visit['end_time'] ?? null,
            $visit['modality_label'] ?? null,
            $visit['agency']['name'] ?? null,
            $visit['agency']['path'] ?? null,
            $visit['agency']['bank_code'] ?? null,
            $visit['executive']['name'] ?? null,
            $visit['executive']['cedula'] ?? null,
            $visit['executive']['email'] ?? null,
            $this->stateLabel($visit['visit_state'] ?? null),
            ! empty($visit['is_modified']) ? 'SI' : 'NO',
            $visit['modified_by']['name'] ?? null,
            $this->excelDate($visit['modified_at'] ?? null),
            $visit['notes'] ?? null,
            $visit['justified_by']['name'] ?? null,
            $this->excelDate($visit['justified_at'] ?? null),
            $visit['justification_note'] ?? null,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'N' => NumberFormat::FORMAT_DATE_DATETIME,
            'Q' => NumberFormat::FORMAT_DATE_DATETIME,
        ];
    }

    private function stateLabel(?string $state): string
    {
        return match ($state) {
            'justified' => 'Justificada',
            'overdue' => 'Sin visita (Vencida)',
            default => 'Programada',
        };
    }

    private function excelDate(?string $value): ?float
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
}
