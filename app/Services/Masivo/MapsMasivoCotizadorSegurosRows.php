<?php

namespace App\Services\Masivo;

trait MapsMasivoCotizadorSegurosRows
{
    /**
     * Columnas que existen en la tabla local y deben sincronizarse.
     *
     * @var array<int, string>
     */
    private array $destinationColumns = [
        'id_origen',
        'ciudad',
        'region',
        'cliente_nombre',
        'identificacion',
        'tipo_identificacion',
        'producto',
        'producto_nom_com',
        'vendedor_nombre',
        'vendedor_ident',
        'fecha_inicio',
        'fecha_venta',
        'fecha_fin',
        'cobro_ult_fecha',
        'vendedor_id',
        'estado',
        'aseguradora',
        'aseguradora_id',
        'agencia',
        'agencia_codigo',
        'agencia_id',
        'num_cobros',
        'cobro_monto',
        'tarifa',
        'tarifa_neta',
        'total_pagos',
        'ba',
        'tamanio_agencia',
        'ola',
        'vendedor_email',
        'comision',
        'incentivo',
        'mes',
        'mes_venta',
        'adjuntos',
        'tabla',
        'sucursal_id',
        'forma_pago',
        'producto_cod',
        'product_id',
        'origen',
        'recepcion_fecha',
    ];

    /**
     * Mapa origen => destino para la vista remota.
     *
     * @var array<string, string>
     */
    private array $sourceToDestinationMap = [
        'id' => 'id_origen',
        'ciudad' => 'ciudad',
        'region' => 'region',
        'clienteNombre' => 'cliente_nombre',
        'identificacion' => 'identificacion',
        'tipoIdentificacion' => 'tipo_identificacion',
        'producto' => 'producto',
        'productoNomCom' => 'producto_nom_com',
        'vendedorNombre' => 'vendedor_nombre',
        'vendedorIdent' => 'vendedor_ident',
        'fechaInicio' => 'fecha_inicio',
        'fechaVenta' => 'fecha_venta',
        'fechaFin' => 'fecha_fin',
        'cobroUltFecha' => 'cobro_ult_fecha',
        'vendedorId' => 'vendedor_id',
        'estado' => 'estado',
        'aseguradora' => 'aseguradora',
        'aseguradoraId' => 'aseguradora_id',
        'agencia' => 'agencia',
        'agenciaCodigo' => 'agencia_codigo',
        'agenciaId' => 'agencia_id',
        'numCobros' => 'num_cobros',
        'cobroMonto' => 'cobro_monto',
        'tarifa' => 'tarifa',
        'tarifaNeta' => 'tarifa_neta',
        'totalPagos' => 'total_pagos',
        'BA' => 'ba',
        'tamanioAgencia' => 'tamanio_agencia',
        'ola' => 'ola',
        'vendedorEmail' => 'vendedor_email',
        'comision' => 'comision',
        'incentivo' => 'incentivo',
        'mes' => 'mes',
        'mesVenta' => 'mes_venta',
        'adjuntos' => 'adjuntos',
        'tabla' => 'tabla',
        'sucursalId' => 'sucursal_id',
        'formaPago' => 'forma_pago',
        'productoCod' => 'producto_cod',
        'productId' => 'product_id',
        'origen' => 'origen',
        'recepcionFecha' => 'recepcion_fecha',
    ];

    /**
     * Mapea un registro del origen hacia la estructura de la tabla local.
     */
    private function mapMasivoRow(object $row, $startedAt): array
    {
        $payload = array_fill_keys($this->destinationColumns, null);

        foreach ($this->sourceToDestinationMap as $sourceColumn => $destinationColumn) {           
                $payload[$destinationColumn] = $row->{$sourceColumn} ?? null;
        }

        $payload['id_origen'] = blank($payload['id_origen'] ?? null)  ? null  : trim($payload['id_origen']);
        $payload['num_cobros'] = $payload['num_cobros'] ?? 0;
        $payload['created_at'] = $startedAt;

        return $payload;
    }

    /**
     * Columnas actualizables para un upsert por id remoto.
     *
     * @return array<int, string>
     */
    private function upsertColumns(): array
    {
        return [
            ...array_values(array_diff($this->destinationColumns, ['id'])),
            'updated_at',
        ];
    }
}
