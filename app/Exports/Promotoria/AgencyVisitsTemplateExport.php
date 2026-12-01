<?php

namespace App\Exports\Promotoria;

use App\Models\General\Agency;
use App\Models\General\AgencyExecutiveAssignment;
use App\Models\General\Executive;
use App\Services\Promotoria\AgencyVisitService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AgencyVisitsTemplateExport implements WithMultipleSheets
{
    public function __construct(private readonly AgencyVisitService $service) {}

    public function sheets(): array
    {
        $agencies = $this->service->agencyTreeOptions();
        $executives = $this->service->executiveOptions();

        return [
            new AgencyVisitsScheduleTemplateSheet($agencies, $executives),
            new AgencyVisitsAgenciesCatalogSheet($agencies, $executives),
            new AgencyVisitsExecutivesCatalogSheet($agencies, $executives),
        ];
    }
}

class AgencyVisitsScheduleTemplateSheet implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        private readonly array $agencies,
        private readonly array $executives
    ) {}

    public function title(): string
    {
        return 'Programacion';
    }

    public function headings(): array
    {
        return [
            'codigo_agencia',
            'agencia',
            'cedula_ejecutivo',
            'ejecutivo',
            'fecha_programada',
            'hora_inicio',
            'hora_fin',
            'modalidad',
            'notas',
        ];
    }

    public function collection(): Collection
    {
        $sampleAgency = collect($this->agencies)->first(fn (array $a) => ! $a['has_children']) ?? ($this->agencies[0] ?? null);
        $sampleExec = $this->executives[0] ?? null;

        if (! $sampleAgency || ! $sampleExec) {
            return collect();
        }

        return collect([
            [
                $sampleAgency['bank_code'] ?: (string) $sampleAgency['id'],
                $sampleAgency['name'],
                $sampleExec['cedula'] ?: $sampleExec['email'],
                $sampleExec['name'],
                now()->addDay()->toDateString(),
                '09:00',
                '10:00',
                'Presencial',
                'Fila de ejemplo (puede editarse o reemplazarse)',
            ],
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '07273D']],
            ],
        ];
    }
}

class AgencyVisitsAgenciesCatalogSheet implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        private readonly array $agencies,
        private readonly array $executives
    ) {}

    public function title(): string
    {
        return 'Agencias';
    }

    public function headings(): array
    {
        return [
            'id_agencia',
            'codigo_agencia',
            'agencia',
            'nivel',
            'ruta_jerarquica',
            'ejecutivos_vigentes',
        ];
    }

    public function collection(): Collection
    {
        $byAgency = [];
        foreach ($this->executives as $exec) {
            foreach ($exec['active_agency_ids'] ?? [] as $agId) {
                $byAgency[$agId][] = $exec['name'] . ' (' . $exec['cedula'] . ')';
            }
        }

        return collect($this->agencies)->map(fn (array $ag): array => [
            $ag['id'],
            $ag['bank_code'],
            str_repeat('— ', $ag['depth']) . $ag['name'],
            $ag['has_children'] ? 'Regional / Padre' : 'Agencia',
            $ag['path'],
            implode(', ', $byAgency[$ag['id']] ?? []),
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0369A1']],
            ],
        ];
    }
}

class AgencyVisitsExecutivesCatalogSheet implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        private readonly array $agencies,
        private readonly array $executives
    ) {}

    public function title(): string
    {
        return 'Ejecutivos';
    }

    public function headings(): array
    {
        return [
            'id_ejecutivo',
            'nombre_ejecutivo',
            'cedula_ejecutivo',
            'correo_ejecutivo',
            'agencia_vigente_hoy',
            'codigo_agencia_vigente',
        ];
    }

    public function collection(): Collection
    {
        $agencyMap = collect($this->agencies)->keyBy('id');

        return collect($this->executives)->map(function (array $exec) use ($agencyMap): array {
            $activeNames = [];
            $activeCodes = [];
            foreach ($exec['active_agency_ids'] ?? [] as $agId) {
                if ($ag = $agencyMap->get($agId)) {
                    $activeNames[] = $ag['path'];
                    if (! empty($ag['bank_code'])) {
                        $activeCodes[] = $ag['bank_code'];
                    }
                }
            }

            return [
                $exec['id'],
                $exec['name'],
                $exec['cedula'],
                $exec['email'],
                implode(' | ', $activeNames),
                implode(' | ', $activeCodes),
            ];
        });
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0369A1']],
            ],
        ];
    }
}
