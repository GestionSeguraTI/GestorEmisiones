<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentOrderRequest;
use App\Http\Requests\TransitionRequest;
use App\Jobs\ParseXmlJob;
use App\Models\InvoiceXmlDocument;
use App\Models\PaymentOrder;
use App\Services\PaymentOrders\PaymentOrderFileService;
use App\Services\PaymentOrderWorkflowService;
use Illuminate\Http\Request;
use App\Exports\PaymentOrdersExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PaymentOrderController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $isGerenciaAf = $user->hasRole('GerenciaAF');

        $tab = $request->string('tab')->toString() ?: 'inbox';     // inbox|approvals|transfer
        $statusProvided = $request->exists('status');
        $status = trim($request->string('status')->toString() ?: ''); // opcional: estado exacto
        $q = trim($request->string('q')->toString() ?: '');

        // GerenciaAF: por defecto ver cerradas, salvo que el usuario haya enviado el filtro de estado.
        if ($tab === 'inbox' && $isGerenciaAf && !$statusProvided && $status === '') {
            $status = 'CLOSED';
        }

        // Permisos “macro” para tabs (ajusta si tu naming difiere)
        $canApproveFactsStage2 = $user->can('payment_orders.approve_facts_stage2');
        $canTransferStage5 = $user->can('payment_orders.transfer_stage5') || $user->can('payment_orders.upload_stage4'); // fallback si aún no renombraste

        $base = PaymentOrder::query()
            ->select([
                'id','code','status','currency',
                'supplier_ruc','supplier_name',
                'subtotal','tax_total','withholding_total','total',
                'description',
                'created_at',
            ])
            ->with([
                'files:id,payment_order_id,stage,type,original_name,created_at',
                'xmlDocuments:id,payment_order_id,doc_type,parse_status',
            ])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($qq) use ($q) {
                    $qq->where('code', 'like', "%{$q}%")
                        ->orWhere('supplier_name', 'like', "%{$q}%")
                        ->orWhere('supplier_ruc', 'like', "%{$q}%");
                });
            })
            ->latest('id');

        /**
         * 1) Filtro por TAB (bandejas)
         * Homologado a estados reales:
         * - approvals = Stage2 (aprobación de facturas por gerencia)
         * - transfer  = Stage5 (asistente sube comprobante y cierra)
         */
        if ($tab === 'approvals') {
            $base->where('status', 'STAGE_2_APROB_FACTS');
        } elseif ($tab === 'transfer') {
            $base->where('status', 'STAGE_5_ASIST_TRANSFER');
        } else {
            // Inbox visible para todos los roles autenticados.
            $base->whereIn('status', [
                'STAGE_1_CONTAB_DOCS',
                'STAGE_2_APROB_FACTS',
                'STAGE_3_ASIST_ORDEN',
                'STAGE_4_GERENCIA_APROB',
                'STAGE_5_ASIST_TRANSFER',
                'CLOSED',
            ]);
        }

        /**
         * 2) Filtro secundario por STATUS (si viene)
         */
        if ($status !== '') {
            $base->where('status', $status);
        }

        $items = $base->paginate(15)->withQueryString();

        /**
         * Transform para inyectar meta: xml + files
         * (sin tocar DB extra: usamos relaciones cargadas)
         */
        $items->getCollection()->transform(function (PaymentOrder $po) {
            // XML counts por parse_status (solo FACTURAS si quieres)
            $xml = $po->xmlDocuments ?? collect();

            $xmlFacturas = $xml->where('doc_type', 'FACTURA');

            $xmlCounts = [
                'ok' => (int) $xmlFacturas->whereIn('parse_status', ['ok'])->count(),
                'warning' => (int) $xmlFacturas->whereIn('parse_status', ['warning'])->count(),
                'error' => (int) $xmlFacturas->whereIn('parse_status', ['error'])->count(),
                // pending = facturas sin parse_status o aún no existe doc (si quieres)
                'pending' => (int) $xmlFacturas->whereNull('parse_status')->count(),
            ];

            // Files counts por stage/type (ajusta type/stage reales)
            $files = $po->files ?? collect();
            $fileCounts = [
                'stage1_pdf' => (int) $files->where('stage', 'STAGE_1_CONTAB_DOCS')->where('type', 'pdf')->count(),
                'stage1_xml' => (int) $files->where('stage', 'STAGE_1_CONTAB_DOCS')->where('type', 'xml')->count(),
                'stage5_transfer_pdf' => (int) $files->where('stage', 'stage5')->where('type', 'TRANSFER_PDF')->count(),
            ];

            // Lista de documentos clickeables
            $filesList = $files
                ->sortByDesc('id')
                ->map(function ($f) {
                    $label =
                        $f->stage === 'STAGE_1_CONTAB_DOCS' && $f->type === 'pdf' ? 'PDF (Etapa 1)' :
                        ($f->stage === 'STAGE_1_CONTAB_DOCS' && $f->type === 'xml' ? 'XML (Etapa 1)' :
                        ($f->stage === 'stage5' && $f->type === 'TRANSFER_PDF' ? 'Comprobante (Etapa 5)' :
                        'Archivo'));

                    return [
                        'id' => $f->id,
                        'label' => $label,
                        'stage' => $f->stage,
                        'type' => $f->type,
                        'original_name' => $f->original_name,
                        'created_at' => optional($f->created_at)->format('Y-m-d H:i:s'),
                        'url' => route('payment-orders.files.show', $f->id),
                    ];
                })
                ->values()
                ->all();

            // Transferencia: fecha del último comprobante (stage5/TRANSFER_PDF)
            $latestTransfer = $files
                ->where('stage', 'stage5')
                ->where('type', 'TRANSFER_PDF')
                ->sortByDesc('id')
                ->first();

            $transferAt = $latestTransfer?->created_at
                ? $latestTransfer->created_at->format('Y-m-d H:i:s')
                : null;

            $transferUrl = $latestTransfer ? route('payment-orders.files.show', $latestTransfer->id) : null;
            

            return array_merge($po->toArray(), [
                'meta' => [
                    'xml' => [
                        'counts' => $xmlCounts,
                    ],
                    'files' => [
                        'counts' => $fileCounts,
                        'list' => $filesList,
                        'latest' => [
                        'stage5_transfer_pdf_url' => $transferUrl,
                        'transfer_at' => $transferAt,
                        ],
                    ],
                ],
            ]);
        });

        /**
         * Counts globales por estado (chips)
         */
        $counts = PaymentOrder::query()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $tabCounts = [
            'approvals' => PaymentOrder::query()->where('status', 'STAGE_2_APROB_FACTS')->count(),
            'transfer'  => PaymentOrder::query()->where('status', 'STAGE_5_ASIST_TRANSFER')->count(),
        ];

        return Inertia::render('PaymentOrders/Index', [
            'items' => $items,
            'counts' => $counts,
            'tabCounts' => $tabCounts,
            'filters' => [
                'tab' => $tab,
                'status' => $status,
                'q' => $q,
            ],
            'can' => [
                'create' => $user->can('payment_orders.create'),
                // para tabs
                'approve' => $canApproveFactsStage2,
                'transfer' => $canTransferStage5,
                'admin' => $user->can('payment_orders.admin'),
                'manage_stage2' => $user->can('payment_orders.create') || $user->can('payment_orders.admin'),
                'gerencia_af' => $isGerenciaAf,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('payment_orders.view'), 403);

        $tab = $request->string('tab')->toString() ?: 'inbox';
        $status = $request->string('status')->toString() ?: '';
        $q = trim($request->string('q')->toString() ?: '');

        /**
         * Subquery: última fecha de transferencia por OP (stage5/TRANSFER_PDF)
         */
        $transferSub = DB::table('payment_order_stage_files')
            ->selectRaw('payment_order_id, MAX(created_at) as transfer_at')
            ->where('stage', 'stage5')
            ->where('type', 'TRANSFER_PDF')
            ->groupBy('payment_order_id');

        $base = \App\Models\PaymentOrder::query()
            ->select([
                'payment_orders.id',
                'payment_orders.code',
                'payment_orders.status',
                'payment_orders.currency',
                'payment_orders.supplier_ruc',
                'payment_orders.supplier_name',
                'payment_orders.subtotal',
                'payment_orders.tax_total',
                'payment_orders.withholding_total',
                'payment_orders.total',
                'payment_orders.description',
                'payment_orders.created_at',
                DB::raw('t.transfer_at as transfer_at'),
            ])
            ->leftJoinSub($transferSub, 't', function ($join) {
                $join->on('t.payment_order_id', '=', 'payment_orders.id');
            })
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($qq) use ($q) {
                    $qq->where('payment_orders.code', 'like', "%{$q}%")
                        ->orWhere('payment_orders.supplier_name', 'like', "%{$q}%")
                        ->orWhere('payment_orders.supplier_ruc', 'like', "%{$q}%");
                });
            })
            ->orderByDesc('payment_orders.id');

        /**
         * Misma lógica de bandejas del index()
         */
        if ($tab === 'approvals') {
            $base->where('payment_orders.status', 'STAGE_2_APROB_FACTS');
        } elseif ($tab === 'transfer') {
            $base->where('payment_orders.status', 'STAGE_5_ASIST_TRANSFER');
        } else {
            if ($user->hasRole('Contabilidad')) {
                $base->whereIn('payment_orders.status', ['STAGE_1_CONTAB_DOCS']);
            } elseif ($user->hasRole('GerenciaAF')) {
                $base->whereIn('payment_orders.status', ['STAGE_2_APROB_FACTS', 'STAGE_4_GERENCIA_APROB']);
            } elseif ($user->hasRole('Asistente')) {
                $base->whereIn('payment_orders.status', ['STAGE_3_ASIST_ORDEN', 'STAGE_5_ASIST_TRANSFER']);
            } else {
                $base->whereIn('payment_orders.status', [
                    'STAGE_1_CONTAB_DOCS',
                    'STAGE_2_APROB_FACTS',
                    'STAGE_3_ASIST_ORDEN',
                    'STAGE_4_GERENCIA_APROB',
                    'STAGE_5_ASIST_TRANSFER',
                    'CLOSED',
                ]);
            }
        }

        if ($status !== '') {
            $base->where('payment_orders.status', $status);
        }

        $filename = 'payment_orders_' . now()->format('Y-m-d_His') . '.xlsx';

        return Excel::download(new PaymentOrdersExport($base->toBase()), $filename);
    }

    public function create(Request $request)
    {
        $this->authorize('create', PaymentOrder::class);

        return Inertia::render('PaymentOrders/Create', [
            'requirements' => [
                'min_pdf' => 1,
                'min_xml_ok' => 1,
            ],
        ]);
    }

    public function updateStage2Comment(Request $request, PaymentOrder $paymentOrder)
    {
        $this->authorize('update', $paymentOrder);

        if ((string)$paymentOrder->status !== 'STAGE_2_APROB_FACTS') {
            abort(422, 'Solo se puede editar comentario en STAGE_2_APROB_FACTS.');
        }

        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $newDescription = trim((string)($data['description'] ?? ''));
        $oldDescription = (string)($paymentOrder->description ?? '');

        if ($oldDescription !== $newDescription) {
            $paymentOrder->update([
                'description' => $newDescription !== '' ? $newDescription : null,
            ]);

            $paymentOrder->logs()->create([
                'user_id' => $request->user()->id,
                'event' => 'stage2_comment_updated',
                'comment' => 'Comentario de OP actualizado desde listado.',
                'meta' => [
                    'before' => $oldDescription,
                    'after' => $newDescription,
                ],
            ]);
        }

        return back()->with('success', 'Comentario actualizado.');
    }

    public function destroyStage2(Request $request, PaymentOrder $paymentOrder)
    {
        $this->authorize('update', $paymentOrder);

        if ((string)$paymentOrder->status !== 'STAGE_2_APROB_FACTS') {
            abort(422, 'Solo se puede eliminar en STAGE_2_APROB_FACTS.');
        }

        DB::transaction(function () use ($request, $paymentOrder) {
            $paymentOrder->logs()->create([
                'user_id' => $request->user()->id,
                'event' => 'stage2_soft_deleted',
                'comment' => 'Orden eliminada lógicamente desde listado.',
                'meta' => [
                    'status' => $paymentOrder->status,
                    'code' => $paymentOrder->code,
                ],
            ]);

            $paymentOrder->delete();
        });

        return back()->with('success', 'Orden eliminada correctamente.');
    }


    public function store(StorePaymentOrderRequest $request)
    {
        $user = $request->user();

        PaymentOrder::create([
            'code' => $this->nextCode(),
            'status' => 'DRAFT',
            'supplier_ruc' => $request->supplier_ruc,
            'supplier_name' => $request->supplier_name,
            'description' => $request->description,
            'created_by' => $user->id,
        ]);

        return redirect()->route('payment-orders.index');
    }

   public function show(Request $request, PaymentOrder $paymentOrder)
    {
        $this->authorize('view', $paymentOrder);

        $paymentOrder->load([
            'creator:id,name,email',
            'assignee:id,name,email',
            'files' => fn ($q) => $q
                ->select([
                    'id',
                    'payment_order_id',
                    'stage',
                    'type',
                    'original_name',
                    'disk',
                    'path',
                    'mime',
                    'size',
                    'uploaded_by',
                    'created_at',
                ])
                ->with('uploader:id,name,email')
                ->latest('id'),
            'logs' => fn ($q) => $q
                ->select([
                    'id',
                    'payment_order_id',
                    'user_id',
                    'event',
                    'from_status',
                    'to_status',
                    'comment',
                    'meta',
                    'created_at',
                ])
                ->with('user:id,name,email')
                ->latest('id')
                ->limit(200),
            'xmlDocuments' => fn ($q) => $q
                ->select([
                    'id',
                    'payment_order_id',
                    'stage_file_id',
                    'doc_type',
                    'access_key',
                    'estab',
                    'pto_emi',
                    'sequential',
                    'emission_date',
                    'issuer_ruc',
                    'issuer_name',
                    'receiver_ruc',
                    'receiver_name',
                    'subtotal',
                    'tax_total',
                    'withholding_total',
                    'ret_withholding_total',
                    'total',
                    'ret_access_key',
                    'ret_emission_date',
                    'parse_status',
                    'parse_error',
                    'approved_at',
                    'created_at',
                ])
                ->latest('id'),
        ]);

        $user = $request->user();
        $status = $paymentOrder->status;

        // stageUi: lo que se debe mostrar (independiente del rol)
        $stageUi = match ($status) {
            'STAGE_1_CONTAB_DOCS' => 'stage1',
            'STAGE_2_APROB_FACTS', 'STAGE_2_ASIST_ORDEN' => 'stage2',
            'STAGE_3_ASIST_ORDEN', 'STAGE_3_GERENCIA_APROB' => 'stage3',
            'STAGE_4_GERENCIA_APROB', 'STAGE_4_ASIST_TRANSFER' => 'stage4',
            'STAGE_5_ASIST_TRANSFER' => 'stage5',
            'CLOSED' => 'closed',
            default => 'readonly',
        };

        $loadMode = data_get(
            collect($paymentOrder->logs)->firstWhere('event', 'stage1_saved'),
            'meta.load_mode'
        );

        return Inertia::render('PaymentOrders/Show', [
            'item' => $paymentOrder,
            'stageUi' => $stageUi,
            'summary' => [
                'load_mode' => $loadMode,
                'totals_formula' => 'subtotal + tax_total - withholding_total',
            ],
            'can' => [
                // ✅ acciones permitidas SOLO si coincide el estado
                'upload_stage2' => in_array($status, ['STAGE_2_ASIST_ORDEN', 'STAGE_3_ASIST_ORDEN'], true) && $user->can('payment_orders.upload_stage2'),
                'approve_facts_stage2' => $status === 'STAGE_3_GERENCIA_APROB' && $user->can('payment_orders.approve_facts_stage2'),
                'upload_stage4' => $status === 'STAGE_4_ASIST_TRANSFER' && $user->can('payment_orders.upload_stage4'),
                'view_logs' => true,

                // solo lectura / descarga
                'view_xml' => true,
            ],
        ]);
    }

    public function transition(TransitionRequest $request, PaymentOrder $paymentOrder, PaymentOrderWorkflowService $workflow)
    {
        $this->authorize('transition', $paymentOrder);

        // Validaciones por estado (hard)
        $to = $request->to_status;
        $this->validateTransitionRequirements($paymentOrder, $to);

        $workflow->transition(
            po: $paymentOrder,
            to: $to,
            comment: $request->comment,
            backToStatus: $request->back_to_status,
            userId: $request->user()->id
        );

        return back();
    }

        
    public function storeStage1(StorePaymentOrderRequest $request, PaymentOrderFileService $paymentOrderFileService)
    {
        $this->authorize('create', PaymentOrder::class);

        $user = $request->user();

        $loadMode = $request->string('load_mode')->toString();
        $nextStage = match ($loadMode) {
            'PDF_MANUAL' => 'STAGE_2_APROB_FACTS',
            'XML_INVOICES', 'XML_INVOICES_RET' => 'STAGE_2_APROB_FACTS',
            default => abort(422, 'load_mode inválido.'),
        };

        $files = $request->file('files', []);

        $pdfCount = 0;
        $xmlParsed = []; // parsed docs light

        // 1) Inspección ligera + validación según modo (sin depender del parseo async)
        foreach ($files as $file) {
            $ext = strtolower($file->getClientOriginalExtension());

            if ($ext === 'pdf') {
                $pdfCount++;
                continue;
            }

            if ($ext === 'xml') {
                $content = file_get_contents($file->getRealPath());
                $xmlParsed[] = $this->parseXmlLight($content);
                continue;
            }
        }

        // 2) Validaciones por modo
        if ($loadMode === 'PDF_MANUAL') {
            if ($pdfCount < 1) {
                abort(422, 'Debes adjuntar al menos 1 PDF.');
            }
            // en este modo no se aceptan XML
            if (count($xmlParsed) > 0) {
                abort(422, 'En modo PDF manual no se permiten XML.');
            }
            if (!$request->filled('description')) {
                abort(422, 'En modo PDF manual la descripción es obligatoria.');
            }
            if ((float)$request->total <= 0) {
                abort(422, 'En modo PDF manual el Total debe ser mayor a 0.');
            }
        }

        if (in_array($loadMode, ['XML_INVOICES', 'XML_INVOICES_RET'], true)) {
            if (count($xmlParsed) < 1) {
                abort(422, 'Debes adjuntar al menos 1 XML.');
            }

            $invoices = array_values(array_filter($xmlParsed, fn ($d) => $d['docType'] === 'FACTURA'));
            $rets = array_values(array_filter($xmlParsed, fn ($d) => $d['docType'] === 'RETENCION'));
            $errors = array_values(array_filter($xmlParsed, fn ($d) => $d['docType'] === 'ERROR'));

            if (count($errors) > 0) {
                abort(422, 'Hay XML inválidos. Corrígelos antes de guardar.');
            }

            if ($loadMode === 'XML_INVOICES') {
                if (count($invoices) < 1) abort(422, 'Debes adjuntar al menos 1 XML de factura.');
                if (count($rets) > 0) abort(422, 'En este modo no se permiten XML de retención.');
            }

            if ($loadMode === 'XML_INVOICES_RET') {
                if (count($invoices) < 1) abort(422, 'Debes adjuntar al menos 1 XML de factura.');
                if (count($rets) < 1) abort(422, 'Debes adjuntar al menos 1 XML de retención.');

                // Validar que retenciones correspondan a una factura subida "en ese momento"
                $invoiceSet = [];
                foreach ($invoices as $inv) {
                    $invoiceSet[$inv['invoiceDigits']] = true; // 001001000035089
                }

                $missing = [];
                foreach ($rets as $r) {
                    foreach ($r['supportDigits'] as $sd) {
                        if (!isset($invoiceSet[$sd])) {
                            $missing[] = $sd;
                        }
                    }
                }

                if (!empty($missing)) {
                    $missing = array_values(array_unique($missing));
                    abort(422, 'Hay retenciones cuyo numDocSustento no corresponde a facturas subidas ahora: ' . implode(', ', $missing));
                }
            }

            // PDF no es obligatorio en modo XML (según tu especificación)
            // Si quieres forzarlo, aquí se valida.
        }

        // 3) Calcular totales para DB
        $subtotal = 0.00;
        $taxTotal = 0.00;
        $withholdingTotal = 0.00;
        $invoiceTotal = 0.00;
        $total = 0.00;

        if ($loadMode === 'PDF_MANUAL') {
            $total = (float) $request->total;
        } else {
            foreach ($xmlParsed as $d) {
                if ($d['docType'] === 'FACTURA') {
                    $subtotal += (float)$d['subtotal'];
                    $taxTotal += (float)$d['taxTotal'];
                    $invoiceTotal += (float)$d['invoiceTotal'];
                }
                if ($d['docType'] === 'RETENCION') {
                    $withholdingTotal += (float)$d['withholdingTotal'];
                }
            }

            $total = ($loadMode === 'XML_INVOICES_RET')
                ? max(0, $invoiceTotal - $withholdingTotal)
                : $invoiceTotal;

            if ($total <= 0) {
                abort(422, 'El Total calculado a partir de XML debe ser mayor a 0.');
            }
        }

        $description = trim((string) $request->input('description', ''));

        // 4) Crear OP ya lista para la etapa seleccionada (stage2 o stage4)
        $po = PaymentOrder::create([
            'code' => $this->nextCode(),
            'status' => $nextStage, // ✅ aquí se cumple tu “stage2 o stage4”
            'currency' => 'USD',

            'supplier_ruc' => $request->supplier_ruc,
            'supplier_name' => $request->supplier_name,
            'description' => $description !== '' ? $description : null,

            'subtotal' => round($subtotal, 2),
            'tax_total' => round($taxTotal, 2),
            'withholding_total' => round($withholdingTotal, 2),
            'total' => round($total, 2),

            'created_by' => $user->id,
        ]);

        if ($loadMode === 'PDF_MANUAL') {
            // Crea un "documento factura" sintético para que Stage2 lo liste
            InvoiceXmlDocument::create([
                'payment_order_id' => $po->id,
                'doc_type' => 'FACTURA',
                'parse_status' => 'ok',      // ✅ Stage2 solo lista ok/warning
                'approved_at' => null,       // ✅ Stage2 solo lista no aprobadas
                'issuer_ruc' => $po->supplier_ruc,
                'issuer_name' => $po->supplier_name,
                'receiver_ruc' => null,
                'receiver_name' => null,

                // Totales
                'subtotal' => 0,
                'tax_total' => 0,
                'total' => (float) $po->total,

                // Retenciones (no aplica)
                'ret_withholding_total' => 0,
                'ret_access_key' => null,
                'ret_emission_date' => null,

                // Opcionales
                'access_key' => null,
                'emission_date' => now()->format('d/m/Y'),
            ]);
        }


        // 5) Guardar archivos en stage 1 (FileService → File central + StageFile)
        foreach ($files as $file) {
            $ext = strtolower($file->getClientOriginalExtension());
            $type = $ext === 'xml' ? 'xml' : ($ext === 'pdf' ? 'pdf' : 'other');

            $row = $paymentOrderFileService->store(
                $po,
                $file,
                'STAGE_1_CONTAB_DOCS',
                $type,
                $user->id
            );

            if ($type === 'xml') {
                ParseXmlJob::dispatch($po->id, $row->id, $user->id);
            }
        }

        // 6) Log
        $po->logs()->create([
            'user_id' => $user->id,
            'event' => 'stage1_saved',
            'comment' => 'Contabilidad guardó documentos y configuró salida de flujo.',
            'meta' => [
                'load_mode' => $loadMode,
                'next_stage' => $nextStage,
                'subtotal' => $po->subtotal,
                'tax_total' => $po->tax_total,
                'withholding_total' => $po->withholding_total,
                'total' => $po->total,
                'files_count' => count($files),
            ],
        ]);

        return redirect()->route('payment-orders.index');
    }

    /**
     * Helpers privados (pégalos debajo en el mismo controller)
     */
    private function parseXmlLight(string $xmlContent): array
    {
        $xmlContent = $this->unwrapSriAuthorizationServer($xmlContent);
        $xmlContent = $this->stripNamespacesServer($xmlContent);

        libxml_use_internal_errors(true);

        try {
            $xml = new \SimpleXMLElement($xmlContent);
        } catch (\Throwable $e) {
            return ['docType' => 'ERROR'];
        }

        $root = strtolower($xml->getName());

        if ($root === 'factura') {
            $infoTrib = $xml->infoTributaria ?? null;
            $infoFact = $xml->infoFactura ?? null;

            $estab = (string)($infoTrib->estab ?? '');
            $pto = (string)($infoTrib->ptoEmi ?? '');
            $sec = (string)($infoTrib->secuencial ?? '');

            $invoiceDigits = preg_replace('/\D+/', '', $estab . $pto . $sec) ?: null;

            $subtotal = (float)($infoFact->totalSinImpuestos ?? 0);
            $invoiceTotal = (float)($infoFact->importeTotal ?? 0);

            $taxTotal = 0.0;
            if (isset($infoFact->totalConImpuestos->totalImpuesto)) {
                foreach ($infoFact->totalConImpuestos->totalImpuesto as $ti) {
                    $taxTotal += (float)($ti->valor ?? 0);
                }
            }

            if (!$invoiceDigits || $invoiceTotal <= 0) {
                return ['docType' => 'ERROR'];
            }

            return [
                'docType' => 'FACTURA',
                'invoiceDigits' => $invoiceDigits, // 001001000035089
                'subtotal' => $subtotal,
                'taxTotal' => $taxTotal,
                'invoiceTotal' => $invoiceTotal,
            ];
        }

        if ($root === 'comprobanteretencion') {
            $withholdingTotal = 0.0;
            $supportDigits = [];

            if (isset($xml->impuestos->impuesto)) {
                foreach ($xml->impuestos->impuesto as $imp) {
                    $withholdingTotal += (float)($imp->valorRetenido ?? 0);

                    $n = (string)($imp->numDocSustento ?? '');
                    $d = preg_replace('/\D+/', '', $n);
                    if ($d) $supportDigits[] = $d; // 001001000035089
                }
            }

            $supportDigits = array_values(array_unique($supportDigits));

            if ($withholdingTotal <= 0 || empty($supportDigits)) {
                return ['docType' => 'ERROR'];
            }

            return [
                'docType' => 'RETENCION',
                'withholdingTotal' => $withholdingTotal,
                'supportDigits' => $supportDigits,
            ];
        }

        return ['docType' => 'ERROR'];
    }

    private function unwrapSriAuthorizationServer(string $text): string
    {
        // Si viene wrapper <autorizacion><comprobante><![CDATA[...]]></comprobante>
        if (stripos($text, '<autorizacion') === false) return $text;

        libxml_use_internal_errors(true);
        try {
            $xml = new \SimpleXMLElement($text);
            if (strtolower($xml->getName()) === 'autorizacion' && isset($xml->comprobante)) {
                $inner = trim((string)$xml->comprobante);
                if ($inner !== '') return $inner;
            }
        } catch (\Throwable $e) {}

        return $text;
    }

    private function stripNamespacesServer(string $xml): string
    {
        // elimina prefijos tipo <ds:Signature> para que SimpleXMLElement no moleste
        $xml = preg_replace('/xmlns(:\w+)?="[^"]+"/i', '', $xml);
        $xml = preg_replace('/(<\/?)(\w+):([^>]*>)/', '$1$2$3', $xml);
        return $xml;
    }


    private function validateTransitionRequirements(PaymentOrder $po, string $to): void
    {
        if ($to === 'STAGE_1_CONTAB_DOCS') {
            $pdfCount = $po->files()->where('stage','STAGE_1_CONTAB_DOCS')->where('type','pdf')->count();
            $xmlOk = $po->xmlDocuments()->whereIn('parse_status',['ok','warning'])->count();

            if ($pdfCount < 1) abort(422, 'Falta PDF en etapa 1.');
            if ($xmlOk < 1) abort(422, 'Falta XML parseado correctamente en etapa 1.');
        }

        if ($to === 'STAGE_2_ASIST_ORDEN') {
            $pdfCount = $po->files()->where('stage','STAGE_2_ASIST_ORDEN')->where('type','pdf')->count();
            if ($pdfCount < 1) abort(422, 'Falta PDF de Orden de Pago (etapa 2).');
        }

        if (in_array($to, ['STAGE_3_GERENCIA_APROB'], true)) {
            $xmlOk = $po->xmlDocuments()->whereIn('parse_status',['ok','warning'])->count();
            if ($xmlOk < 1) abort(422, 'No se puede decidir sin XML válido.');
        }

        if ($to === 'STAGE_4_ASIST_TRANSFER') {
            $pdfCount = $po->files()->where('stage','STAGE_4_ASIST_TRANSFER')->where('type','pdf')->count();
            if ($pdfCount < 1) abort(422, 'Falta soporte de transferencia (etapa 4).');
        }
    }

    private function nextCode(): string
    {
        $year = now()->format('Y');
        $last = PaymentOrder::withTrashed()->whereYear('created_at', $year)->max('id') ?? 0;
        return 'OP-'.$year.'-'.str_pad((string)($last + 1), 6, '0', STR_PAD_LEFT);
    }
}
