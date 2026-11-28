<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefundRequestService
{
    public static function obtenerRefunds(array $filters): Collection
    {
        return self::query($filters)
            ->orderByDesc('r.id')
            ->get();
    }

    public static function obtenerRefundsNotificacion(array $ids): Collection
    {
        return self::query(['ids' => $ids])
            ->orderByDesc('r.id')
            ->get()
            ->map(fn ($item) => [
                'SUCURSAL'           => $item->regional_nombre,
                'CEDULA'             => $item->identification,
                'NOMBRE DEL CLIENTE' => $item->client_name,
                'N° OPERACIÓN'       => $item->operation_number,
                '# CUENTA'           => $item->account_number,
                'TIPO DE CUENTA'     => $item->account_type,
                'BANCO'              => 'BANCO DEL AUSTRO',
                'PRIMA NETA'         => $item->outstanding_balance,
                'PRIMA TOTAL'        => $item->settled_amount,
                'ID. TICKET'         => $item->ticket_id,
                '# NOTA CREDITO'     => $item->credit_note_number,
                'OBSERVACION'        => $item->observations,
            ]);
    }

    private static function query(array $filters)
    {
        $query = DB::table('refund_requests as r')
            ->leftJoin('desgravamen_feed_headers as c', 'c.id', '=', 'r.credit_id')
            ->leftJoin('proveedores as pc', 'c.insurer_id', '=', 'pc.id')
            ->leftJoin('proveedores as pr', 'r.insurer_id', '=', 'pr.id')
            ->leftJoin('users as usr', 'r.created_by', '=', 'usr.id')
            ->leftJoin('regionales as reg', 'usr.regionalId', '=', 'reg.id')
            ->select(
                'r.*',
                DB::raw('COALESCE(pc.name, pr.name) as proveedor_name'),
                'c.nombre_cliente',
                'c.identificacion',
                'c.cuenta',
                'reg.nombre as regional_nombre'
            );

        if (! empty($filters['ids'])) {
            return $query->whereIn('r.id', $filters['ids']);
        }

        if (! empty($filters['from'])) {
            $query->whereDate('r.created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('r.created_at', '<=', $filters['to']);
        }

        if (! empty($filters['regional'])) {
            $query->where('reg.nombre', 'like', "%{$filters['regional']}%");
        }

        if (! empty($filters['ticket'])) {
            $query->where('r.ticket_id', 'like', "%{$filters['ticket']}%");
        }

        if (! empty($filters['credit_note_number'])) {
            $query->where('r.credit_note_number', 'like', "%{$filters['credit_note_number']}%");
        }

        if (! empty($filters['fecha_from'])) {
            $query->whereDate('r.request_date_ba_gs', '>=', $filters['fecha_from']);
        }

        if (! empty($filters['fecha_to'])) {
            $query->whereDate('r.request_date_ba_gs', '<=', $filters['fecha_to']);
        }

        if (! empty($filters['fecha']) && is_string($filters['fecha'])) {
            $query->whereDate('r.request_date_ba_gs', $filters['fecha']);
        }

        if (! empty($filters['cliente'])) {
            $cliente = $filters['cliente'];

            $query->where(function ($query) use ($cliente) {
                $query->where('c.nombre_cliente', 'like', "%{$cliente}%")
                    ->orWhere('r.client_name', 'like', "%{$cliente}%");
            });
        }

        if (! empty($filters['cedula'])) {
            $cedula = $filters['cedula'];

            $query->where(function ($query) use ($cedula) {
                $query->where('c.identificacion', 'like', "%{$cedula}%")
                    ->orWhere('r.identification', 'like', "%{$cedula}%");
            });
        }

        if (! empty($filters['cuenta'])) {
            $cuenta = $filters['cuenta'];

            $query->where(function ($query) use ($cuenta) {
                $query->where('c.cuenta', 'like', "%{$cuenta}%")
                    ->orWhere('r.operation_number', 'like', "%{$cuenta}%")
                    ->orWhere('r.account_number', 'like', "%{$cuenta}%");
            });
        }

        if (($filters['valor'] ?? null) !== null && is_numeric($filters['valor'])) {
            $query->where('r.outstanding_balance', (float) $filters['valor']);
        }

        if (! empty($filters['status'])) {
            $statusList = is_array($filters['status'])
                ? $filters['status']
                : explode(',', (string) $filters['status']);
            $statusList = array_values(array_filter(array_map('trim', $statusList)));

            if (! empty($statusList)) {
                $query->whereIn('r.refund_status', $statusList);
            }
        }

        if (! empty($filters['solicitado_from'])) {
            $query->whereDate('r.transfer_request_date', '>=', $filters['solicitado_from']);
        }

        if (! empty($filters['solicitado_to'])) {
            $query->whereDate('r.transfer_request_date', '<=', $filters['solicitado_to']);
        }

        if (! empty($filters['solicitado']) && is_string($filters['solicitado'])) {
            $query->whereDate('r.transfer_request_date', $filters['solicitado']);
        }

        if (! empty($filters['insurer_id'])) {
            $insurerList = is_array($filters['insurer_id'])
                ? $filters['insurer_id']
                : explode(',', (string) $filters['insurer_id']);
            $insurerList = array_values(array_filter(array_map('intval', $insurerList)));

            if (! empty($insurerList)) {
                $query->where(function ($query) use ($insurerList) {
                    $query->whereIn('c.insurer_id', $insurerList)
                        ->orWhereIn('r.insurer_id', $insurerList);
                });
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);

            $query->where(function ($query) use ($search) {
                $query->where('c.nombre_cliente', 'like', "%{$search}%")
                    ->orWhere('r.client_name', 'like', "%{$search}%")
                    ->orWhere('c.identificacion', 'like', "%{$search}%")
                    ->orWhere('r.identification', 'like', "%{$search}%")
                    ->orWhere('r.ticket_id', 'like', "%{$search}%")
                    ->orWhere('r.credit_note_number', 'like', "%{$search}%")
                    ->orWhere('c.cuenta', 'like', "%{$search}%")
                    ->orWhere('r.operation_number', 'like', "%{$search}%")
                    ->orWhere('r.account_number', 'like', "%{$search}%")
                    ->orWhere('reg.nombre', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['ready_to_notify'])) {
            $query->where('r.refund_status', '1')
                ->whereNotNull('r.ticket_id')
                ->whereRaw("TRIM(r.ticket_id) <> ''")
                ->whereNotNull('r.credit_note_number')
                ->whereRaw("TRIM(r.credit_note_number) <> ''")
                ->whereNull('r.transfer_request_date');
        }

        if (! empty($filters['identification'])) {
            $identification = $filters['identification'];

            $query->where(function ($query) use ($identification) {
                $query->where('c.identificacion', 'like', "%{$identification}%")
                    ->orWhere('r.identification', 'like', "%{$identification}%")
                    ->orWhere('r.ticket_id', 'like', "%{$identification}%")
                    ->orWhere('r.client_name', 'like', "%{$identification}%");
            });
        }

        if (! empty($filters['notificated'])) {
            $query->where('r.refund_status', '1')
                ->whereNotNull('r.ticket_id')
                ->whereRaw("TRIM(r.ticket_id) <> ''")
                ->whereNotNull('r.credit_note_number')
                ->whereRaw("TRIM(r.credit_note_number) <> ''")
                ->whereNotNull('r.transfer_request_date');
        }

        return $query;
    }
}
