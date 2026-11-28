<?php

namespace App\Exports;

use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class PaymentOrdersExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(private Builder $query) {}

    public function query()
    {
        return $this->query;
    }

    public function headings(): array
    {
        return [
            'ID',
            'Código',
            'Estado',
            'RUC Proveedor',
            'Proveedor',
            'Subtotal',
            'IVA',
            'Ret',
            'Total',
            'Neto',
            'Moneda',
            'Descripción',
            'Fecha Creación',
            'Fecha Transferencia',
        ];
    }

    public function map($row): array
    {
        $subtotal = (float) ($row->subtotal ?? 0);
        $tax = (float) ($row->tax_total ?? 0);
        $ret = (float) ($row->withholding_total ?? 0);
        $total = (float) ($row->total ?? 0);
        $net = max(0, $total - $ret);

        return [
            $row->id,
            $row->code,
            $row->status,
            $row->supplier_ruc,
            $row->supplier_name,
            round($subtotal, 2),
            round($tax, 2),
            round($ret, 2),
            round($total, 2),
            round($net, 2),
            $row->currency ?? 'USD',
            $row->description,
            $this->fmt($row->created_at ?? null),
            $this->fmt($row->transfer_at ?? null),
        ];
    }

    private function fmt($v): ?string
    {
        if (!$v) return null;
        // $v puede ser Carbon o string
        try {
            return \Illuminate\Support\Carbon::parse($v)->format('Y-m-d H:i');
        } catch (\Throwable) {
            return (string) $v;
        }
    }
}