<?php

// app/Imports/NcCompaniaImport.php

namespace App\Imports;

use App\Imports\Concerns\ParsesExcelDates;
use App\Models\NcCompania;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class NcCompaniaImport implements ToModel, WithHeadingRow
{
    use ParsesExcelDates;

    public function headingRow(): int
    {
        return 1;
    }

    public function model(array $row)
    {

        $r = $this->normalize($row);

        return new NcCompania([
            'poliza' => $r['poliza'] ?? null,
            'endoso' => $r['endoso'] ?? null,
            'factura' => $r['factura'] ?? null,
            'ticket' => $r['ticket'] ?? null,
            'contratante' => $r['contratante'] ?? null,
            'asegurado' => $r['asegurado'] ?? null,
            'fecha_emision' => $this->parseExcelDate($r['fecha_emision'] ?? null),
            'vigencia_desde' => $this->parseExcelDate($r['vigencia_desde'] ?? null),
            'vigencia_hasta' => $this->parseExcelDate($r['vigencia_hasta'] ?? null),
            'prima' => $r['prima'] ?? null,
            'total_nc' => Arr::get($r, 'total_nc') ?? Arr::get($r, 'total_nc_'),
            'pje_iva' => Arr::get($r, 'pje_iva') ?? Arr::get($r, 'pje_iva_'),
            'suma_aseg' => Arr::get($r, 'suma_aseg') ?? Arr::get($r, 'suma_asegurada'),
            'imp_comis_me' => Arr::get($r, 'imp_comis_me') ?? Arr::get($r, 'importe_comision_me'),
            'tipo_endoso' => $r['tipo_endoso'] ?? null,
            'tipo_endoso_2' => Arr::get($r, 'tipo_endoso_2') ?? Arr::get($r, 'tipo_endoso 2'),
            'motivo_endoso' => $r['motivo_endoso'] ?? null,
            'provincia' => $r['provincia'] ?? null,
            'ciudad' => $r['ciudad'] ?? null,
            'direccion' => $r['direccion'] ?? null,
            'mail' => $r['mail'] ?? null,
            'si_no_vinculado' => Arr::get($r, 'si-no_vinculado') ?? Arr::get($r, 'si_no_vinculado'),
            'nro_aseg_ciruc' => Arr::get($r, 'nro_aseg_ciruc') ?? Arr::get($r, 'nro_aseg_ciruc_'),
            'source_file' => request()->file('file')?->getClientOriginalName(),
            'uploaded_by' => auth()->id(),
        ]);
    }

    private function normalize(array $row): array
    {
        $out = [];
        foreach ($row as $k => $v) {
            $key = Str::of($k)
                ->lower()
                ->replace([' ', '.', '-', '–'], ['_', '_', '_', '_'])
                ->replace(['ó', 'á', 'é', 'í', 'ú', 'ñ'], ['o', 'a', 'e', 'i', 'u', 'n'])
                ->__toString();
            $out[$key] = is_string($v) ? trim($v) : $v;
        }

        return $out;
    }

    private function d($value)
    {
        if (! $value) {
            return null;
        }
        // Maatwebsite/Excel usually parses Excel dates to Carbon already; fallback:
        try {
            return \Carbon\Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
