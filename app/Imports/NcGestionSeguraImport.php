<?php

namespace App\Imports;

use App\Imports\Concerns\ParsesExcelDates;
use App\Models\NcGestionSegura;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class NcGestionSeguraImport implements ToModel, WithHeadingRow
{
    use ParsesExcelDates;

    public function headingRow(): int
    {
        return 1;
    }

    public function model(array $row)
    {
        $r = $this->normalize($row);

        return new NcGestionSegura([
            'sucursal' => $r['sucursal'] ?? null,
            'ticket' => $r['ticket'] ?? null,
            'cedula' => $r['cedula'] ?? null,
            'nombre_cliente' => $r['nombre_cliente'] ?? null,
            'ejecutivo_banco_solicitante' => $r['ejecutivo_del_banco_solicitante'] ?? $r['ejecutivo_banco_solicitante'] ?? null,
            'nro_operacion' => $r['n__operacion'] ?? $r['n_operacion'] ?? null,
            'fecha_req_ba_gs' => $this->parseExcelDate($r['fecha_requerimiento_ba_-_gs'] ?? $r['fecha_requerimiento_ba_gs'] ?? null),
            'fecha_req_gs_ba' => $this->parseExcelDate($r['fecha_requerimiento_gs_-_cartera_ba'] ?? $r['fecha_requerimiento_gs_ba'] ?? null),
            'valor_liquidacion' => $r['valor_de_liquidacion'] ?? null,
            'status' => $r['status'] ?? null,
            'fecha_entrega_negativa' => $this->parseExcelDate($r['fecha_de_entrega_o_negativa_a_ejecutivo_del_banco_o_ultimo_requerimiento_a_aseguradora'] ?? null),
            'observaciones_gs' => $r['observaciones_gs'] ?? null,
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
                ->replace([' ', '.', '-', '–', '/', '°'], ['_', '_', '_', '_', '_', 'n'])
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
        try {
            return \Carbon\Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
