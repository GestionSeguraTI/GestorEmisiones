<?php

namespace App\Http\Controllers\Endosos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Endosos\SendEndosoContractsRequest;
use App\Http\Requests\Endosos\StoreEndosoContractRequest;
use App\Http\Requests\Endosos\UpdateEndosoContractRequest;
use App\Models\Client;
use App\Models\Crm\CrmOpportunity;
use App\Models\Endosos\EndosoContract;
use App\Models\Ramo;
use App\Services\Endosos\EndosoFromCrmOpportunityService;
use App\Services\Endosos\EndosoContractReviewService;
use App\Services\Endosos\EndosoManualCreateService;
use App\Services\Endosos\EndosoOdooErrorInterpreter;
use App\Services\Endosos\EndosoOdooSendService;
use App\Services\Endosos\EndosoReadinessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EndosoPreproductionController extends Controller
{
    public function __construct(
        private readonly EndosoContractReviewService $review,
        private readonly EndosoManualCreateService $manual,
        private readonly EndosoReadinessService $readiness,
        private readonly EndosoOdooSendService $sender,
        private readonly EndosoOdooErrorInterpreter $odooErrors,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->get('q', ''));

        $items = EndosoContract::query()
            ->with(['client:id,name,identification,first_name,first_surname', 'ramo:id,name'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $where) use ($search) {
                    $where->where('codigo_externo', 'like', "%{$search}%")
                        ->orWhere('nro_poliza', 'like', "%{$search}%")
                        ->orWhere('aseguradora', 'like', "%{$search}%")
                        ->orWhereHas('client', function (Builder $client) use ($search) {
                            $client->where('name', 'like', "%{$search}%")
                                ->orWhere('identification', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Operaciones/Endosos/Index', [
            'filters' => ['q' => $search],
            'sendResult' => session('endoso_send'),
            'canSend' => $request->user()?->can('endosos.send') ?? false,
            'canUpdate' => $request->user()?->can('endosos.update') ?? false,
            'items' => $items->through(fn (EndosoContract $contract) => $this->listRow($contract)),
        ]);
    }

    public function create(): Response
    {
        $draft = new EndosoContract([
            'codigo_externo' => EndosoManualCreateService::CODIGO_FINAL_PREFIX.'0',
            'campana_origen' => EndosoManualCreateService::CAMPANA_ORIGEN,
            'estado_contrato' => 'pendiente_revision',
            'send_status' => EndosoContract::SEND_PENDING,
        ]);
        $draft->setRelation('client', null);
        $draft->setRelation('ramo', null);

        return Inertia::render('Operaciones/Endosos/Form', [
            'mode' => 'create',
            'contract' => $this->blankContract(),
            'reviewGaps' => $this->readiness->reviewGaps($draft),
            'warnings' => $this->readiness->warnings($draft),
            'missing' => $this->readiness->missing($draft),
            'sendReady' => $this->readiness->ready($draft),
            'catalogs' => [
                'clients' => [],
                'ramos' => Ramo::query()->orderBy('name')->get(['id', 'name']),
                'sucursales' => array_values(config('tandicorp.sucursales', [])),
            ],
            'canUpdate' => request()->user()?->can('endosos.update') ?? false,
        ]);
    }

    public function store(StoreEndosoContractRequest $request): RedirectResponse
    {
        $contract = $this->manual->create($request->validated());

        return redirect()
            ->route('endosos.preproduccion.edit', $contract)
            ->with('success', 'Endoso creado correctamente.');
    }

    public function edit(EndosoContract $endoso): Response
    {
        $this->preloadMissingInsured($endoso);
        $endoso->load(['client', 'insured', 'payer', 'ramo', 'product', 'commissions', 'objects', 'installments']);

        $selectedClientIds = collect([
            $endoso->cliente_id,
            $endoso->asegurado_id,
            $endoso->pagador_id,
        ])->filter()->unique()->values()->all();

        return Inertia::render('Operaciones/Endosos/Form', [
            'contract' => $this->formPayload($endoso),
            'reviewGaps' => $this->readiness->reviewGaps($endoso),
            'warnings' => $this->readiness->warnings($endoso),
            'missing' => $this->readiness->missing($endoso),
            'sendReady' => $this->readiness->ready($endoso),
            'catalogs' => [
                'clients' => $this->clientOptions($selectedClientIds),
                'ramos' => Ramo::query()->orderBy('name')->get(['id', 'name']),
                'sucursales' => array_values(config('tandicorp.sucursales', [])),
            ],
            'mode' => 'edit',
            'canUpdate' => request()->user()?->can('endosos.update') ?? false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function blankContract(): array
    {
        return [
            'id' => null,
            'codigo_externo' => null,
            'cliente_id' => null,
            'asegurado_id' => null,
            'pagador_id' => null,
            'ramo_id' => null,
            'campana_origen' => EndosoManualCreateService::CAMPANA_ORIGEN,
            'estado_contrato' => 'pendiente_revision',
            'sucursal' => null,
            'sponsor' => null,
            'canal' => null,
            'referido_identificacion' => null,
            'referido_nombre' => null,
            'ejecutivo' => null,
            'agencia' => null,
            'aseguradora' => null,
            'nro_poliza' => null,
            'nro_certificado' => null,
            'linea_negocio' => null,
            'tipo_periodo' => null,
            'inicio_vigencia' => null,
            'fin_vigencia' => null,
            'es_migrado' => false,
            'es_renovacion' => false,
            'nro_poliza_origen' => null,
            'endoso_tipo' => null,
            'endoso_nro' => null,
            'endoso_inicio_vigencia' => null,
            'endoso_fin_vigencia' => null,
            'endoso_prima' => null,
            'endoso_supercias' => null,
            'endoso_campesino' => null,
            'endoso_iva' => null,
            'endoso_derechos' => null,
            'endoso_otros' => null,
            'endoso_cartera_total' => null,
            'endoso_porcentaje_comision' => null,
            'endoso_comision_saldo' => null,
            'endoso_comision' => null,
            'endoso_nro_factura' => null,
            'endoso_cant_facturas' => null,
            'endoso_fecha_emision' => null,
            'endoso_fecha_factura' => null,
            'endoso_va' => null,
            'nro_cuotas' => null,
            'send_status' => EndosoContract::SEND_PENDING,
            'send_errors' => [],
            'objetos' => [],
            'cuotas' => [],
        ];
    }

    public function searchClients(Request $request): JsonResponse
    {
        $search = trim((string) $request->get('q', ''));
        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }

        $clients = Client::query()
            ->where(function (Builder $where) use ($search) {
                $where->where('identification', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('first_surname', 'like', "%{$search}%")
                    ->orWhere('second_surname', 'like', "%{$search}%");
            })
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'identification']);

        return response()->json($clients);
    }

    public function update(UpdateEndosoContractRequest $request, EndosoContract $endoso): RedirectResponse
    {
        $this->review->update($endoso, $request->validated());

        return redirect()
            ->route('endosos.preproduccion.edit', $endoso)
            ->with('success', 'Endoso actualizado. No se envió a Odoo.');
    }

    public function send(SendEndosoContractsRequest $request): RedirectResponse
    {
        $results = $this->sender->sendSelected($request->validated('ids'));

        $sent = collect($results)->where('status', 'enviado')->count();
        $blocked = collect($results)->where('status', 'bloqueado')->count();
        $errors = collect($results)->where('status', 'error')->count();

        $message = "Enviados: {$sent}. No enviados: {$blocked}. Errores de Odoo: {$errors}.";
        $flashKey = $errors > 0 || $blocked > 0 ? 'error' : 'success';

        return redirect()
            ->route('endosos.preproduccion.index')
            ->with($flashKey, $message)
            ->with('endoso_send', $results);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, array{id:int,name:?string,identification:?string}>
     */
    private function clientOptions(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Client::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name', 'identification'])
            ->map(fn (Client $client) => [
                'id' => $client->id,
                'name' => $client->name,
                'identification' => $client->identification,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function listRow(EndosoContract $contract): array
    {
        $missing = $this->readiness->missing($contract);
        $status = $contract->send_status ?? EndosoContract::SEND_PENDING;
        if ($this->internalSendBlock($contract->last_send_error) && $status === EndosoContract::SEND_INCOMPLETE) {
            $status = EndosoContract::SEND_PENDING;
        }

        return [
            'id' => $contract->id,
            'codigo_externo' => $contract->codigo_externo,
            'nro_poliza' => $contract->nro_poliza,
            'nro_certificado' => $contract->nro_certificado,
            'aseguradora' => $contract->aseguradora,
            'cliente' => $contract->client?->name,
            'identificacion' => $contract->client?->identification,
            'ramo' => $contract->ramo?->name,
            'estado_contrato' => $contract->estado_contrato,
            'send_status' => $status,
            'odoo_contract_id' => $contract->odoo_contract_id,
            'odoo_movement_id' => $contract->odoo_movement_id,
            'last_send_error' => $contract->last_send_error,
            'internal_block' => false,
            'send_errors' => $this->internalSendBlock($contract->last_send_error)
                ? []
                : $this->odooErrors->interpret($contract->last_send_error),
            'missing' => $missing,
            'send_hold' => null,
            'ready' => $missing === [],
            'campana_origen' => $contract->campana_origen,
            'crm_opportunity_id' => $this->crmOpportunityId($contract),
        ];
    }

    private function preloadMissingInsured(EndosoContract $endoso): void
    {
        if ($endoso->asegurado_id !== null || $endoso->campana_origen !== EndosoFromCrmOpportunityService::CAMPANA_ORIGEN) {
            return;
        }

        $service = app(EndosoFromCrmOpportunityService::class);
        $opportunityId = $service->opportunityIdFromCodigo($endoso->codigo_externo);
        if ($opportunityId === null) {
            return;
        }

        $opportunity = CrmOpportunity::query()->with('client')->find($opportunityId);
        if (! $opportunity instanceof CrmOpportunity) {
            return;
        }

        $service->assignMissingInsured($endoso, $opportunity);
    }

    private function crmOpportunityId(EndosoContract $contract): ?int
    {
        if ($contract->campana_origen !== EndosoFromCrmOpportunityService::CAMPANA_ORIGEN) {
            return null;
        }

        return app(EndosoFromCrmOpportunityService::class)
            ->opportunityIdFromCodigo($contract->codigo_externo);
    }

    /**
     * @return array{insurer_name: ?string, insured_name: ?string, campaign_name: ?string, aseguradora: ?string}|null
     */
    private function crmOrigin(EndosoContract $contract): ?array
    {
        $opportunityId = $this->crmOpportunityId($contract);
        if ($opportunityId === null) {
            return null;
        }

        $opportunity = CrmOpportunity::query()->with('insurer')->find($opportunityId);
        if (! $opportunity instanceof CrmOpportunity) {
            return null;
        }

        return app(EndosoFromCrmOpportunityService::class)->originContext($opportunity);
    }

    private function internalSendBlock(?string $message): bool
    {
        return str_starts_with(trim((string) $message), 'Faltan:');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function crmSync(EndosoContract $contract): ?array
    {
        $opportunityId = $this->crmOpportunityId($contract);
        if ($opportunityId === null) {
            return null;
        }

        $opportunity = CrmOpportunity::query()->with('executive')->find($opportunityId);
        if (! $opportunity instanceof CrmOpportunity) {
            return null;
        }

        $service = app(EndosoFromCrmOpportunityService::class);
        $financial = $service->financialAttributes($opportunity);
        $executive = trim((string) ($opportunity->executive?->name ?? ''));
        $crm = [
            ...$financial,
            'cliente_id' => $opportunity->client_id,
            'ramo_id' => $opportunity->ramo_id,
            'nro_poliza' => $opportunity->policy_number,
            'endoso_nro' => $opportunity->endorsement_number,
            'endoso_nro_factura' => $opportunity->accounting_document_type === 'factura'
                ? $opportunity->accounting_document_number
                : null,
            'ejecutivo' => $executive !== '' ? mb_substr($executive, 0, 50) : null,
            'inicio_vigencia' => optional($opportunity->valid_from)->format('Y-m-d'),
            'fin_vigencia' => optional($opportunity->valid_to)->format('Y-m-d'),
            'endoso_fecha_emision' => optional($opportunity->policy_issued_at)->format('Y-m-d'),
        ];
        $endoso = [
            'endoso_prima' => $contract->endoso_prima,
            'endoso_cartera_total' => $contract->endoso_cartera_total,
            'endoso_porcentaje_comision' => $contract->endoso_porcentaje_comision,
            'endoso_comision' => $contract->endoso_comision,
            'cliente_id' => $contract->cliente_id,
            'ramo_id' => $contract->ramo_id,
            'nro_poliza' => $contract->nro_poliza,
            'endoso_nro' => $contract->endoso_nro,
            'endoso_nro_factura' => $contract->endoso_nro_factura,
            'ejecutivo' => $contract->ejecutivo,
            'inicio_vigencia' => optional($contract->inicio_vigencia)->format('Y-m-d'),
            'fin_vigencia' => optional($contract->fin_vigencia)->format('Y-m-d'),
            'endoso_fecha_emision' => optional($contract->endoso_fecha_emision)->format('Y-m-d'),
        ];

        return $service->syncPreview(
            $crm,
            $endoso,
            $contract->send_status === EndosoContract::SEND_SENT,
            $contract->commissions->contains(
                fn ($row) => $row->tipo === EndosoFromCrmOpportunityService::COMMISSION_TIPO_BROKER
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formPayload(EndosoContract $contract): array
    {
        return $this->presentCrmCharges([
            'id' => $contract->id,
            'codigo_externo' => $contract->codigo_externo,
            'cliente_id' => $contract->cliente_id,
            'asegurado_id' => $contract->asegurado_id,
            'pagador_id' => $contract->pagador_id,
            'ramo_id' => $contract->ramo_id,
            'campana_origen' => $contract->campana_origen,
            'product_name' => $contract->product?->name,
            'product_policy_number' => $contract->product?->policy_number,
            'crm_opportunity_id' => $this->crmOpportunityId($contract),
            'origin' => $this->crmOrigin($contract),
            'estado_contrato' => $contract->estado_contrato,
            'sucursal' => $contract->sucursal,
            'sponsor' => $contract->sponsor,
            'canal' => $contract->canal,
            'referido_identificacion' => $contract->referido_identificacion,
            'referido_nombre' => $contract->referido_nombre,
            'ejecutivo' => $contract->ejecutivo,
            'agencia' => $contract->agencia,
            'aseguradora' => $contract->aseguradora,
            'nro_poliza' => $contract->nro_poliza,
            'nro_certificado' => $contract->nro_certificado,
            'linea_negocio' => $contract->linea_negocio,
            'tipo_periodo' => $contract->tipo_periodo,
            'inicio_vigencia' => optional($contract->inicio_vigencia)->format('Y-m-d'),
            'fin_vigencia' => optional($contract->fin_vigencia)->format('Y-m-d'),
            'es_migrado' => (bool) $contract->es_migrado,
            'es_renovacion' => (bool) $contract->es_renovacion,
            'nro_poliza_origen' => $contract->nro_poliza_origen,
            'endoso_tipo' => $contract->endoso_tipo,
            'endoso_nro' => $contract->endoso_nro,
            'endoso_inicio_vigencia' => optional($contract->endoso_inicio_vigencia)->format('Y-m-d'),
            'endoso_fin_vigencia' => optional($contract->endoso_fin_vigencia)->format('Y-m-d'),
            'endoso_prima' => $contract->endoso_prima,
            'endoso_supercias' => $contract->endoso_supercias,
            'endoso_campesino' => $contract->endoso_campesino,
            'endoso_iva' => $contract->endoso_iva,
            'endoso_derechos' => $contract->endoso_derechos,
            'endoso_otros' => $contract->endoso_otros,
            'endoso_cartera_total' => $contract->endoso_cartera_total,
            'endoso_porcentaje_comision' => $contract->endoso_porcentaje_comision,
            'endoso_comision_saldo' => $contract->endoso_comision_saldo,
            'endoso_comision' => $contract->endoso_comision,
            'endoso_nro_factura' => $contract->endoso_nro_factura,
            'endoso_cant_facturas' => $contract->endoso_cant_facturas,
            'endoso_fecha_emision' => optional($contract->endoso_fecha_emision)->format('Y-m-d'),
            'endoso_fecha_factura' => optional($contract->endoso_fecha_factura)->format('Y-m-d'),
            'endoso_va' => $contract->endoso_va,
            'nro_cuotas' => $contract->nro_cuotas,
            'send_status' => $contract->send_status,
            'odoo_contract_id' => $contract->odoo_contract_id,
            'odoo_movement_id' => $contract->odoo_movement_id,
            'odoo_contract_name' => $contract->odoo_contract_name,
            'last_send_error' => $contract->last_send_error,
            'send_errors' => $this->internalSendBlock($contract->last_send_error)
                ? []
                : $this->odooErrors->interpret($contract->last_send_error),
            'crm_sync' => $this->crmSync($contract),
            'comisiones' => $contract->commissions->map(fn ($row) => [
                'tipo' => $row->tipo,
                'valor' => $row->valor,
                'saldo' => $row->saldo,
                'porcentaje' => $row->porcentaje,
                'fecha_vencimiento' => optional($row->fecha_vencimiento)->format('Y-m-d'),
                'invoice_number' => $row->invoice_number,
                'canal_identificacion' => $row->canal_identificacion,
            ])->all(),
            'objetos' => $contract->objects->map(fn ($row) => [
                'nombre' => $row->nombre,
                'valor_asegurado' => $row->valor_asegurado,
                'tasa' => $row->tasa,
                'prima' => $row->prima,
            ])->all(),
            'cuotas' => $contract->installments->map(fn ($row) => [
                'numero_cuota' => $row->numero_cuota,
                'valor' => $row->valor,
                'saldo' => $row->saldo,
                'fecha' => optional($row->fecha)->format('Y-m-d'),
            ])->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function presentCrmCharges(array $payload): array
    {
        if (($payload['campana_origen'] ?? null) !== EndosoFromCrmOpportunityService::CAMPANA_ORIGEN) {
            return $payload;
        }

        $financial = app(EndosoFromCrmOpportunityService::class)->withStatutoryCharges([
            'endoso_prima' => $payload['endoso_prima'] ?? null,
            'endoso_cartera_total' => $payload['endoso_cartera_total'] ?? null,
            'endoso_supercias' => $payload['endoso_supercias'] ?? null,
            'endoso_campesino' => $payload['endoso_campesino'] ?? null,
            'endoso_derechos' => $payload['endoso_derechos'] ?? null,
            'endoso_iva' => $payload['endoso_iva'] ?? null,
            'endoso_otros' => $payload['endoso_otros'] ?? null,
            'endoso_porcentaje_comision' => $payload['endoso_porcentaje_comision'] ?? null,
            'endoso_comision' => $payload['endoso_comision'] ?? null,
        ]);

        return array_merge($payload, $financial);
    }
}
