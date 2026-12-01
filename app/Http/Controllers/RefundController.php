<?php

namespace App\Http\Controllers;

use App\Exports\RefundsExport;
use App\Exports\RefundCommissionsExport;
use App\Events\RefundRequestCreated;
use App\Events\RefundRequestSettled;
use App\Models\General\Executive;
use App\Services\RefundCommissionService;
use App\Services\RefundRequestLogService;
use App\Services\RefundRequestService;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class RefundController extends Controller
{
    private function loadCreditDetailsByHeaderUuid(?string $headerUuid)
    {
        if (! $headerUuid) {
            return collect();
        }

        return DB::table('desgravamen_feed_details')
            ->where('header_uuid', $headerUuid)
            ->whereNotNull('fecha_vencimiento')
            ->orderBy('fecha_vencimiento')
            ->orderBy('numero_pago')
            ->get();
    }

    private function calculateRefundAmountFromDetails(object $credit, Carbon $requestDate, bool $useCreditCapital = false): float
    {
        $disbursementDate = Carbon::parse($credit->desembolso);
        $headerDueDate = Carbon::parse($credit->vencimiento);

        if ($requestDate->lt($disbursementDate)) {
            throw new \InvalidArgumentException('La fecha debe ser mayor o igual al desembolso.');
        }

        if ($requestDate->gt($headerDueDate)) {
            throw new \InvalidArgumentException('La fecha debe ser menor o igual al vencimiento.');
        }

        $details = $this->loadCreditDetailsByHeaderUuid($credit->uuid);

        if ($details->isEmpty()) {
            throw new \InvalidArgumentException('No existen cuotas del feed para calcular la nota de crédito.');
        }

        $activeIndex = $details->search(function ($detail) use ($requestDate) {
            return Carbon::parse($detail->fecha_vencimiento)->gte($requestDate);
           //return Carbon::parse($detail->fecha_vencimiento)->lte($requestDate);
        });


        if ($activeIndex === false) {
            throw new \InvalidArgumentException('No se encontró una cuota vigente para la fecha seleccionada.');
        }

        $activeDetail = $details->get($activeIndex);
        $previousDetail = $activeIndex > 0 ? $details->get($activeIndex - 1) : null;

        $rangeStart = $activeDetail->numero_pago == 1
            ? $disbursementDate->copy()
            : Carbon::parse($previousDetail?->fecha_vencimiento);
        $rangeEnd = Carbon::parse($activeDetail->fecha_vencimiento);

        if ($requestDate->lt($rangeStart) || $requestDate->gt($rangeEnd)) {
            throw new \InvalidArgumentException('La fecha no pertenece al rango de la cuota encontrada.');
        }

        $days = (int) $requestDate->diffInDays($rangeEnd); // + 1; (Carbon 3 devuelve float)
        $dailyRate = ((float) $activeDetail->tasa_seguro) / 36;
        $dailyValueBase = $useCreditCapital
            ? (float) $credit->capital
            : (float) $activeDetail->saldo_capital;
        $dailyValue = ($dailyValueBase * ($dailyRate/ 1000)) ;
        $currentInstallmentAmount = $days * $dailyValue;

        $futureInsuranceAmount = $details
            ->filter(fn ($detail) => (int) $detail->numero_pago > (int) $activeDetail->numero_pago)
            ->sum(fn ($detail) => (float) $detail->valor_seguro);

        $amount = round($currentInstallmentAmount + $futureInsuranceAmount, 2);

        if ($amount <= 0) {
            throw new \InvalidArgumentException('El valor calculado no es válido.');
        }

        return $amount;
    }

    private function emptyCredit(array $overrides = []): object
    {
        return (object) array_merge([
            'id' => null,
            'insurer_id' => null,
            'identificacion' => null,
            'nombre_cliente' => null,
            'proveedor_name' => null,
            'nombre_sucursal' => null,
            'cuenta' => null,
            'capital' => null,
            'desembolso' => null,
            'tasa_seguro' => null,
            'seguro' => null,
            'vencimiento' => null,
        ], $overrides);
    }

    public function index()
    {
        return Inertia::render('Refund/Index', [
            'items' => [],
            'filters' => ['identification' => null],
        ]);
    }

    public function create($id)
    {
        $providers = Proveedor::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $credit = DB::table('desgravamen_feed_headers as dfh')
            ->leftJoin('proveedores as p', 'dfh.insurer_id', '=', 'p.id')
            ->where('dfh.id', $id)
            ->select(
                'dfh.*',
                'p.name as proveedor_name'
            )
            ->first();

        if (! $credit) {
            $credit = $this->emptyCredit();
        }

        return Inertia::render('Refund/Form', [
            'credit' => $credit,
            'creditDetails' => $this->loadCreditDetailsByHeaderUuid($credit->uuid ?? null)->values(),
            'providers' => $providers,
        ]);
    }

    public function edit(Request $request, $id)
    {
        $providers = Proveedor::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $refund = DB::table('refund_requests')->find($id);
        $credit = null;

        if ($refund?->credit_id) {
            $credit = DB::table('desgravamen_feed_headers as dfh')
                ->leftJoin('proveedores as p', 'dfh.insurer_id', '=', 'p.id')
                ->where('dfh.id', $refund->credit_id)
                ->select(
                    'dfh.*',
                    'p.name as proveedor_name'
                )
                ->first();
        }

        if (! $credit) {
            $credit = $this->emptyCredit([
                'id' => $refund->credit_id,
                'insurer_id' => $refund->insurer_id,
                'identificacion' => $refund->identification,
                'nombre_cliente' => $refund->client_name,
                'proveedor_name' => optional($providers->firstWhere('id', $refund->insurer_id))->name,
                'nombre_sucursal' => $refund->subsidiary,
                'cuenta' => $refund->operation_number,
            ]);
        }

        $executive = $refund?->requesting_executive_id
            ? Executive::query()->find($refund->requesting_executive_id)
            : null;

        $executive ??= $refund?->requesting_executive
            ? Executive::query()
                ->where('name', $refund->requesting_executive)
                ->first()
            : null;

        return Inertia::render('Refund/Form', [
            'credit' => $credit,
            'creditDetails' => $this->loadCreditDetailsByHeaderUuid($credit->uuid ?? null)->values(),
            'refund' => $refund,
            'executiveId' => $executive?->id,
            'executiveEmail' => $executive?->email,
            'providers' => $providers,
            'returnQuery' => ltrim(trim((string) $request->input('_return_query', '')), '?'),
        ]);
    }

    public function search(Request $request)
    {
        $identification = trim((string) $request->input('identification'));

        $items = DB::table('desgravamen_feed_headers as dfh')
            ->leftJoin('proveedores as p', 'dfh.insurer_id', '=', 'p.id')
            ->leftJoin('refund_requests as rr', 'dfh.id', '=', 'rr.credit_id')
            ->select(
                'dfh.*',
                'p.name as proveedor_name',
                'rr.id as refund_id',
                'rr.refund_status'
            );

        if ($identification !== '') {
            $items->where(function ($query) use ($identification) {
                $query->where('dfh.identificacion', 'like', "%{$identification}%")
                    ->orWhere('dfh.nombre_cliente', 'like', "%{$identification}%")
                    ->orWhere('dfh.cuenta', 'like', "%{$identification}%");
            });
        }

        $items = $items->get();
        
        if ($items->count() === 1  && !$items->first()->refund_id ) {
            return redirect()->route('refunds.create', $items->first()->id
            );
        }

        return Inertia::render('Refund/Index', [
            'items' => $items,
            'filters' => ['identification' => $identification],
        ]);
    }

    public function store(Request $request)
    {
        $hasCredit = $request->filled('credit_id');

        $rules = [
            'credit_id' => [$hasCredit ? 'required' : 'nullable', 'exists:desgravamen_feed_headers,id'],
            'request_date' => ['required', 'date'],
            'application_date' => ['nullable', 'date'],
            'requesting_executive_id' => ['nullable', 'integer', 'exists:executives,id'],
            'requesting_executive' => ['nullable', 'string', 'max:255'],
            'observation' => ['nullable', 'string'],
            'refund_status' => ['required', 'in:1,2,3'],
            'account_type' => ['required', 'in:AHORROS,CORRIENTE'],
            'account_number' => ['nullable', 'string'],
            'settled_amount' => ['nullable', 'numeric', 'gt:0'],
        ];

        if ($hasCredit) {
            $rules['outstanding_balance'] = ['nullable', 'numeric'];
        } else {
            $rules['insurer_id'] = ['required', 'exists:proveedores,id'];
            $rules['identification'] = ['required', 'string', 'max:20'];
            $rules['client_name'] = ['required', 'string', 'max:255'];
            $rules['subsidiary'] = ['required', 'string', 'max:255'];
            $rules['operation_number'] = ['required', 'string', 'max:255'];
            $rules['outstanding_balance'] = ['required', 'numeric', 'gt:0'];
        }

        $data = $request->validate($rules);
        $executive = ! empty($data['requesting_executive_id'])
            ? Executive::query()->find($data['requesting_executive_id'])
            : null;
        //dd($data);

        $requestDate = Carbon::parse($data['request_date']);
        $amount = null;
        $credit = null;
        
        if ($hasCredit) {
            $credit = DB::table('desgravamen_feed_headers')->find($data['credit_id']);

            if (! $credit) {
                return back()->withErrors(['credit' => 'Crédito no encontrado']);
            }
        }
            /*
            try {
                $amount = $this->calculateRefundAmountFromDetails($credit, $requestDate);
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors([
                    'request_date' => $e->getMessage(),
                ]);
            }
        } else {
            $amount = round((float) $data['outstanding_balance'], 2);
        } */
        if ($request->filled('settled_amount')) {
            $settled_amount = round((float) $data['settled_amount'], 2);
            $amount = round($settled_amount / 1.04, 2);
        } else {
            $amount = round((float) $data['outstanding_balance'], 2);
            $settled_amount = round($amount * 1.04, 2);
        }


       
        $refundId = DB::table('refund_requests')->insertGetId([
            'created_by' => auth()->id(),
            'credit_id'     => $credit?->id,
            'insurer_id'   => $credit?->insurer_id ?? $data['insurer_id'] ?? null,
            'identification'=> $credit?->identificacion ?? $data['identification'],
            'client_name'   => $credit?->nombre_cliente ?? $data['client_name'],
            'operation_number'     => $credit?->cuenta ?? $data['operation_number'],
            'subsidiary'     => $credit?->nombre_sucursal ?? $data['subsidiary'],

            'account_type' =>   $data['account_type'] ?? 'AHORROS',
            'account_number' => $data['account_number'] ?? null,
            
            'refund_status'   => $data['refund_status'] ?? null,
            'application_date' => $data['application_date'] ?? null,
            'requesting_executive_id' => $executive?->id,
            'requesting_executive' => $executive?->name ?? ($data['requesting_executive'] ?? null),
            'request_date_ba_gs'  => $requestDate,
            'outstanding_balance'        => $amount,
            'settled_amount'        => $settled_amount,
            'observations'   => $data['observation'] ?? null,

            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        event(new RefundRequestCreated((int) $refundId));

        return redirect()
            ->route('refunds.index')
            ->with('success', 'Nota de crédito generada correctamente.');
    }

    public function list(Request $request)
    {
        $filters = $this->refundListFilters($request);

        $query = DB::table('refund_requests as r')
            ->leftJoin('desgravamen_feed_headers as c', 'c.id', '=', 'r.credit_id')
            ->leftJoin('proveedores as pc', 'c.insurer_id', '=', 'pc.id')
            ->leftJoin('proveedores as pr', 'r.insurer_id', '=', 'pr.id')
            ->leftJoin('users as usr', 'r.created_by', '=', 'usr.id')
            ->leftJoin('regionales as reg', 'usr.regionalId', '=', 'reg.id');

        // Filtros de fecha base si vienen
        if (! empty($filters['from'])) {
            $query->whereDate('r.created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('r.created_at', '<=', $filters['to']);
        }

        // Filtros específicos por columna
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
            $query->where(function ($q) use ($cliente) {
                $q->where('c.nombre_cliente', 'like', "%{$cliente}%")
                    ->orWhere('r.client_name', 'like', "%{$cliente}%");
            });
        }

        if (! empty($filters['cedula'])) {
            $cedula = $filters['cedula'];
            $query->where(function ($q) use ($cedula) {
                $q->where('c.identificacion', 'like', "%{$cedula}%")
                    ->orWhere('r.identification', 'like', "%{$cedula}%");
            });
        }

        if (! empty($filters['cuenta'])) {
            $cuenta = $filters['cuenta'];
            $query->where(function ($q) use ($cuenta) {
                $q->where('c.cuenta', 'like', "%{$cuenta}%")
                    ->orWhere('r.operation_number', 'like', "%{$cuenta}%")
                    ->orWhere('r.account_number', 'like', "%{$cuenta}%");
            });
        }

        if ($filters['valor'] !== null && is_numeric($filters['valor'])) {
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
                $query->where(function ($q) use ($insurerList) {
                    $q->whereIn('c.insurer_id', $insurerList)
                      ->orWhereIn('r.insurer_id', $insurerList);
                });
            }
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('c.nombre_cliente', 'like', "%{$search}%")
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

        if (! empty($filters['identification'])) {
            $identification = $filters['identification'];
            $query->where(function ($q) use ($identification) {
                $q->where('c.identificacion', 'like', "%{$identification}%")
                    ->orWhere('r.identification', 'like', "%{$identification}%")
                    ->orWhere('r.ticket_id', 'like', "%{$identification}%")
                    ->orWhere('r.client_name', 'like', "%{$identification}%");
            });
        }

        if ($filters['ready_to_notify']) {
            $query->where('r.refund_status', '1')
                ->whereNotNull('r.ticket_id')
                ->whereRaw("TRIM(r.ticket_id) <> ''")
                ->whereNotNull('r.credit_note_number')
                ->whereRaw("TRIM(r.credit_note_number) <> ''")
                ->whereNull('r.transfer_request_date');
        }

        if ($filters['notificated']) {
            $query->where('r.refund_status', '1')
                ->whereNotNull('r.ticket_id')
                ->whereRaw("TRIM(r.ticket_id) <> ''")
                ->whereNotNull('r.credit_note_number')
                ->whereRaw("TRIM(r.credit_note_number) <> ''")
                ->whereNotNull('r.transfer_request_date');
        }

        // 1. Estadísticas calculadas en un único query agrupado antes de paginar
        $statsRow = (clone $query)
            ->selectRaw("
                COALESCE(SUM(r.outstanding_balance), 0) as requested_amount,
                COUNT(r.id) as requested_count,
                COALESCE(SUM(CASE WHEN r.refund_status = '1' THEN r.outstanding_balance ELSE 0 END), 0) as pending_amount,
                COUNT(CASE WHEN r.refund_status = '1' THEN 1 END) as pending_count,
                COALESCE(SUM(CASE WHEN r.refund_status = '2' THEN r.outstanding_balance ELSE 0 END), 0) as settled_amount,
                COUNT(CASE WHEN r.refund_status = '2' THEN 1 END) as settled_count,
                COALESCE(SUM(CASE WHEN r.refund_status = '3' THEN r.outstanding_balance ELSE 0 END), 0) as not_applicable_amount,
                COUNT(CASE WHEN r.refund_status = '3' THEN 1 END) as not_applicable_count
            ")
            ->first();

        $stats = [
            'requestedAmount' => round((float) ($statsRow->requested_amount ?? 0), 2),
            'requestedCount' => (int) ($statsRow->requested_count ?? 0),
            'pendingAmount' => round((float) ($statsRow->pending_amount ?? 0), 2),
            'pendingCount' => (int) ($statsRow->pending_count ?? 0),
            'settledAmount' => round((float) ($statsRow->settled_amount ?? 0), 2),
            'settledCount' => (int) ($statsRow->settled_count ?? 0),
            'notApplicableAmount' => round((float) ($statsRow->not_applicable_amount ?? 0), 2),
            'notApplicableCount' => (int) ($statsRow->not_applicable_count ?? 0),
        ];

        // 2. Mapeo de columnas para ordenamiento seguro
        $sortableColumns = [
            'id' => 'r.id',
            'regional' => 'reg.nombre',
            'ticket' => 'r.ticket_id',
            'credit_note_number' => 'r.credit_note_number',
            'insurer_id' => DB::raw('COALESCE(pc.name, pr.name)'),
            'proveedor' => DB::raw('COALESCE(pc.name, pr.name)'),
            'fecha' => 'r.request_date_ba_gs',
            'cliente' => DB::raw('COALESCE(c.nombre_cliente, r.client_name)'),
            'cedula' => DB::raw('COALESCE(c.identificacion, r.identification)'),
            'cuenta' => DB::raw('COALESCE(c.cuenta, r.operation_number, r.account_number)'),
            'status' => 'r.refund_status',
            'estado' => 'r.refund_status',
            'valor' => 'r.outstanding_balance',
            'solicitado' => 'r.transfer_request_date',
        ];

        $sortBy = $filters['sort_by'];
        $sortDirection = $filters['sort_direction'];
        $orderColumn = $sortableColumns[$sortBy] ?? 'r.created_by';

        // 3. Selección y paginación
        $items = $query
            ->select(
                'r.*',
                DB::raw('COALESCE(pc.name, pr.name) as proveedor_name'),
                'c.nombre_cliente',
                'c.identificacion',
                'c.cuenta',
                'reg.nombre'
            )
            ->orderBy($orderColumn, $sortDirection)
            ->orderBy('r.id', $sortDirection)
            ->paginate($filters['per_page'])
            ->withQueryString();

        return Inertia::render('Refund/RefundIndex', [
            'items' => $items,
            'stats' => $stats,
            'filters' => $filters,
            'providers' => Proveedor::query()
                ->whereIn('id', config('desgravamen.insurers_selectables', []))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function logs(int $id, RefundRequestLogService $service)
    {
        abort_unless(
            DB::table('refund_requests')->where('id', $id)->exists(),
            404
        );

        return response()->json([
            'refund_request_id' => $id,
            'logs' => $service->forRefund($id),
        ]);
    }

    public function resendLog(int $id)
    {
        $log = DB::table('refund_request_logs')->where('id', $id)->first();

        abort_unless($log, 404);

        if (! in_array($log->result, ['enviado', 'error'], true)) {
            return response()->json(['message' => 'El resultado del log no permite reenvío.'], 422);
        }

        if ($log->notification_type === 'created') {
            event(new RefundRequestCreated((int) $log->refund_request_id));
        } elseif ($log->notification_type === 'settled') {
            event(new RefundRequestSettled((int) $log->refund_request_id));
        } else {
            return response()->json(['message' => 'Tipo de notificación no válido.'], 422);
        }

        return response()->json(['message' => 'La notificación fue reenviada correctamente.']);
    }

    private function refundListFilters(Request $request): array
    {
        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 10;
        }

        $sortDirection = strtolower($request->input('sort_direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $status = $request->input('status');
        if (is_array($status)) {
            $status = array_values(array_filter(array_map('trim', $status)));
        } elseif ($request->filled('status')) {
            $status = trim((string) $status);
        } else {
            $status = null;
        }

        $insurerId = $request->input('insurer_id');
        if (is_array($insurerId)) {
            $insurerId = array_values(array_filter(array_map('intval', $insurerId)));
        } elseif ($request->filled('insurer_id')) {
            $insurerId = (int) $insurerId;
        } else {
            $insurerId = null;
        }

        $fechaFrom = $request->input('fecha_from') ?: ($request->input('fecha.from') ?: null);
        $fechaTo = $request->input('fecha_to') ?: ($request->input('fecha.to') ?: null);
        $solicitadoFrom = $request->input('solicitado_from') ?: ($request->input('solicitado.from') ?: null);
        $solicitadoTo = $request->input('solicitado_to') ?: ($request->input('solicitado.to') ?: null);
        $fecha = $request->input('fecha');
        $solicitado = $request->input('solicitado');

        return [
            'from' => $request->filled('from') ? (string) $request->input('from') : null,
            'to' => $request->filled('to') ? (string) $request->input('to') : null,
            'regional' => trim((string) $request->input('regional', '')) ?: null,
            'ticket' => trim((string) $request->input('ticket', '')) ?: null,
            'credit_note_number' => trim((string) $request->input('credit_note_number', '')) ?: null,
            'fecha' => is_string($fecha) ? trim($fecha) ?: null : null,
            'fecha_from' => $fechaFrom,
            'fecha_to' => $fechaTo,
            'cliente' => trim((string) $request->input('cliente', '')) ?: null,
            'cedula' => trim((string) $request->input('cedula', '')) ?: null,
            'cuenta' => trim((string) $request->input('cuenta', '')) ?: null,
            'valor' => trim((string) $request->input('valor', '')) ?: null,
            'status' => $status,
            'solicitado' => is_string($solicitado) ? trim($solicitado) ?: null : null,
            'solicitado_from' => $solicitadoFrom,
            'solicitado_to' => $solicitadoTo,
            'insurer_id' => $insurerId,
            'identification' => trim((string) $request->input('identification', '')) ?: null,
            'search' => $request->filled('search') ? (string) $request->input('search') : null,
            'ready_to_notify' => $request->boolean('ready_to_notify'),
            'notificated' => $request->boolean('notificated'),
            'sort_by' => (string) $request->input('sort_by', 'id'),
            'sort_direction' => $sortDirection,
            'per_page' => $perPage,
        ];
    }

    public function commissions(Request $request, RefundCommissionService $service)
    {
        $this->authorizeCommissionAccess();

        $canViewInsurerFull = $this->canViewInsurerFull();
        $requestedFilters = $request->all();

        if ($canViewInsurerFull) {
            $requestedFilters['insurer_id'] = $request->input('insurer_id');
        }else{
            $requestedFilters['insurer_id'] = [auth()->user()?->proveedor_id];
        }

        $filters = $service->filters($requestedFilters);
        $items = $service->items($filters);
        $viewFilters = $filters;
        if (!$canViewInsurerFull) {
            $viewFilters['insurer_id'] = [];
        }

        return Inertia::render('Refund/Commissions', [
            'items' => $items,
            'stats' => $service->stats($filters),
            'filters' => $viewFilters,
            'insurers' => $canViewInsurerFull ? $service->insurers() : [],
            'canViewInsurerFull' => $canViewInsurerFull,
        ]);
    }

    public function exportCommissions(Request $request, RefundCommissionService $service)
    {
        $this->authorizeCommissionAccess();

        $requestedFilters = $request->all();

        $canViewInsurerFull = $this->canViewInsurerFull();

        if ($canViewInsurerFull) {
            $requestedFilters['insurer_id'] = $request->input('insurer_id');
        } else {
            $requestedFilters['insurer_id'] = [auth()->user()?->proveedor_id];
        }

        $filters = $service->filters($requestedFilters);
        $filename = 'COMISIONES_REEMBOLSOS_'.now()->format('Ymd_Hi').'.xlsx';

        return Excel::download(
            new RefundCommissionsExport($service, $filters, $canViewInsurerFull),
            $filename
        );
    }

    private function authorizeCommissionAccess(): void
    {
        abort_unless(
            auth()->user()?->can('desgravamen.commission') ||
            auth()->user()?->hasRole('Admin') ||
            auth()->user()?->hasRole('SuperAdmin'),
            403
        );
    }

    private function canViewInsurerFull(): bool
    {
        return auth()->user()?->can('desgravamen.insurerfull') ||
            auth()->user()?->hasRole('SuperAdmin');
    }

    public function update(Request $request, $id)
    {
        $refund = DB::table('refund_requests')->find($id);
        $hasCredit = filled($refund?->credit_id);

        $data = $request->validate([
            'insurer_id' => [$hasCredit ? 'nullable' : 'required', 'exists:proveedores,id'],
            'credit_note_number' => ['nullable', 'string'],
            'account_type' =>  ['required', 'in:AHORROS,CORRIENTE'],
            'account_number' => ['nullable', 'string'],
            'request_date' => ['required', 'date'],
            'application_date' => ['nullable', 'date'],
            'requesting_executive_id' => ['nullable', 'integer', 'exists:executives,id'],
            'requesting_executive' => ['nullable', 'string', 'max:255'],
            'observation' => ['nullable', 'string'],
            'refund_status' => ['required', 'in:1,2,3'],
            'ticket' => ['nullable', 'string', 'max:255'],
            'observation_detail' => ['nullable', 'string'],
            'transfer_request_date' => ['nullable', 'date'],
            'transfer_sent_date' => ['nullable', 'date'],
            'use_credit_capital' => [$hasCredit ? 'nullable' : 'exclude', 'boolean'],
            'settled_amount' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $executive = ! empty($data['requesting_executive_id'])
            ? Executive::query()->find($data['requesting_executive_id'])
            : null;

        $wasSettled = (string) $refund->refund_status === '2';
        $amount = round((float) $refund->outstanding_balance, 2);
        $settledAmount = round($amount * 1.04, 2);

        if ($request->filled('settled_amount')) {
            $settledAmount = round((float) $data['settled_amount'], 2);
            $amount = round($settledAmount / 1.04, 2);
        } elseif ($hasCredit) {
            $credit = DB::table('desgravamen_feed_headers')->find($refund->credit_id);

            if (! $credit) {
                return back()->withErrors(['credit' => 'Crédito no encontrado']);
            }

            try {
                $settledAmount = $this->calculateRefundAmountFromDetails(
                    $credit,
                    Carbon::parse($data['request_date']),
                    $request->boolean('use_credit_capital')
                );
                $amount = round($settledAmount / 1.04, 2);
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors([
                    'request_date' => $e->getMessage(),
                ]);
            }
        }

        DB::table('refund_requests')
            ->where('id', $id)
            ->update([
                'updated_by' => auth()->id(),
                'insurer_id' => $hasCredit ? $refund->insurer_id : ($data['insurer_id'] ?? null),
                'credit_note_number' => $data['credit_note_number'],
                'application_date' => $data['application_date'] ?? null,
                'requesting_executive_id' => $executive?->id,
                'requesting_executive' => $executive?->name ?? ($data['requesting_executive'] ?? null),
                'request_date_ba_gs' => $data['request_date'],
                'account_type' => $data['account_type'],
                'account_number' => $data['account_number'],    
                'outstanding_balance' => $amount,
                'settled_amount' => $settledAmount,
                'observations' => $data['observation'] ?? null,
                'refund_status' => $data['refund_status'],
                'ticket_id' => $data['ticket'] ?? null,
                'observation_detail' => $data['observation_detail'] ?? null,
                'transfer_request_date' => $data['transfer_request_date'] ?? null,
                'transfer_sent_date' => $data['transfer_sent_date'] ?? null,
            ]);

        if (! $wasSettled && (string) $data['refund_status'] === '2') {
            event(new RefundRequestSettled((int) $id));
        }

        $returnQuery = ltrim(trim((string) $request->input('_return_query', '')), '?');

        return redirect()->to(route('refunds.list').($returnQuery !== '' ? '?'.$returnQuery : ''));
    }

    public function export(Request $request)
    {
        $filters = $this->refundListFilters($request);
                
        $mesActual = Carbon::now()->format('Ymd_Hi');
        $nombreArchivo = 'NCREDITO_' . strtoupper($mesActual) . '.xlsx';

        return Excel::download(new RefundsExport($filters), $nombreArchivo);
    }

    public function notify(Request $request)
    {
        abort_unless($this->canNotifyRefunds(), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:refund_requests,id'],
        ]);

        $ids = array_map('intval', $data['ids']);
        $rows = RefundRequestService::obtenerRefundsNotificacion($ids);
        $operationDate = now()->toDateString();
        $filename = now()->format('j-n-Y') . '-TRANSFERENCIAS BANCO DEL AUSTRO' . '.csv';

        DB::table('refund_requests')
            ->whereIn('id', $ids)
            ->update([
                'transfer_request_date' => $operationDate,
                'updated_at' => now(),
            ]);

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");


            $columns = [
                'SUCURSAL'           => 'default',
                'CEDULA'             => 'zero_str_pad',
                'NOMBRE DEL CLIENTE' => 'default',
                'N° OPERACIÓN'       => 'default',
                '# CUENTA'           => 'zero_str_pad',
                'TIPO DE CUENTA'     => 'default',
                'BANCO'              => 'default',
                'PRIMA NETA'         => 'currency',
                'PRIMA TOTAL'        => 'currency',
                'ID. TICKET'         => 'default',
                '# NOTA CREDITO'     => 'default',
                'OBSERVACION'        => 'default',
            ];

            fputcsv(
                $handle,
                array_pad(['TRANSFERENCIAS BANCO DEL AUSTRO '. now()->format('j/n/Y')], count($columns), ''),
                ';'
            );
            fputcsv($handle, array_keys($columns), ';');

           foreach ($rows as $row) {
                $values = [];

                foreach ($columns as $heading => $format) {
                    $value = $row[$heading] ?? '';

                    $values[] = match ($format) {
                        'text' => $value !== ''
                            ? "'" . (string) $value
                            : '',

                        'currency' => is_numeric($value)
                            ? '$ ' . number_format((float) $value, 2, ',', '.')
                            : '',
                        
                        'zero_str_pad' =>  filled($value)
                            ? '="' . str_pad((string) $value, 10, '0', STR_PAD_LEFT) . '"'
                            : '',                       

                        default => $value,
                    };

                }

                fputcsv($handle, $values, ';');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importNotificationResponse(Request $request)
    {
        abort_unless($this->canNotifyRefunds(), 403);

        $filters = $this->refundListFilters($request);
        $data = $request->validate([
            'response_file' => ['required', 'file'],
        ]);

        $handle = fopen($data['response_file']->getRealPath(), 'r');

        if (! $handle) {
            return redirect()
                ->route('refunds.list', $filters)
                ->with('error', 'No se pudo leer el archivo de respuesta.');
        }

        $headers = fgetcsv($handle, 0, ';');
        $headers = array_map(fn ($header) => $this->normalizeCsvHeader($header), $headers ?: []);
        $statusIndex = array_search('RECORD STATUS', $headers, true);
        $recordIndex = array_search('RECORD', $headers, true);

        if ($statusIndex === false || $recordIndex === false) {
            fclose($handle);

            return redirect()
                ->route('refunds.list', $filters)
                ->with('error', 'El CSV debe contener las columnas RECORD STATUS y RECORD.');
        }

        $summary = [
            'processed' => 0,
            'settled' => 0,
            'bank_errors' => 0,
            'not_found' => 0,
            'ambiguous' => 0,
            'invalid' => 0,
            'error_lines' => [
                'invalid' => [],
                'not_found' => [],
                'ambiguous' => [],
                'bank_errors' => [],
            ],
        ];

        $lineNumber = 1;

        while (($row = fgetcsv($handle, 0, ';')) !== false) {
            $lineNumber++;
            $summary['processed']++;
            $row = array_map(fn ($value) => $this->normalizeCsvValue($value), $row);
            $lineContent = implode(';', array_map(
                fn ($value) => str_replace(["\r", "\n"], ' ', trim((string) $value)),
                $row
            ));

            $recordStatus = strtolower(trim((string) ($row[$statusIndex] ?? '')));

            if ($recordStatus === 'error') {
                $summary['bank_errors']++;
                $summary['error_lines']['bank_errors'][] = $lineNumber . ' ' . explode(';', $lineContent, 2)[0];  
                continue;
            }

            $record = trim((string) ($row[$recordIndex] ?? ''));
            $key = $this->parseBankResponseRecord($record);

            

            if (! $key) {
                $summary['invalid']++;
                $summary['error_lines']['invalid'][] = $lineNumber . ' ' . explode(';', $lineContent, 2)[0];
                continue;
            }
            //dd($key);
            $matches = DB::table('refund_requests')
                ->where('identification', $key['identification'])
                ->where('account_type', $key['account_type'])
                ->whereRaw("LPAD(TRIM(account_number), 10, '0') = ?",  [str_pad(trim((string) $key['account_number']),10,'0',STR_PAD_LEFT),])
                ->where('refund_status', '1')
                ->whereNotNull('transfer_request_date')
                ->whereNull('transfer_sent_date')
                ->pluck('id');

            if ($matches->count() === 0) {
                $summary['not_found']++;
                $summary['error_lines']['not_found'][] = $lineNumber . ' ' . explode(';', $lineContent, 2)[0];
                continue;
            }

            if ($matches->count() > 1) {
                $summary['ambiguous']++;
                $summary['error_lines']['ambiguous'][] = $lineNumber . ' ' . explode(';', $lineContent, 2)[0];
                continue;
            }

            DB::table('refund_requests')
                ->where('id', $matches->first())
                ->update([
                    'refund_status' => '2',
                    'transfer_sent_date' =>  DB::raw('transfer_request_date'),
                    'updated_at' => now(),
                ]);

            event(new RefundRequestSettled((int) $matches->first()));

            $summary['settled']++;
        }

        fclose($handle);

        $errorSections = [];
        $errorLabels = [
            'invalid' => 'No válido(s)',
            'not_found' => 'No encontrado(s)',
            'ambiguous' => 'Ambiguo(s)',
            'bank_errors' => 'Error en banco',
        ];

        foreach ($errorLabels as $type => $label) {
            if (! empty($summary['error_lines'][$type])) {
                $errorSections[] =  $label . "\n"
                    . implode("\n", $summary['error_lines'][$type]);
            }
        }

        $errorLinesMessage = empty($errorSections)
            ? ''
            : "\n\n" . implode("\n\n", $errorSections);

        return redirect()
            ->route('refunds.list', $filters)
            ->with('success', sprintf(
                'Respuesta procesada: %d liquidados, %d errores del banco, %d no encontrados, %d ambiguos, %d inválidos.',
                $summary['settled'],
                $summary['bank_errors'],
                $summary['not_found'],
                $summary['ambiguous'],
                $summary['invalid'],
            ) . $errorLinesMessage);
    }

    private function normalizeCsvHeader(?string $header): string
    {
        return strtoupper(trim(preg_replace('/^\xEF\xBB\xBF/', '', $this->normalizeCsvValue($header))));
    }

    private function normalizeCsvValue(?string $value): string
    {
        $value = (string) $value;

        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        return mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    private function parseBankResponseRecord(string $record): ?array
    {
        $parts = array_map('trim', explode(':', trim($record, " \t\n\r\0\x0B;")));

        if (count($parts) < 9) {
            return null;
        }

        $accountType = match (strtoupper($parts[5])) {
            'AHO' => 'AHORROS',
            'CTE' => 'CORRIENTE',
            default => null,
        };

        if (! $accountType) {
            return null;
        }

        $identification = $parts[2] ?? '';
        $accountNumber = ltrim($parts[6] ?? '', '0');
        $amountRaw = preg_replace('/\D/', '', $parts[8] ?? '');

        if ($identification === '' || $accountNumber === '' || $amountRaw === '') {
            return null;
        }

        return [
            'identification' => $identification,
            'account_type' => $accountType,
            'account_number' => $accountNumber,
            'amount' => round(((int) $amountRaw) / 100, 2),
        ];
    }

    private function canNotifyRefunds(): bool
    {
        return auth()->user()?->can('desgravamen.notificar') ||
            auth()->user()?->hasRole('Admin') ||
            auth()->user()?->hasRole('SuperAdmin');
    }
}
