<?php

namespace App\Http\Controllers\Crm;

use App\Events\Crm\OpportunityFinalized;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\LookupAgencyCommissionRequest;
use App\Models\Client;
use App\Models\Crm\CrmBusinessCategory;
use App\Models\Crm\CrmOpportunity;
use App\Models\Crm\CrmOpportunityFile;
use App\Models\Crm\CrmOpportunityLog;
use App\Models\Crm\CrmOpportunityMovement;
use App\Models\Crm\CrmOpportunityStatus;
use App\Models\Crm\CrmOpportunityType;
use App\Models\Crm\CrmPaymentMethod;
use App\Models\Proveedor;
use App\Models\Ramo;
use App\Models\User;
use App\Services\ClientProfileService;
use App\Services\Crm\OpportunityDocumentService;
use App\Services\Crm\OpportunityService;
use App\Support\ClientProfileRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmOpportunityController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50];

    private const SORTABLE_COLUMNS = [
        'id',
        'registered_at',
        'client_name',
        'executive_id',
        'opportunity_type_id',
        'business_category_id',
        'ramo_id',
        'insurer_id',
        'status_id',
        'net_premium',
        'calculated_commission',
        'gross_premium',
        'expected_close_date',
        'actual_completed_at',
        'urgency_level',
    ];

    public function __construct(
        private readonly OpportunityService $opportunityService,
        private readonly OpportunityDocumentService $opportunityDocumentService,
        private readonly ClientProfileService $clientProfiles,
    ) {}

    public function index(Request $request)
    {
        $canManageAll = $this->canManageAll($request);
        $canViewCartera = $this->canViewCartera($request);
        $canViewAll = $canManageAll || $canViewCartera;
        $filters = $this->listFilters($request, $canManageAll);

        $query = CrmOpportunity::query()
            ->with([
                'executive:id,name,regionalId',
                'type:id,name,slug',
                'status:id,name,slug',
                'businessCategory:id,name,slug',
                'ramo:id,name,slug',
                'insurer:id,name',
            ])
            ->when(! $canViewAll, function (Builder $query) use ($request) {
                $query->where('executive_id', $request->user()->id);
            })
            ->when($canViewCartera && ! $canManageAll, function (Builder $query) {
                $query->whereHas('status', fn (Builder $statusQuery) => $statusQuery->whereIn(
                    'slug',
                    $this->carteraStatusSlugs()
                ));
            })
            ->when($canManageAll && $filters['executive_id'], function (Builder $query) use ($filters) {
                $query->whereIn('executive_id', $filters['executive_id']);
            })
            ->when($filters['id'] !== '', function (Builder $query) use ($filters) {
                if (preg_match('/^(?:OP-?)?0*(\d+)$/i', $filters['id'], $matches)) {
                    $query->whereKey((int) $matches[1]);

                    return;
                }

                $query->whereRaw('1 = 0');
            })
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $search = $filters['search'];
                $query->where(function (Builder $where) use ($search) {
                    $where->where('client_name', 'like', "%{$search}%")
                        ->orWhere('client_identification', 'like', "%{$search}%")
                        ->orWhere('client_phone', 'like', "%{$search}%")
                        ->orWhere('client_email', 'like', "%{$search}%")
                        ->orWhere('policy_number', 'like', "%{$search}%")
                        ->orWhere('accounting_document_number', 'like', "%{$search}%")
                        ->orWhereRelation('insurer', 'name', 'like', "%{$search}%")
                        ->orWhereRelation('executive', 'name', 'like', "%{$search}%");

                    if (preg_match('/^OP-?0*(\d+)$/i', $search, $matches)) {
                        $where->orWhere('id', (int) $matches[1]);
                    }
                });
            })
            ->when($filters['client_name'] !== '', fn (Builder $query) => $query->where('client_name', 'like', "%{$filters['client_name']}%"))
            ->when($filters['ramo_id'], fn (Builder $query, array $ids) => $query->whereIn('ramo_id', $ids))
            ->when($filters['insurer_id'], fn (Builder $query, array $ids) => $query->whereIn('insurer_id', $ids))
            ->when($filters['status_id'], fn (Builder $query, array $ids) => $query->whereIn('status_id', $ids))
            ->when($filters['business_category_id'], fn (Builder $query, array $ids) => $query->whereIn('business_category_id', $ids))
            ->when($filters['opportunity_type_id'], fn (Builder $query, array $ids) => $query->whereIn('opportunity_type_id', $ids))
            ->when($filters['start_date'], fn (Builder $query, string $date) => $query->whereDate('registered_at', '>=', $date))
            ->when($filters['end_date'], fn (Builder $query, string $date) => $query->whereDate('registered_at', '<=', $date))
            ->when($filters['net_premium'] !== '', fn (Builder $query) => $query->where('net_premium', $filters['net_premium']))
            ->when($filters['calculated_commission'] !== '', fn (Builder $query) => $query->where('calculated_commission', $filters['calculated_commission']))
            ->when($filters['gross_premium'] !== '', fn (Builder $query) => $query->where('gross_premium', $filters['gross_premium']))
            ->when($filters['completed_from'], fn (Builder $query, string $date) => $query->whereDate('actual_completed_at', '>=', $date))
            ->when($filters['completed_to'], fn (Builder $query, string $date) => $query->whereDate('actual_completed_at', '<=', $date));

        $this->opportunityService->applyUrgencyFilter($query, $filters['urgency_level']);

        $this->applySorting($query, $filters['sort_by'], $filters['sort_direction']);

        $items = $query->paginate($filters['per_page'])->withQueryString();

        return Inertia::render('CRM/Opportunities/Index', [
            'filters'                 => $filters,
            'items'                   => $items->through(fn (CrmOpportunity $opportunity) => $this->serializeOpportunitySummary($opportunity)),
            'catalogs'                => $this->catalogs($canViewCartera && ! $canManageAll),
            'users'                   => $canManageAll ? $this->usersWithOpportunities() : [],
            'statusRequirements'      => config('crm.status_requirements', []),
            'accountingDocumentTypes' => config('crm.accounting_document_types', []),
            'identificationTypes'     => config('crm.identification_types', []),
            'campaignCategorySlug'    => config('crm.campaign_business_category_slug', 'campania-ba'),
            'conditionalFields'       => config('crm.conditional_fields', []),
            'urgencyLevels'           => $this->opportunityService->urgencyFilterOptions(),
            'can'                     => [
                'manageAll' => $canManageAll,
                'create'    => $request->user()?->can('crm.opportunities') || $request->user()?->can('crm.admin'),
                'update'    => $request->user()?->can('crm.opportunities') || $request->user()?->can('crm.admin'),
            ],
        ]);
    }

    public function show(Request $request, CrmOpportunity $opportunity): JsonResponse
    {
        $this->authorizeOpportunity($request, $opportunity);

        $opportunity->load([
            'executive:id,name,regionalId',
            'type:id,name,slug',
            'movement:id,name,slug',
            'status:id,name,slug',
            'businessCategory:id,name,slug',
            'paymentMethod:id,name,slug',
            'ramo:id,name,slug',
            'insurer:id,name',
            'logs.user:id,name',
            'logs.fromStatus:id,name,slug',
            'logs.toStatus:id,name,slug',
            'logs.files',
            'files',
            'paymentDocumentFile',
            'client',
        ]);

        return response()->json($this->serializeOpportunity($opportunity));
    }

    public function create()
    {
        return Inertia::render('CRM/Opportunities/Form', [
            ...$this->formProps(),
            'opportunity' => null,
        ]);
    }

    public function edit(Request $request, CrmOpportunity $opportunity)
    {
        $this->authorizeOpportunity($request, $opportunity);

        $opportunity->load([
            'executive:id,name,regionalId',
            'type:id,name,slug',
            'movement:id,name,slug',
            'status:id,name,slug',
            'businessCategory:id,name,slug',
            'paymentMethod:id,name,slug',
            'ramo:id,name,slug',
            'insurer:id,name',
            'files',
            'paymentDocumentFile',
            'client',
        ]);

        return Inertia::render('CRM/Opportunities/Form', [
            ...$this->formProps(),
            'opportunity' => $this->serializeOpportunity($opportunity),
            'returnQuery' => $this->listQuery($request),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateOpportunity($request);
        $storedPaths = [];
        $obsoletePaths = [];
        $finalizedOpportunityId = null;

        try {
            DB::transaction(function () use ($request, $data, &$storedPaths, &$obsoletePaths, &$finalizedOpportunityId) {
                $client = $this->resolveClient($data);
                $statusId = (int) $data['status_id'];

                $opportunity = CrmOpportunity::create(array_merge(
                    $this->payload($request, $data, $client),
                    ['status_id' => $statusId]
                ));

                $log = CrmOpportunityLog::create([
                    'opportunity_id' => $opportunity->id,
                    'user_id'        => $request->user()->id,
                    'type'           => 'status_change',
                    'body'           => 'Creación de oportunidad',
                    'to_status_id'   => $statusId,
                ]);

                $files = $this->opportunityDocumentService->store(
                    $opportunity,
                    $log,
                    (int) $request->user()->id,
                    $this->uploadedDocuments($request),
                    $storedPaths,
                    $obsoletePaths
                );

                if ($files !== []) {
                    $log->update(['metadata' => ['files' => $files]]);
                }

                if ($this->statusIdIsFinalizado($statusId)) {
                    $finalizedOpportunityId = $opportunity->id;
                }
            });
        } catch (\Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);

            throw $exception;
        }

        $this->deleteStoredPaths($obsoletePaths);
        $this->dispatchOpportunityFinalizedAfterCommit($finalizedOpportunityId);

        return redirect()
            ->route('crm.opportunities.index')
            ->with('success', 'Oportunidad creada correctamente.');
    }

    public function update(Request $request, CrmOpportunity $opportunity)
    {
        $this->authorizeOpportunity($request, $opportunity);
        $data = $this->validateOpportunity($request, $opportunity);
        $storedPaths = [];
        $obsoletePaths = [];
        $finalizedOpportunityId = null;

        try {
            DB::transaction(function () use ($request, $opportunity, $data, &$storedPaths, &$obsoletePaths, &$finalizedOpportunityId) {
                $client = $this->resolveClient($data);
                $oldStatusId = $opportunity->status_id;
                $newStatusId = (int) $data['status_id'];
                $payload = $this->payload($request, $data, $client);
                unset($payload['executive_id'], $payload['regional_id']);
                $changes = $this->auditedChanges($opportunity, $payload);
                $uploads = $this->uploadedDocuments($request);

                $opportunity->update(array_merge(
                    $payload,
                    ['status_id' => $newStatusId]
                ));

                if ((int) $oldStatusId !== $newStatusId || $changes !== [] || $uploads !== []) {
                    $log = CrmOpportunityLog::create([
                        'opportunity_id' => $opportunity->id,
                        'user_id'        => $request->user()->id,
                        'type'           => 'opportunity_updated',
                        'body'           => $this->updateLogBody((int) $oldStatusId !== $newStatusId, $changes, $uploads),
                        'from_status_id' => (int) $oldStatusId !== $newStatusId ? $oldStatusId : null,
                        'to_status_id'   => (int) $oldStatusId !== $newStatusId ? $newStatusId : null,
                        'metadata'       => ['changes' => $changes],
                    ]);

                    $files = $this->opportunityDocumentService->store(
                        $opportunity,
                        $log,
                        (int) $request->user()->id,
                        $uploads,
                        $storedPaths,
                        $obsoletePaths
                    );

                    $log->update(['metadata' => [
                        'changes' => $changes,
                        'files'   => $files,
                    ]]);
                }

                if ($this->becameFinalizado($oldStatusId, $newStatusId)) {
                    $finalizedOpportunityId = $opportunity->id;
                }
            });
        } catch (\Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);

            throw $exception;
        }

        $this->deleteStoredPaths($obsoletePaths);
        $this->dispatchOpportunityFinalizedAfterCommit($finalizedOpportunityId);

        return redirect()
            ->route('crm.opportunities.index', $this->returnListQuery($request))
            ->with('success', 'Oportunidad actualizada correctamente.');
    }

    public function storeObservation(Request $request, CrmOpportunity $opportunity)
    {
        $this->authorizeOpportunity($request, $opportunity);

        $data = $request->validate([
            'body'    => ['required', 'string', 'max:5000'],
            'files'   => ['nullable', 'array'],
            'files.*' => [
                'file',
                'max:'.config('crm.attachment.max_kb', 2048),
                'mimes:'.implode(',', config('crm.attachment.mimes', [])),
            ],
        ]);

        $storedPaths = [];

        try {
        DB::transaction(function () use ($request, $opportunity, $data, &$storedPaths) {
            $log = CrmOpportunityLog::create([
                'opportunity_id' => $opportunity->id,
                'user_id'        => $request->user()->id,
                'type'           => 'observation',
                'body'           => $data['body'],
            ]);

            foreach ($request->file('files', []) as $file) {
                $fileRecord = $this->opportunityDocumentService->storeFile(
                    $opportunity,
                    $file,
                    ['log_id' => $log->id],
                    $storedPaths
                );

                CrmOpportunityFile::create([
                    'opportunity_id' => $opportunity->id,
                    'log_id'         => $log->id,
                    'user_id'        => $request->user()->id,
                    'file_id'        => $fileRecord->id,
                    'disk'           => $fileRecord->disk,
                    'path'           => $fileRecord->path,
                    'original_name'  => $file->getClientOriginalName(),
                    'mime'           => $file->getClientMimeType(),
                    'size'           => $file->getSize(),
                ]);
            }
        });
        } catch (\Throwable $exception) {
            $this->deleteStoredPaths($storedPaths);
            throw $exception;
        }

        return back()->with('success', 'Observación agregada correctamente.');
    }

    public function lookupClient(string $identification)
    {
        $client = Client::query()
            ->where('identification', $identification)
            ->first();

        if (! $client) {
            return response()->json(null);
        }

        return response()->json($this->clientProfiles->serialize($client));
    }

    public function lookupAgencyCommission(LookupAgencyCommissionRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(
            $this->opportunityService->lookupAgencyCommission(
                (int) $data['insurer_id'],
                (int) $data['ramo_id'],
                $data['opportunity_type_id'] ?? null
            )
        );
    }

    public function showFile(Request $request, CrmOpportunityFile $file): StreamedResponse
    {
        $this->authorizeOpportunity($request, $file->opportunity);

        $disk = Storage::disk($file->disk);
        abort_unless($disk->exists($file->path), 404);

        if ($request->boolean('inline')) {
            $mime = $file->mime ?: $disk->mimeType($file->path);

            abort_unless(
                $mime === 'application/pdf' || str_starts_with((string) $mime, 'image/'),
                415,
                'El archivo no admite vista previa.'
            );

            return $disk->response(
                $file->path,
                $file->original_name ?: basename($file->path),
                [
                    'Content-Type'           => $mime,
                    'X-Content-Type-Options' => 'nosniff',
                ]
            );
        }

        return $disk->download($file->path, $file->original_name ?: basename($file->path));
    }

    private function validateOpportunity(Request $request, ?CrmOpportunity $opportunity = null): array
    {
        if ($request->has('campaign_name')) {
            $request->merge(['campaign_name' => trim((string) $request->input('campaign_name'))]);
        }

        $status = CrmOpportunityStatus::query()->find($request->integer('status_id'));
        $requiredFields = $status ? config("crm.status_requirements.{$status->slug}", []) : [];
        $documentRequirements = $this->opportunityDocumentService->statusDefinition($status?->slug);
        $visibleDocumentTypes = $this->opportunityDocumentService->visibleTypes($status?->slug);
        $documentTypes = config('crm.documents.types', []);
        $conditionalFields = config('crm.conditional_fields', []);
        $isCampaignCategory = $this->isCampaignCategory($request->integer('business_category_id'));
        $conditionalContext = [
            'ramo_id'              => $request->integer('ramo_id'),
            'status_id'            => $request->integer('status_id'),
            'business_category_id' => $request->integer('business_category_id'),
            'opportunity_type_id'  => $request->integer('opportunity_type_id'),
        ];
        $usesApplicationNumber = $this->conditionalFieldApplies('application_number', $conditionalContext);
        $applicationNumberConfig = config('crm.conditional_fields.application_number', []);

        $rules = [
            'registered_at'              => ['required', 'date', 'before_or_equal:today'],
            'client_identification_type' => ['required', Rule::in(array_keys(config('crm.identification_types', [])))],
            'client_identification'      => ['required', 'string', 'max:30'],
            'client_name'                => ['required', 'string', 'max:255'],
            'client_phone'               => ['required', 'string', 'max:30'],
            'client_email'               => ['nullable', 'email', 'max:255'],
            'opportunity_type_id'        => ['required', 'exists:crm_opportunity_types,id'],
            'opportunity_movement_id'    => ['required', 'exists:crm_opportunity_movements,id'],
            'business_category_id'       => ['required', 'exists:crm_business_categories,id'],
            'campaign_name'              => $isCampaignCategory
                ? ['required', 'string', 'max:255']
                : ['nullable', 'string', 'max:255'],
            'ramo_id'                    => ['required', 'exists:ramos,id'],
            'insurer_id'                 => ['required', 'exists:proveedores,id'],
            'insured_name'               => ['nullable', 'string', 'max:255'],
            'expected_close_date'        => ['nullable', 'date'],
            'payment_method_id'          => ['required', 'exists:crm_payment_methods,id'],
            'status_id'                  => ['required', 'exists:crm_opportunity_statuses,id'],
            'lost_reason'                => ['nullable', 'string', 'max:5000'],
            'valid_from'                 => ['nullable', 'date'],
            'valid_to'                   => ['nullable', 'date', 'after_or_equal:valid_from'],
            'client_payment_date'        => ['nullable', 'date'],
            'accounting_document_type'   => ['nullable', Rule::in(array_keys(config('crm.accounting_document_types', [])))],
            'accounting_document_number' => ['nullable', 'string', 'regex:/^\d{3}-\d{3}-\d{9}$/'],
            'policy_issued_at'           => ['nullable', 'date'],
            'policy_number'              => ['nullable', 'string', 'max:255'],
            'endorsement_number'         => ['nullable', 'string', 'max:255'],
            'application_number'         => $usesApplicationNumber
                ? ['nullable', 'string', 'max:'.(int) ($applicationNumberConfig['max_length'] ?? 255)]
                : ['prohibited'],
            'actual_completed_at'   => ['nullable', 'date'],
            'net_premium'           => ['required', 'numeric', 'min:-9999999999.99', 'max:9999999999.99'],
            'commission_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'gross_premium'         => ['required', 'numeric', 'min:-9999999999.99', 'max:9999999999.99'],
        ];

        foreach ($requiredFields as $field) {
            if (isset($conditionalFields[$field])
                && ! $this->conditionalFieldApplies($field, $conditionalContext)) {
                continue;
            }

            $rules[$field] = array_values(array_filter($rules[$field] ?? ['string'], fn ($rule) => $rule !== 'nullable'));
            array_unshift($rules[$field], 'required');
        }

        $rules['documents'] = $visibleDocumentTypes === []
            ? ['prohibited']
            : ['nullable', 'array:'.implode(',', $visibleDocumentTypes)];
        $attributes = [];

        foreach ($visibleDocumentTypes as $documentType) {
            $typeConfig = $documentTypes[$documentType];
            $isRequired = in_array($documentType, $documentRequirements['required'], true)
                && ! $this->opportunityDocumentService->hasCurrentDocument($opportunity, $documentType);
            $rules["documents.{$documentType}"] = [
                $isRequired ? 'required' : 'nullable',
                'array',
                'min:'.($isRequired ? 1 : 0),
                'max:'.(int) ($typeConfig['max_files'] ?? 1),
            ];
            $rules["documents.{$documentType}.*"] = [
                'file',
                'max:'.(int) ($typeConfig['max_kb'] ?? 2048),
                'mimes:'.implode(',', $typeConfig['mimes'] ?? []),
            ];
            $attributes["documents.{$documentType}"] = $typeConfig['label'] ?? $documentType;
            $attributes["documents.{$documentType}.*"] = $typeConfig['label'] ?? $documentType;
        }

        $rules = array_merge(ClientProfileRules::rules('client_'), $rules);

        $validator = Validator::make($request->all(), $rules, [
            'registered_at.before_or_equal'    => 'La fecha de registro no puede ser posterior a hoy.',
            'campaign_name.required'           => 'El nombre de campaña es obligatorio para la categoría seleccionada.',
            'accounting_document_number.regex' => 'El número de documento debe tener el formato 001-001-000000000.',
            'documents.required'               => 'Debe cargar los documentos obligatorios para el estado seleccionado.',
            'documents.*.required'             => 'Debe cargar :attribute para el estado seleccionado.',
            'documents.*.*.mimes'              => ':attribute tiene un formato no permitido.',
            'documents.*.*.max'                => ':attribute supera el tamaño máximo permitido.',
        ], $attributes);

        $validator->after(function (\Illuminate\Validation\Validator $validator) use ($request): void {
            ClientProfileRules::after($validator, $request->all(), 'client_');
        });

        return $validator->validate();
    }

    private function deleteStoredPaths(array $storedPaths): void
    {
        foreach ($storedPaths as $storedPath) {
            Storage::disk($storedPath['disk'])->delete($storedPath['path']);
        }
    }

    private function uploadedDocuments(Request $request): array
    {
        return collect($request->file('documents', []))
            ->map(fn ($files) => is_array($files) ? array_values($files) : [$files])
            ->filter(fn (array $files) => $files !== [])
            ->all();
    }

    private function auditedChanges(CrmOpportunity $opportunity, array $payload): array
    {
        return collect(config('crm.audit.fields', []))
            ->map(function (array $definition, string $field) use ($opportunity, $payload) {
                if (! array_key_exists($field, $payload)) {
                    return null;
                }

                $oldValue = $this->formatAuditValue($opportunity->getRawOriginal($field), $definition);
                $newValue = $this->formatAuditValue($payload[$field], $definition);

                if ($oldValue === $newValue) {
                    return null;
                }

                return [
                    'field' => $field,
                    'label' => $definition['label'] ?? $field,
                    'type'  => $definition['type'] ?? 'text',
                    'old'   => $oldValue,
                    'new'   => $newValue,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    private function formatAuditValue(mixed $value, array $definition): mixed
    {
        if (in_array($definition['type'] ?? null, ['percentage', 'currency', 'decimal'], true)) {
            return number_format((float) $value, (int) ($definition['decimals'] ?? 2), '.', '');
        }

        return $value;
    }

    private function updateLogBody(bool $statusChanged, array $changes, array $uploads): string
    {
        $parts = [];

        if ($statusChanged) {
            $parts[] = 'Estado actualizado';
        }

        if ($changes !== []) {
            $parts[] = 'Campos actualizados: '.implode(', ', array_column($changes, 'label'));
        }

        if ($uploads !== []) {
            $parts[] = 'Archivos subidos: '.implode(', ', array_map(
                fn (string $type) => config("crm.documents.types.{$type}.label", $type),
                array_keys($uploads)
            ));
        }

        return implode('. ', $parts);
    }

    private function payload(Request $request, array $data, Client $client): array
    {
        $netPremium = round((float) $data['net_premium'], 2);
        $commissionPercentage = round((float) $data['commission_percentage'], 4);

        return [
            'registered_at'              => $data['registered_at'],
            'executive_id'               => $request->user()->id,
            'regional_id'                => $request->user()->regionalId,
            'client_id'                  => $client->id,
            'client_name'                => $this->clientProfiles->displayName($client),
            'client_identification'      => $data['client_identification'],
            'client_identification_type' => $data['client_identification_type'],
            'client_phone'               => $data['client_phone'],
            'client_email'               => $data['client_email'] ?? null,
            'opportunity_type_id'        => $data['opportunity_type_id'],
            'opportunity_movement_id'    => $data['opportunity_movement_id'],
            'business_category_id'       => $data['business_category_id'],
            'campaign_name'              => $this->isCampaignCategory((int) $data['business_category_id'])
                ? trim((string) ($data['campaign_name'] ?? ''))
                : null,
            'ramo_id'                    => $data['ramo_id'],
            'insurer_id'                 => $data['insurer_id'],
            'insured_name'               => $data['insured_name'] ?: $this->clientProfiles->displayName($client),
            'expected_close_date'        => $data['expected_close_date'] ?? null,
            'payment_method_id'          => $data['payment_method_id'],
            'lost_reason'                => $data['lost_reason'] ?? null,
            'valid_from'                 => $data['valid_from'] ?? null,
            'valid_to'                   => $data['valid_to'] ?? null,
            'client_payment_date'        => $data['client_payment_date'] ?? null,
            'accounting_document_type'   => $data['accounting_document_type'] ?? null,
            'accounting_document_number' => $data['accounting_document_number'] ?? null,
            'policy_issued_at'           => $data['policy_issued_at'] ?? null,
            'policy_number'              => $data['policy_number'] ?? null,
            'endorsement_number'         => $data['endorsement_number'] ?? null,
            'application_number'         => $this->conditionalFieldApplies('application_number', [
                'ramo_id'              => (int) $data['ramo_id'],
                'status_id'            => (int) $data['status_id'],
                'business_category_id' => (int) $data['business_category_id'],
                'opportunity_type_id'  => (int) $data['opportunity_type_id'],
            ])
                ? ($data['application_number'] ?? null)
                : null,
            'actual_completed_at'   => $data['actual_completed_at'] ?? null,
            'net_premium'           => $netPremium,
            'commission_percentage' => $commissionPercentage,
            'gross_premium'         => round((float) $data['gross_premium'], 2),
            'calculated_commission' => $this->opportunityService->agencyCommission($netPremium, $commissionPercentage),
        ];
    }

    private function resolveClient(array $data): Client
    {
        return $this->clientProfiles->upsertFromOpportunity($data);
    }

    private function serializeOpportunity(CrmOpportunity $opportunity): array
    {
        return [
            ...$this->serializeOpportunitySummary($opportunity),
            'movement'              => $opportunity->movement?->only(['id', 'name', 'slug']),
            'payment_method'        => $opportunity->paymentMethod?->only(['id', 'name', 'slug']),
            'payment_document_file' => $opportunity->paymentDocumentFile
                ? $this->serializeFile($opportunity->paymentDocumentFile)
                : null,
            'document_files' => $opportunity->files
                ->whereNotNull('document_type')
                ->groupBy('document_type')
                ->map(fn (Collection $files) => $files->map(fn (CrmOpportunityFile $file) => $this->serializeFile($file))->values())
                ->all(),
            'files' => $opportunity->files->map(fn (CrmOpportunityFile $file) => $this->serializeFile($file))->values(),
            'client_profile' => $opportunity->client
                ? $this->clientProfiles->serialize($opportunity->client)
                : null,
            'logs'  => $opportunity->relationLoaded('logs') ? $opportunity->logs->map(fn (CrmOpportunityLog $log) => [
                'id'          => $log->id,
                'type'        => $log->type,
                'body'        => $log->body,
                'metadata'    => $log->metadata,
                'created_at'  => $log->created_at?->toDateTimeString(),
                'user'        => $log->user?->only(['id', 'name']),
                'from_status' => $log->fromStatus?->only(['id', 'name', 'slug']),
                'to_status'   => $log->toStatus?->only(['id', 'name', 'slug']),
                'files'       => $log->files->map(fn (CrmOpportunityFile $file) => $this->serializeFile($file))->values(),
            ])->values() : collect(),
        ];
    }

    private function serializeOpportunitySummary(CrmOpportunity $opportunity): array
    {
        return [
            ...$opportunity->attributesToArray(),
            'code'              => $opportunity->displayCode(),
            'type'              => $opportunity->type?->only(['id', 'name', 'slug']),
            'status'            => $opportunity->status?->only(['id', 'name', 'slug']),
            'business_category' => $opportunity->businessCategory?->only(['id', 'name', 'slug']),
            'ramo'              => $opportunity->ramo?->only(['id', 'name', 'slug']),
            'insurer'           => $opportunity->insurer?->only(['id', 'name']),
            'executive'         => $opportunity->executive?->only(['id', 'name']),
            'urgency_alert'     => $this->opportunityService->urgencyAlert($opportunity),
        ];
    }

    private function serializeFile(CrmOpportunityFile $file): array
    {
        $downloadUrl = route('crm.opportunities.files.show', $file);
        $isPreviewable = $file->mime === 'application/pdf'
            || str_starts_with((string) $file->mime, 'image/');

        return [
            'id'             => $file->id,
            'original_name'  => $file->original_name,
            'mime'           => $file->mime,
            'size'           => $file->size,
            'document_type'  => $file->document_type,
            'document_label' => $file->document_type
                ? config("crm.documents.types.{$file->document_type}.label", $file->document_type)
                : null,
            'is_current'   => $file->is_current,
            'url'          => $downloadUrl,
            'download_url' => $downloadUrl,
            'preview_url'  => $isPreviewable
                ? route('crm.opportunities.files.show', [
                    'file'   => $file,
                    'inline' => 1,
                ])
                : null,
        ];
    }

    private function catalogs(bool $carteraOnly = false): array
    {
        $ordered = fn ($class, ?array $slugs = null) => $class::query()
            ->where('is_active', true)
            ->when($slugs !== null, fn (Builder $query) => $query->whereIn('slug', $slugs))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);
        $businessCategories = CrmBusinessCategory::query()
            ->where('is_active', true)
            ->where('is_group', false)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'parent_id']);
        $businessCategoryGroups = CrmBusinessCategory::query()
            ->groups()
            ->where('is_active', true)
            ->with(['children' => fn ($query) => $query->where('is_active', true)->where('is_group', false)->select(['id', 'name', 'slug', 'parent_id'])])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'parent_id']);

        return [
            'types'              => $ordered(CrmOpportunityType::class),
            'movements'          => $ordered(CrmOpportunityMovement::class),
            'statuses'            => $ordered(CrmOpportunityStatus::class, $carteraOnly ? $this->carteraStatusSlugs() : null),
            'businessCategories' => $businessCategories,
            'businessCategoryGroups' => $businessCategoryGroups,
            'paymentMethods'     => $ordered(CrmPaymentMethod::class),
            'ramos'              => Ramo::query()->orderBy('name')->get(['id', 'name', 'slug']),
            'insurers'           => Proveedor::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function usersWithOpportunities(): Collection
    {
        return User::query()
            ->whereIn('id', function ($query) {
                $query->select('executive_id')
                    ->from('crm_opportunities')
                    ->whereNotNull('executive_id');
            })
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => $user->only(['id', 'name']));
    }

    private function applySorting(Builder $query, string $sort, string $direction): void
    {
        if ($sort === 'urgency_level') {
            $this->opportunityService->applyUrgencySorting($query, $direction);

            return;
        }

        $column = match ($sort) {
            'executive_id' => User::query()
                ->select('name')
                ->whereColumn('users.id', 'crm_opportunities.executive_id')
                ->limit(1),
            'opportunity_type_id' => CrmOpportunityType::query()
                ->select('name')
                ->whereColumn('crm_opportunity_types.id', 'crm_opportunities.opportunity_type_id')
                ->limit(1),
            'business_category_id' => CrmBusinessCategory::query()
                ->select('name')
                ->whereColumn('crm_business_categories.id', 'crm_opportunities.business_category_id')
                ->limit(1),
            'ramo_id' => Ramo::query()
                ->select('name')
                ->whereColumn('ramos.id', 'crm_opportunities.ramo_id')
                ->limit(1),
            'insurer_id' => Proveedor::query()
                ->select('name')
                ->whereColumn('proveedores.id', 'crm_opportunities.insurer_id')
                ->limit(1),
            'status_id' => CrmOpportunityStatus::query()
                ->select('name')
                ->whereColumn('crm_opportunity_statuses.id', 'crm_opportunities.status_id')
                ->limit(1),
            default => "crm_opportunities.{$sort}",
        };

        $query->orderBy($column, $direction);

        if ($sort !== 'id') {
            $query->orderBy('crm_opportunities.id', 'desc');
        }
    }

    private function listFilters(Request $request, bool $canManageAll): array
    {
        $validatedDates = $request->validate([
            'start_date'     => ['nullable', 'date_format:Y-m-d'],
            'end_date'       => ['nullable', 'date_format:Y-m-d'],
            'completed_from' => ['nullable', 'date_format:Y-m-d'],
            'completed_to'   => ['nullable', 'date_format:Y-m-d'],
        ]);
        $startDate = $request->filled('start_date') ? $validatedDates['start_date'] : null;
        $endDate = $request->filled('end_date') ? $validatedDates['end_date'] : null;
        $completedFrom = $request->filled('completed_from') ? $validatedDates['completed_from'] : null;
        $completedTo = $request->filled('completed_to') ? $validatedDates['completed_to'] : null;

        if ($startDate && $endDate && $endDate < $startDate) {
            throw ValidationException::withMessages([
                'end_date' => 'La fecha fin debe ser posterior o igual a la fecha inicio.',
            ]);
        }

        if ($completedFrom && $completedTo && $completedTo < $completedFrom) {
            throw ValidationException::withMessages([
                'completed_to' => 'La fecha fin de cierre debe ser posterior o igual a la fecha inicio.',
            ]);
        }

        $requestedSort = (string) $request->input('sort_by', $request->input('sort', 'id'));
        $requestedSort = [
            'executive' => 'executive_id',
            'type'      => 'opportunity_type_id',
            'ramo'      => 'ramo_id',
            'insurer'   => 'insurer_id',
            'status'    => 'status_id',
        ][$requestedSort] ?? $requestedSort;
        $sortBy = in_array($requestedSort, self::SORTABLE_COLUMNS, true) ? $requestedSort : 'id';
        $requestedDirection = strtolower((string) $request->input(
            'sort_direction',
            $request->input('direction', 'desc')
        ));
        $sortDirection = in_array($requestedDirection, ['asc', 'desc'], true) ? $requestedDirection : 'desc';
        $perPage = $request->integer('per_page', self::PER_PAGE_OPTIONS[0]);

        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::PER_PAGE_OPTIONS[0];
        }

        return [
            'search'                => trim((string) $request->input('search', $request->input('q', ''))),
            'id'                    => trim((string) $request->input('id', '')),
            'client_name'           => trim((string) $request->input('client_name', '')),
            'executive_id'          => $canManageAll ? $this->intArrayFilter($request->input('executive_id')) : null,
            'ramo_id'               => $this->intArrayFilter($request->input('ramo_id')),
            'insurer_id'            => $this->intArrayFilter($request->input('insurer_id')),
            'status_id'             => $this->intArrayFilter($request->input('status_id')),
            'business_category_id'  => $this->intArrayFilter($request->input('business_category_id')),
            'opportunity_type_id'   => $this->intArrayFilter($request->input('opportunity_type_id')),
            'start_date'            => $startDate,
            'end_date'              => $endDate,
            'net_premium'           => trim((string) $request->input('net_premium', '')),
            'calculated_commission' => trim((string) $request->input('calculated_commission', '')),
            'gross_premium'         => trim((string) $request->input('gross_premium', '')),
            'completed_from'        => $completedFrom,
            'completed_to'          => $completedTo,
            'urgency_level'         => $this->stringArrayFilter(
                $request->input('urgency_level'),
                collect(config('crm.dashboard.alerts.levels', []))
                    ->pluck('slug_tag')
                    ->filter()
                    ->values()
                    ->all()
            ),
            'sort_by'        => $sortBy,
            'sort_direction' => $sortDirection,
            'per_page'       => $perPage,
        ];
    }

    private function listQuery(Request $request): array
    {
        return $this->normalizedListQuery($request, $this->canManageAll($request));
    }

    private function normalizedListQuery(Request $request, bool $canManageAll): array
    {
        $filters = $this->listFilters($request, $canManageAll);
        $query = collect($filters)
            ->reject(fn ($value) => $value === null || $value === '')
            ->map(fn ($value) => is_array($value) ? implode(',', $value) : $value)
            ->all();

        $page = filter_var($request->query('page'), FILTER_VALIDATE_INT);
        if ($page !== false && $page > 0) {
            $query['page'] = $page;
        }

        return $query;
    }

    private function returnListQuery(Request $request, ?bool $canManageAll = null): array
    {
        $returnQuery = $request->input('_return_query', []);

        if (! is_array($returnQuery)) {
            return [];
        }

        $returnRequest = $request->duplicate($returnQuery, []);
        $returnRequest->setMethod('GET');

        return $this->normalizedListQuery(
            $returnRequest,
            $canManageAll ?? $this->canManageAll($request)
        );
    }

    private function intArrayFilter(mixed $value): ?array
    {
        $items = $this->stringArrayFilter($value);
        if ($items === null) {
            return null;
        }

        $ids = array_values(array_unique(array_filter(array_map(
            fn (string $item) => filter_var($item, FILTER_VALIDATE_INT),
            $items
        ), fn ($id) => $id !== false && $id > 0)));

        return $ids !== [] ? $ids : null;
    }

    private function stringArrayFilter(mixed $value, ?array $allowed = null): ?array
    {
        if (is_array($value)) {
            $items = $value;
        } elseif ($value !== null && $value !== '') {
            $items = explode(',', (string) $value);
        } else {
            return null;
        }

        $items = array_values(array_unique(array_filter(array_map(
            fn ($item) => trim((string) $item),
            $items
        ), fn (string $item) => $item !== '')));

        if ($allowed !== null) {
            $items = array_values(array_intersect($items, $allowed));
        }

        return $items !== [] ? $items : null;
    }

    private function formProps(): array
    {
        return [
            'catalogs'                => [
                ...$this->catalogs(),
                ...$this->clientProfiles->locationCatalogs(),
            ],
            'statusRequirements'      => config('crm.status_requirements', []),
            'accountingDocumentTypes' => config('crm.accounting_document_types', []),
            'identificationTypes'     => config('crm.identification_types', []),
            'documentConfig'          => config('crm.documents', []),
            'campaignCategorySlug'    => config('crm.campaign_business_category_slug', 'campania-ba'),
            'conditionalFields'       => config('crm.conditional_fields', []),
            'currentDate'             => now()->toDateString(),
        ];
    }

    private function isCampaignCategory(?int $categoryId): bool
    {
        if (! $categoryId) {
            return false;
        }

        return CrmBusinessCategory::query()
            ->whereKey($categoryId)
            ->where('slug', config('crm.campaign_business_category_slug', 'campania-ba'))
            ->exists();
    }

    private function conditionalFieldApplies(string $field, array $context): bool
    {
        $definition = config("crm.conditional_fields.{$field}");

        if (! is_array($definition)) {
            return false;
        }

        $conditions = $definition['visible_when'] ?? [];
        $catalogs = [
            'ramo_slugs'              => [Ramo::class, 'ramo_id'],
            'status_slugs'            => [CrmOpportunityStatus::class, 'status_id'],
            'business_category_slugs' => [CrmBusinessCategory::class, 'business_category_id'],
            'opportunity_type_slugs'  => [CrmOpportunityType::class, 'opportunity_type_id'],
        ];

        foreach ($catalogs as $condition => [$model, $contextKey]) {
            $allowedSlugs = array_values($conditions[$condition] ?? []);

            if ($allowedSlugs === []) {
                continue;
            }

            $id = (int) ($context[$contextKey] ?? 0);

            if (! $id || ! $model::query()->whereKey($id)->whereIn('slug', $allowedSlugs)->exists()) {
                return false;
            }
        }

        return true;
    }

    private function canManageAll(Request $request): bool
    {
        return $request->user()?->can('crm.auditor') || $request->user()?->can('crm.admin') || $request->user()?->hasRole('SuperAdmin');
    }

    private function canViewCartera(Request $request): bool
    {
        return (bool) $request->user()?->can(
            config('crm.access.cartera.permission', 'crm.status.cartera')
        );
    }

    private function carteraStatusSlugs(): array
    {
        return array_values(array_filter(
            config('crm.access.cartera.status_slugs', []),
            static fn ($slug) => is_string($slug) && $slug !== ''
        ));
    }

    private function opportunityHasCarteraStatus(CrmOpportunity $opportunity): bool
    {
        return $opportunity->status()
            ->whereIn('slug', $this->carteraStatusSlugs())
            ->exists();
    }

    private function authorizeOpportunity(Request $request, CrmOpportunity $opportunity): void
    {
        if ($this->canManageAll($request)) {
            return;
        }

        if ($this->canViewCartera($request) && $this->opportunityHasCarteraStatus($opportunity)) {
            return;
        }

        if ($this->canViewCartera($request)) {
            abort(403);
        }

        if ((int) $opportunity->executive_id === (int) $request->user()->id) {
            return;
        }
        abort(403);
    }

    private function becameFinalizado(int|string|null $oldStatusId, int $newStatusId): bool
    {
        if ($this->statusIdIsFinalizado($oldStatusId)) {
            return false;
        }

        return $this->statusIdIsFinalizado($newStatusId);
    }

    private function statusIdIsFinalizado(int|string|null $statusId): bool
    {
        if ($statusId === null || (int) $statusId === 0) {
            return false;
        }

        return CrmOpportunityStatus::query()
            ->whereKey((int) $statusId)
            ->where('slug', 'finalizado')
            ->exists();
    }

    private function dispatchOpportunityFinalizedAfterCommit(?int $opportunityId): void
    {
        if ($opportunityId === null) {
            return;
        }

        event(new OpportunityFinalized($opportunityId));
    }
}
