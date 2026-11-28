<?php
namespace App\Exports;

use App\Models\Marcacion;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use App\Services\MarcacionService;
use Illuminate\Support\Collection;

class MarcacionesExport implements FromCollection, WithHeadings
{
    protected $from;
    protected $to;

    public function __construct($from, $to)
    {
        $this->from = $from;
        $this->to = $to;
    }

    public function collection(): Collection
    {
        return MarcacionService::obtenerConUsuarioYRegional($this->from, $this->to);
    }
    
    public function headings(): array
    {
        return [
            'ID',
            'FECHA',
            'CEDULA',
            'USUARIO',
            'REGIONAL',
            'UBICACIÓN',
            'HORA'
        ];
    }
}

