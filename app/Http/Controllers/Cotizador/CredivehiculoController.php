<?php

namespace App\Http\Controllers\Cotizador;

use App\Http\Controllers\Controller;
use App\Http\Requests\CrediVehiculos\StoreQuotationRequest;
use App\Http\Requests\CrediVehiculos\UpdateQuotationPlanRequest;
use App\Http\Requests\CrediVehiculos\UpdateQuotationRequest;
use App\Http\Requests\CrediVehiculos\UpdateQuotationVehicleRequest;
use App\Models\CrediVehiculos\Quotation;
use App\Models\File;
use App\Models\General\GenOccupation;
use App\Models\Product\Plan;
use App\Models\Product\Product;
use App\Models\Vehicles\VehVehicle;
use App\Services\AgencyService;
use App\Services\Catalogs\GenCityCatalogService;
use App\Services\Catalogs\GenCountryCatalogService;
use App\Services\Catalogs\GenDocumentTypeCatalogService;
use App\Services\Catalogs\GenGenderCatalogService;
use App\Services\Catalogs\GenMaritalStatusCatalogService;
use App\Services\Catalogs\GenPaymentMethodCatalogService;
use App\Services\Catalogs\GenProvinceCatalogService;
use App\Services\Cotizador\CotInsuranceTypeCatalogService;
use App\Services\Cotizador\CotizadorConnectionResolver;
use App\Services\Cotizador\CotizadorProductService;
use App\Services\Cotizador\VehicleInsuranceAmortizationService;
use App\Services\CrediVehiculos\ClientResolverService;
use App\Services\Clients\ClientLookupService;
use App\Services\CrediVehiculos\QuotationAttachmentService;
use App\Services\CrediVehiculos\QuotationBeneficiaryService;
use App\Services\CrediVehiculos\QuotationDocumentGenerationService;
use App\Services\CrediVehiculos\QuotationInsurabilityService;
use App\Services\CrediVehiculos\QuotationService;
use App\Services\CrediVehiculos\SyncQuotationToSiseService;
use App\Services\FileService;
use App\Services\Generics\GenericCatalogService;
use App\Services\Vehicles\VehBrandCatalogService;
use App\Services\Vehicles\VehColorCatalogService;
use App\Services\Vehicles\VehConcessionaireCatalogService;
use App\Services\Vehicles\VehModelCatalogService;
use App\Services\Vehicles\VehVehicleTypeCatalogService;
use App\Services\Vehicles\VehVehicleUseCatalogService;
use App\Services\Vehicles\VehVehicleService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CredivehiculoController extends Controller
{
    public function index(
        Product $product,
        CotizadorProductService $cotizadorProducts,
        GenericCatalogService $genericCatalog,
        GenDocumentTypeCatalogService $documentTypes,
        GenGenderCatalogService $genders,
        GenMaritalStatusCatalogService $maritalStatuses,
        GenCountryCatalogService $countries,
        GenProvinceCatalogService $provinces,
        GenPaymentMethodCatalogService $paymentMethods,
        AgencyService $agencies,
        VehBrandCatalogService $vehicleBrands,
        VehColorCatalogService $vehicleColors,
        VehVehicleTypeCatalogService $vehicleTypes,
        VehVehicleUseCatalogService $vehicleUses,
        CotInsuranceTypeCatalogService $insuranceTypes,
        VehConcessionaireCatalogService $concessionaires,
    ): Response {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        $connection = $this->productConnection($product);

        return Inertia::render('Cotizador/CvhForm', $this->formProps(
            $genericCatalog,
            $documentTypes,
            $genders,
            $maritalStatuses,
            $countries,
            $provinces,
            $paymentMethods,
            $agencies,
            $vehicleBrands,
            $vehicleColors,
            $vehicleTypes,
            $vehicleUses,
            $insuranceTypes,
            $concessionaires,
            $product,
            $configuration,
            $connection,
            agencyAsOf: null,
        ));
    }

    public function store(
        StoreQuotationRequest $request,
        Product $product,
        CotizadorProductService $cotizadorProducts,
        CotizadorConnectionResolver $connectionResolver,
        ClientResolverService $clientResolver,
        QuotationBeneficiaryService $beneficiaries,
        QuotationInsurabilityService $insurability,
        QuotationService $quotationService,
    ): RedirectResponse {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);

        $data = $request->validated();
        $connection = $connectionResolver->fromRequest($request);
        $quotation = DB::connection($connection)->transaction(function () use (
            $data,
            $connection,
            $product,
            $request,
            $quotationService,
            $clientResolver,
            $beneficiaries,
            $insurability,
            $configuration,
        ): Quotation {
            $owner = $clientResolver->resolve($data['owner'], $connection);
            $payer = $data['payer_is_owner'] ? $owner : $clientResolver->resolve($data['payer'], $connection);
            $quotation = $quotationService->createNew(
                product: $product,
                owner: $owner,
                payer: $payer,
                agencyId: (int) $data['agency_id'],
                paymentMethodId: (int) $data['payment_method_id'],
                replaceExisting: (bool) ($data['replace_existing'] ?? false),
                user: $request->user(),
                connectionName: $connection,
            );

            if ($this->hasSection($configuration, 'beneficiaries')) {
                $beneficiaries->replace($quotation, $data['beneficiaries'] ?? [], $clientResolver, $connection);
            }

            if ($connection === 'mysql') {
                $quotation->update([
                    'payment_account_type' => $data['payment_account_type'] ?? null,
                    'payment_account_number' => $data['payment_account_number'] ?? null,
                    'payment_financial_entity' => $data['payment_financial_entity'] ?? null,
                ]);
            }

            if ($this->hasSection($configuration, 'insurability')) {
                $insurability->replace(
                    $quotation,
                    (bool) data_get($data, 'insurability.has_conditions', false),
                    data_get($data, 'insurability.details', []),
                );
            }

            return $quotation;
        });

        return redirect()
            ->route('cotizadores.product.edit', [$product->identifier, $quotation, ...$this->routeConnection($product)])
            ->with('success', 'Cotización guardada.');
    }

    public function edit(
        Product $product,
        Quotation $quotation,
        CotizadorProductService $cotizadorProducts,
        GenericCatalogService $genericCatalog,
        ClientResolverService $clientResolver,
        SyncQuotationToSiseService $siseSync,
        GenDocumentTypeCatalogService $documentTypes,
        GenGenderCatalogService $genders,
        GenMaritalStatusCatalogService $maritalStatuses,
        GenCountryCatalogService $countries,
        GenProvinceCatalogService $provinces,
        GenPaymentMethodCatalogService $paymentMethods,
        AgencyService $agencies,
        VehBrandCatalogService $vehicleBrands,
        VehColorCatalogService $vehicleColors,
        VehVehicleTypeCatalogService $vehicleTypes,
        VehVehicleUseCatalogService $vehicleUses,
        CotInsuranceTypeCatalogService $insuranceTypes,
        VehConcessionaireCatalogService $concessionaires,
    ): Response {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        $connection = $this->productConnection($product);
        $this->authorize('view', $quotation);

        $quotation->load([
            'owner',
            'payer',
            'beneficiaries.client',
            'insurabilityDetails',
            'status:id,description,slug',
            'vehicle.accessories',
            'amortizations',
            'files.file',
        ]);

        return Inertia::render('Cotizador/CvhForm', $this->formProps(
            $genericCatalog,
            $documentTypes,
            $genders,
            $maritalStatuses,
            $countries,
            $provinces,
            $paymentMethods,
            $agencies,
            $vehicleBrands,
            $vehicleColors,
            $vehicleTypes,
            $vehicleUses,
            $insuranceTypes,
            $concessionaires,
            $product,
            $configuration,
            $connection,
            [
                'id'                => $quotation->id,
                'status'            => $quotation->status?->only(['id', 'description', 'slug']),
                'owner_id'          => $quotation->owner_id,
                'payer_id'          => $quotation->payer_id,
                'agency_id'         => $quotation->agency_id,
                'payment_method_id' => $quotation->payment_method_id,
                'payment_account_type' => $quotation->payment_account_type,
                'payment_account_number' => $quotation->payment_account_number,
                'payment_financial_entity' => $quotation->payment_financial_entity,
                'plan_id'           => $quotation->plan_id,
                'owner'             => $clientResolver->serialize($quotation->owner),
                'payer'             => $clientResolver->serialize($quotation->payer),
                'vehicle'           => $this->serializeVehicle($quotation->vehicle),
                'credit'            => $this->serializeCredit($quotation),
                'beneficiaries'     => $quotation->beneficiaries
                    ->map(function ($beneficiary) use ($clientResolver): array {
                        $client = $beneficiary->client;
                        $clientData = $clientResolver->serialize($client);
                        $clientData['birth_date'] = $this->dateForInput($client->birth_date);

                        return [
                            'id' => $beneficiary->id,
                            'client' => $clientData,
                            'participation_percentage' => $beneficiary->participation_percentage,
                            'kinship' => $beneficiary->kinship,
                        ];
                    })
                    ->values(),
                'has_insurability_conditions' => $quotation->has_insurability_conditions,
                'insurability_details' => $quotation->insurabilityDetails
                    ->map(fn ($detail): array => [
                        'id' => $detail->id,
                        'condition_description' => $detail->condition_description,
                        'doctor_name' => $detail->doctor_name,
                        'diagnosis_date' => $this->dateForInput($detail->diagnosis_date),
                    ])
                    ->values(),
                'sise'              => $siseSync->status($quotation),
                'document_files'    => app(QuotationAttachmentService::class)->serialize($quotation),
            ],
            agencyAsOf: $quotation->created_at?->toDateString(),
        ));
    }

    public function sendToSise(
        Request $request,
        Product $product,
        Quotation $quotation,
        CotizadorProductService $cotizadorProducts,
        QuotationAttachmentService $attachments,
        QuotationService $quotationService,
    ): RedirectResponse {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        abort_unless($this->hasSection($configuration, 'sise'), 404);
        $this->authorize('sendToSise', $quotation);

        $request->validate($attachments->rules());
        $storedAttachments = $attachments->store(
            $quotation,
            $request->file('attachments', []),
            $request->user(),
        );
        if ($storedAttachments !== []) {
            $quotationService->recordAttachmentsUploaded(
                $quotation,
                $request->user(),
                collect($storedAttachments)->pluck('document_type')->filter()->values()->all(),
            );
        }
        $quotation->load('files.file');
        $result = $quotationService->sendToSise($quotation, $request->user());
        $flashKey = $result['sent'] ? 'success' : 'error';

        return redirect()
            ->route('cotizadores.product.edit', [$product->identifier, $quotation, ...$this->routeConnection($product)])
            ->with($flashKey, $result['message'])
            ->with('sise_result', $result);
    }

    public function generateDocument(
        Request $request,
        Product $product,
        Quotation $quotation,
        string $document,
        CotizadorProductService $cotizadorProducts,
        QuotationDocumentGenerationService $documents,
    ): JsonResponse {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        abort_unless($this->hasSection($configuration, 'document_generation'), 404);
        $this->authorize('update', $quotation);

        $connection = $this->productConnection($product);
        $file = $documents->generate(
            connectionName: $connection,
            quotationId: (int) $quotation->id,
            productIdentifier: $product->identifier,
            documentKey: $document,
            user: $request->user(),
        );

        return response()->json([
            'download_url' => route('cotizadores.product.files.view', [
                $product->identifier,
                $quotation,
                $file->public_id,
                ...$this->routeConnection($product),
            ]),
        ]);
    }

    public function showAttachment(
        Request $request,
        Product $product,
        Quotation $quotation,
        string $file,
        FileService $fileService,
        CotizadorProductService $cotizadorProducts,
    ) {
        $this->configuredProduct($product, $cotizadorProducts);
        $this->authorize('view', $quotation);

        $record = File::on($this->productConnection($product))
            ->where('public_id', $file)
            ->where('domain_slug', 'credivehiculos')
            ->firstOrFail();

        $fileRelation = $quotation->files()->where('file_id', $record->id)->first();
        $generatedDocument = $fileRelation
            && in_array($fileRelation->document_type, $this->generatedDocumentTypes($product), true);
        abort_unless($fileRelation?->is_current || $generatedDocument, 404);

        if ($request->boolean('inline')) {
            abort_unless(
                $record->mime === 'application/pdf' || str_starts_with((string) $record->mime, 'image/'),
                415,
                'El archivo no admite vista previa.',
            );
        }

        return $fileService->view($record, $request->boolean('download'));
    }

    public function update(
        UpdateQuotationRequest $request,
        Product $product,
        Quotation $quotation,
        CotizadorProductService $cotizadorProducts,
        CotizadorConnectionResolver $connectionResolver,
        ClientResolverService $clientResolver,
        QuotationBeneficiaryService $beneficiaries,
        QuotationInsurabilityService $insurability,
        QuotationService $quotationService,
        QuotationDocumentGenerationService $documents,
    ): RedirectResponse {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);

        $connection = $connectionResolver->fromRequest($request);

        DB::connection($connection)->transaction(function () use ($request, $product, $quotation, $clientResolver, $quotationService, $documents, $beneficiaries, $insurability, $configuration, $connection): void {
            $data = $request->validated();

            $owner = $clientResolver->resolve($data['owner'], $connection);
            $payer = $data['payer_is_owner']
                ? $owner
                : $clientResolver->resolve($data['payer'], $connection);

            $quotation->update([
                'owner_id'          => $owner->id,
                'payer_id'          => $payer->id,
                'agency_id'         => $data['agency_id'],
                'payment_method_id' => $data['payment_method_id'],
            ]);

            if ($connection === 'mysql') {
                $quotation->update([
                    'payment_account_type' => $data['payment_account_type'] ?? null,
                    'payment_account_number' => $data['payment_account_number'] ?? null,
                    'payment_financial_entity' => $data['payment_financial_entity'] ?? null,
                ]);
            }

            if ($this->hasSection($configuration, 'beneficiaries')) {
                $beneficiaries->replace($quotation, $data['beneficiaries'] ?? [], $clientResolver, $connection);
            }

            if ($this->hasSection($configuration, 'insurability')) {
                $insurability->replace(
                    $quotation,
                    (bool) data_get($data, 'insurability.has_conditions', false),
                    data_get($data, 'insurability.details', []),
                );
            }

            $quotationService->recordInitialUpdate($quotation, $request->user(), [
                'owner_id'          => $owner->id,
                'payer_id'          => $payer->id,
                'agency_id'         => $data['agency_id'],
                'payment_method_id' => $data['payment_method_id'],
                'beneficiary_count' => count($data['beneficiaries'] ?? []),
                'has_insurability_conditions' => (bool) data_get($data, 'insurability.has_conditions', false),
            ]);
            $documents->invalidateCurrentDocuments($quotation, $product);
        });

        return redirect()
            ->route('cotizadores.product.edit', [$product->identifier, $quotation, ...$this->routeConnection($product)])
            ->with('success', 'Cotización actualizada.');
    }

    public function updatePlan(
        UpdateQuotationPlanRequest $request,
        Product $product,
        Quotation $quotation,
        CotizadorProductService $cotizadorProducts,
        QuotationService $quotationService,
        QuotationDocumentGenerationService $documents,
    ): RedirectResponse {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        abort_unless($this->hasSection($configuration, 'plans'), 404);

        $connection = $this->productConnection($product);
        $plan = Plan::on('core')
            ->where('pro_product_id', $product->id)
            ->where('status', true)
            ->findOrFail($request->integer('plan_id'));
        DB::connection($connection)->transaction(function () use ($quotation, $product, $plan, $request, $quotationService, $documents): void {
            $quotationService->recordPlanSelection($quotation, $plan, $request->user());
            $documents->invalidateCurrentDocuments($quotation, $product);
        });

        return redirect()
            ->route('cotizadores.product.edit', [$product->identifier, $quotation, ...$this->routeConnection($product)])
            ->with('success', 'Plan seleccionado y guardado.');
    }

    public function previewAmortization(
        Request $request,
        Product $product,
        Quotation $quotation,
        CotizadorProductService $cotizadorProducts,
        VehicleInsuranceAmortizationService $amortization,
    ): JsonResponse {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        abort_unless($this->hasSection($configuration, 'amortization'), 404);
        $this->authorize('update', $quotation);

        try {
            $mode = $request->input('mode', 'annual');
            abort_unless(in_array($mode, ['annual', 'monthly'], true), 422);

            return response()->json(['data' => $amortization->calculateFromInput(
                $quotation,
                (array) $request->input('vehicle', []),
                (array) $request->input('credit', []),
                $mode,
            )]);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return response()->json(['message' => 'La amortización requiere datos pendientes.', 'errors' => $exception->errors()], 422);
        }
    }

    public function downloadMonthlyAmortizationPdf(
        Product $product,
        Quotation $quotation,
        CotizadorProductService $cotizadorProducts,
        VehicleInsuranceAmortizationService $amortization,
    ) {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        abort_unless($this->hasSection($configuration, 'amortization'), 404);
        $this->authorize('view', $quotation);

        $quotation->load([
            'owner',
            'vehicle.vehicleState',
            'vehicle.accessories',
            'product.plans',
        ]);

        $calculation = $amortization->calculate($quotation, 'monthly');

        return Pdf::loadView('pdf.credivehiculos.monthly-amortization', [
            'quotation' => $quotation,
            'rows'      => $calculation['years'],
        ])->setPaper('a4', 'portrait')
            ->download("cuotas-mensuales-cotizacion-{$quotation->id}.pdf");
    }

    public function updateVehicle(
        UpdateQuotationVehicleRequest $request,
        Product $product,
        Quotation $quotation,
        CotizadorProductService $cotizadorProducts,
        QuotationService $quotationService,
        QuotationDocumentGenerationService $documents,
        VehicleInsuranceAmortizationService $amortization,
    ): RedirectResponse {
        $configuration = $this->configuredProduct($product, $cotizadorProducts);
        abort_unless($this->hasSection($configuration, 'vehicle'), 404);

        DB::connection($this->productConnection($product))->transaction(function () use ($request, $quotation, $quotationService, $documents, $amortization, $product): void {
            $data = $request->validated();
            $accessories = $data['accessories'] ?? [];
            $credit = $data['credit'];
            unset($data['accessories'], $data['credit']);

            if ($quotation->vehicle_id) {
                $vehicle = $quotation->vehicle()->firstOrFail();
                $vehicle->update($data);
            } else {
                $vehicle = VehVehicle::on($this->productConnection($product))->create($data);
            }

            $quotation->update(array_merge(
                ['vehicle_id' => $vehicle->id],
                $this->creditAttributes($credit),
            ));

            $vehicle->update(['vehicle_state_id' => $vehicle->is_new ? 1 : 2]);
            $quotation->update(['vehicle_state_id' => $vehicle->vehicle_state_id]);
            $amortization->persist($quotation->fresh(['vehicle', 'product.plans']));

            $accessoryIds = collect($accessories)
                ->pluck('id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            $vehicle->accessories()
                ->when(
                    $accessoryIds !== [],
                    fn ($query) => $query->whereNotIn('id', $accessoryIds),
                )
                ->delete();

            foreach ($accessories as $accessory) {
                $attributes = [
                    'description' => $accessory['description'],
                    'value'       => $accessory['value'],
                ];

                if (! empty($accessory['id'])) {
                    $vehicle->accessories()->findOrFail($accessory['id'])->update($attributes);
                } else {
                    $vehicle->accessories()->create($attributes);
                }
            }

            $quotationService->recordVehicleUpdate($quotation, $request->user(), [
                'vehicle_id'       => $vehicle->id,
                'accessory_count'  => count($accessories),
                'operation_number' => $quotation->operation_number,
            ]);
            $documents->invalidateCurrentDocuments($quotation, $product);
        });

        return redirect()
            ->route('cotizadores.product.edit', [$product->identifier, $quotation, ...$this->routeConnection($product)])
            ->with('success', 'Datos del vehículo y crédito guardados.');
    }

    public function lookupChassis(Request $request, VehVehicleService $vehicles): JsonResponse
    {
        $data = $request->validate([
            'chassis'      => ['required', 'string', 'max:100'],
            'quotation_id' => ['nullable', 'integer', 'exists:'.app(CotizadorConnectionResolver::class)->fromRequest($request).'.cot_quotations,id'],
        ]);
        $ignoreQuotationId = isset($data['quotation_id']) ? (int) $data['quotation_id'] : null;

        if ($ignoreQuotationId) {
            $this->authorize('view', Quotation::on(app(CotizadorConnectionResolver::class)->fromRequest($request))->findOrFail($ignoreQuotationId));
        }

        $conflict = ['status' => 'none', 'quotation_id' => null, 'message' => null];
        $quotation = $vehicles->findActiveQuotationWithChassis($data['chassis'], $ignoreQuotationId, app(CotizadorConnectionResolver::class)->fromRequest($request));

        if ($quotation) {
            $conflict = [
                'status'       => 'blocked',
                'quotation_id' => $quotation->id,
                'message'      => $vehicles->chassisConflictMessage($quotation),
            ];
        }

        return response()->json(['conflict' => $conflict]);
    }

    public function lookupClient(
        Request $request,
        string $identification,
        ClientLookupService $clientLookup,
        QuotationService $quotationService,
        CotizadorProductService $cotizadorProducts,
    ): JsonResponse {
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($request);
        $lookup = $clientLookup->findOrFetchByIdentification($identification, [], $connection);
        $client = $lookup['data'] ?? null;
        $conflict = ['status' => 'none', 'quotation_id' => null, 'message' => null];

        if ($request->filled('product_identifier')) {
            $product = Product::on('core')
                ->where('identifier', $request->string('product_identifier')->toString())
                ->firstOrFail();
            abort_unless($cotizadorProducts->isAvailable($product), 404);

            $conflict = $quotationService->checkExistingForNewProcess(
                identification: $identification,
                productId: $product->id,
                ignoreQuotationId: $request->integer('quotation_id') ?: null,
                connectionName: $connection,
            );
        }

        return response()->json([
            'found'    => $client !== null,
            'client'   => $client,
            'conflict' => $conflict,
        ]);
    }

    public function provinces(Request $request, int $country, GenProvinceCatalogService $provinces): JsonResponse
    {
        return response()->json([
            'data' => $provinces->options($country, app(CotizadorConnectionResolver::class)->fromRequest($request)),
        ]);
    }

    public function cities(Request $request, int $province, GenCityCatalogService $cities): JsonResponse
    {
        return response()->json([
            'data' => $cities->options($province, app(CotizadorConnectionResolver::class)->fromRequest($request)),
        ]);
    }

    public function vehicleModels(Request $request, int $brand, VehModelCatalogService $models): JsonResponse
    {
        return response()->json([
            'data' => $models->options($brand, app(CotizadorConnectionResolver::class)->fromRequest($request)),
        ]);
    }

    private function formProps(
        GenericCatalogService $genericCatalog,
        GenDocumentTypeCatalogService $documentTypes,
        GenGenderCatalogService $genders,
        GenMaritalStatusCatalogService $maritalStatuses,
        GenCountryCatalogService $countries,
        GenProvinceCatalogService $provinces,
        GenPaymentMethodCatalogService $paymentMethods,
        AgencyService $agencies,
        VehBrandCatalogService $vehicleBrands,
        VehColorCatalogService $vehicleColors,
        VehVehicleTypeCatalogService $vehicleTypes,
        VehVehicleUseCatalogService $vehicleUses,
        CotInsuranceTypeCatalogService $insuranceTypes,
        VehConcessionaireCatalogService $concessionaires,
        Product $product,
        array $formConfiguration,
        string $connection,
        ?array $quotation = null,
        ?string $agencyAsOf = null,
    ): array {
        return [
            'product'                => $product->only(['id', 'identifier', 'name']),
            'formConfiguration'      => $formConfiguration,
            'quotation'              => $quotation,
            'documentConfiguration'  => config('credivehiculos.attachments', []),
            'generatedDocuments'     => $this->generatedDocuments($product, $formConfiguration),
            'lifecycleConfiguration' => config('credivehiculos.lifecycle', []),
            'personConfigurations'   => config('person_forms'),
            'beneficiaryConfiguration' => [
                'maxCount' => max(1, (int) config('credivehiculos.beneficiaries.max_count', 5)),
                'kinships' => array_values((array) config('credivehiculos.beneficiaries.kinships', [])),
            ],
            'vehicleConfiguration'   => $this->vehicleConfiguration(),
            'creditConfiguration'    => $this->creditConfiguration(),
            'planConfiguration'      => $this->planConfiguration($product, $formConfiguration),
            'catalogs'               => [
                'documentTypes'    => $documentTypes->options($connection),
                'genders'          => $genders->options($connection),
                'maritalStatuses'  => $maritalStatuses->options($connection),
                'countries'        => $countries->options($connection),
                'occupations'      => $genericCatalog->options(GenOccupation::class, connectionName: $connection),
                'provinces'        => $provinces->options(connectionName: $connection),
                'residenceProvinces' => $provinces->optionsByCountryCode(1, $connection),
                'cities'           => [],
                'paymentMethods'   => $paymentMethods->options($connection),
                'agencies'         => $agencies->options($connection, $agencyAsOf),
                'vehicleBrands'    => $vehicleBrands->options($connection),
                'vehicleModels'    => [],
                'vehicleColors'    => $vehicleColors->options($connection),
                'vehicleTypes'     => $vehicleTypes->options($connection),
                'vehicleUses'      => $vehicleUses->options($connection),
                'vehicleProvinces' => $provinces->optionsByCountryCode(1, $connection),
                'vehicleCities'    => [],
                'insuranceTypes'   => $insuranceTypes->options(
                    $product->ramo_id,
                    'core',
                ),
                'plans'            => $product->plans()->where('status', true)->get(['id', 'name']),
                'creditProvinces'  => $provinces->optionsByCountryCode(1, $connection),
                'creditCities'     => [],
                'concessionaires'  => $concessionaires->options($connection),
            ],
        ];
    }

    private function configuredProduct(
        Product $product,
        CotizadorProductService $products,
    ): array {
        abort_unless($products->isAvailable($product), 404);

        $configuration = $products->configuration($product);
        abort_if($configuration === null, 404);

        return $configuration;
    }

    private function productConnection(Product $product): string
    {
        return 'mysql';
    }

    private function dateForInput(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        return $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : substr((string) $value, 0, 10);
    }

    private function routeConnection(Product $product): array
    {
        return [];
    }

    private function generatedDocuments(Product $product, array $configuration): array
    {
        if (! $this->hasSection($configuration, 'document_generation')) {
            return [];
        }

        $documents = config("afs.cotizador_documents.products.{$product->identifier}.documents", []);

        return collect($documents)
            ->map(fn (array $document, string $key): array => [
                'key' => $key,
                'label' => $document['label'] ?? 'Generar documento',
            ])
            ->values()
            ->all();
    }

    private function generatedDocumentTypes(Product $product): array
    {
        return collect(config("afs.cotizador_documents.products.{$product->identifier}.documents", []))
            ->pluck('document_type')
            ->filter()
            ->values()
            ->all();
    }

    private function hasSection(array $configuration, string $section): bool
    {
        return collect($configuration['tabs'] ?? [])
            ->contains(fn (array $tab): bool => in_array($section, $tab['sections'] ?? [], true));
    }

    private function planConfiguration(Product $product, array $configuration): array
    {
        if (! $this->hasSection($configuration, 'plans')) {
            return ['plans' => [], 'coverages' => []];
        }

        $plans = $product->plans()
            ->where('status', true)
            ->orderBy('sort_order')
            ->get([
                'id', 'name', 'description', 'net_monthly_premium', 'total_monthly_premium',
                'other_charges_without_vat', 'other_charges_with_vat', 'sort_order',
            ]);
        $planIds = $plans->pluck('id');
        $coverages = $product->coverages()
            ->where('status', true)
            ->with(['values' => fn ($query) => $query
                ->where('status', true)
                ->whereIn('pro_plan_id', $planIds)])
            ->get();

        return [
            'plans' => $plans->map(fn (Plan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'net_monthly_premium' => $plan->net_monthly_premium,
                'total_monthly_premium' => $plan->total_monthly_premium,
                'other_charges_without_vat' => $plan->other_charges_without_vat,
                'other_charges_with_vat' => $plan->other_charges_with_vat,
                'sort_order' => $plan->sort_order,
            ])->values()->all(),
            'coverages' => $this->serializeCoverageRows($coverages, $plans),
        ];
    }

    private function serializeCoverageRows($nodes, $plans, ?int $parentId = null): array
    {
        return $nodes
            ->where('parent_id', $parentId)
            ->map(function ($node) use ($nodes, $plans): array {
                $row = [
                    'type' => $node->type,
                    'description' => $node->description,
                    'display_value' => $node->display_value,
                ];

                if ($node->type === 'group') {
                    $row['children'] = $this->serializeCoverageRows($nodes, $plans, (int) $node->id);

                    return $row;
                }

                $row['values'] = $plans->map(function (Plan $plan) use ($node): ?array {
                    $value = $node->values->firstWhere('pro_plan_id', $plan->id);
                    if (! $value) {
                        return null;
                    }

                    return [
                        'value_type' => $value->value_type,
                        'display_value' => $value->display_value,
                        'amount' => $value->amount,
                    ];
                })->values()->all();

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function vehicleFields(): array
    {
        return [
            'id',
            'brand_id',
            'model_id',
            'province_id',
            'city_id',
            'chassis',
            'cpn_ramv',
            'engine',
            'plate',
            'year',
            'commercial_value',
            'color_id',
            'vehicle_type_id',
            'vehicle_use_id',
            'is_new',
            'requires_device',
            'reference',
        ];
    }

    private function serializeVehicle(?VehVehicle $vehicle): ?array
    {
        if (! $vehicle) {
            return null;
        }

        return array_replace($vehicle->only($this->vehicleFields()), [
            'accessories' => $vehicle->accessories
                ->map(fn ($accessory) => $accessory->only(['id', 'description', 'value']))
                ->values(),
        ]);
    }

    private function vehicleConfiguration(): array
    {
        $percentage = max(0, (int) config(
            'credivehiculos.vehicle_accessories.max_percentage',
            0,
        ));

        return [
            'years' => range(
                now()->year + 1,
                now()->year - max(0, (int) config('credivehiculos.vehicle.years_back', 0)),
            ),
            'accessories' => [
                'maxLines' => max(0, (int) config(
                    'credivehiculos.vehicle_accessories.max_lines',
                    0,
                )),
                'maxPercentage' => $percentage,
                'limitMessage'  => str_replace(
                    ':percentage',
                    (string) $percentage,
                    (string) config('credivehiculos.vehicle_accessories.limit_message'),
                ),
            ],
        ];
    }

    private function serializeCredit(Quotation $quotation): array
    {
        return [
            'insurance_type_id'       => $quotation->insurance_type_id,
            'plan_id'                 => $quotation->plan_id,
            'credit_term_years'       => $quotation->credit_term_years,
            'requires_inspection'     => $quotation->requires_inspection,
            'province_id'             => $quotation->credit_province_id,
            'city_id'                 => $quotation->credit_city_id,
            'includes_insurance'      => $quotation->includes_insurance,
            'includes_loss_of_profit' => $quotation->includes_loss_of_profit,
            'credit_date'             => $quotation->credit_date?->format('Y-m-d'),
            'first_payment_date'      => $quotation->first_payment_date?->format('Y-m-d'),
            'credit_end_date'         => $quotation->credit_end_date?->format('Y-m-d'),
            'concessionaire_id'       => $quotation->concessionaire_id,
            'operation_number'        => $quotation->operation_number,
        ];
    }

    private function creditConfiguration(): array
    {
        $maxTermYears = max(1, (int) config('credivehiculos.credit.max_term_years', 1));

        return [
            'terms' => collect(range(1, $maxTermYears))
                ->map(fn (int $years) => [
                    'id'          => $years,
                    'description' => $years === 1 ? '1 Año' : "{$years} Años",
                ]),
        ];
    }

    private function creditAttributes(array $credit): array
    {
        return [
            'insurance_type_id'       => $credit['insurance_type_id'] ?? null,
            'plan_id'                 => $credit['plan_id'],
            'credit_term_years'       => $credit['credit_term_years'],
            'requires_inspection'     => $credit['requires_inspection'],
            'credit_province_id'      => $credit['province_id'],
            'credit_city_id'          => $credit['city_id'],
            'includes_insurance'      => $credit['includes_insurance'],
            'includes_loss_of_profit' => $credit['includes_loss_of_profit'],
            'credit_date'             => $credit['credit_date'],
            'first_payment_date'      => $credit['first_payment_date'],
            'credit_end_date'         => $credit['credit_end_date'] ?? null,
            'concessionaire_id'       => $credit['concessionaire_id'] ?? null,
            'operation_number'        => $credit['operation_number'] ?? null,
        ];
    }
}
