<?php

namespace App\Http\Controllers;

use App\Exports\CasesExport;
use App\Http\Requests\StoreCaseFollowUpRequest;
use App\Http\Requests\UpdateCaseVehicleRequest;
use App\Models\CaseGenericDetail;
use App\Models\CaseLog;
use App\Models\CaseLogAttachment;
use App\Models\CaseModel;
use App\Models\CaseStatus;
use App\Models\Client;
use App\Models\City;
use App\Models\FollowUpAction;
use App\Models\PreNotification;
use App\Models\Proveedor;
use App\Models\Ramo;
use App\Models\RamoType;
use App\Enums\PersonKind;
use App\Models\User;
use App\Services\CaseDashboardKpiService;
use App\Services\ClientDisplayNameService;
use App\Services\ClientProfileService;
use App\Support\ClientProfileRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class CaseController extends Controller
{
    public function index(Request $request)
    {
        // null / ''  => todos los ramos
        $ramoSlug = $request->string('ramo')->toString() ?: null;
        $search = $request->string('s')->toString();
        $statusId = $request->integer('case_status_id');
        $statusGroup = $request->string('status_group')->toString() ?: null;

        // 🔹 Filtros de fechas
        $from = $request->filled('from') ? $request->date('from') : null;
        $to = $request->filled('to') ? $request->date('to') : null;

        // Defaults: inicio = primer día del mes, fin = hoy
        $today = now()->endOfDay();
        $startOfMonth = now()->startOfMonth();

        if (! $from && ! $to) {
            $from = $startOfMonth;
            $to = $today;
        } elseif ($from && ! $to) {
            $to = $today;
        } elseif (! $from && $to) {
            $from = $startOfMonth;
        }

        $q = CaseModel::query()
            ->with([
                'status:id,name,slug,is_final',
                'ramoRef:id,name,slug',
                'ramoType:id,ramo_id,name',
                'client:id,name,phone,email',
                'preNotification:id,occurred_at',
            ])
            ->select(
                'id',
                'ramo_id',
                'ramo_type_id',
                'case_status_id',
                'client_id',
                'assigned_to',
                'taken_at',
                'pre_notification_id',
                'liquidated_at',
                'value_pay',
                'payed_at',
                'created_at'
            )
            // 🔹 Filtro por fechas (created_at)
            ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to))
            // 🔹 solo filtramos por ramo si viene uno
            ->when($ramoSlug, function ($query) use ($ramoSlug) {
                $query->whereHas('ramoRef', function ($w) use ($ramoSlug) {
                    $w->where('slug', $ramoSlug);
                });
            })
            ->when($statusId, fn ($query) => $query->where('case_status_id', $statusId))
            ->when($search, function ($query) use ($search) {
                $query->where(function ($w) use ($search) {
                    $w->where('id', $search)
                    ->orWhereHas('status', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('slug', 'like', "%{$search}%");
                    })
                    ->orWhereHas('client', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                });
            });

        $this->applyCaseListStatusGroupFilter($q, $statusGroup);

        $q->latest('created_at');

        $ramos = Ramo::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $statusOptions = CaseStatus::query()
            ->orderBy('order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return Inertia::render('Cases/Index', [
            'items'   => $q->paginate(15)->withQueryString(),
            'filters' => [
                's'              => $search,
                'ramo'           => $ramoSlug,
                'from'           => $from?->toDateString(),
                'to'             => $to?->toDateString(),
                'case_status_id' => $statusId,
                'status_group'   => $statusGroup,
            ],
            'ramos' => $ramos,
            'statusOptions' => $statusOptions,
        ]);
    }

    public function create(Request $request)
    {
        $caseStatuses = CaseStatus::query()
            ->orderBy('order')
            ->get(['id', 'name', 'slug', 'is_final']);

        $defaultStatusId = optional(
            $caseStatuses->firstWhere('slug', 'open')
                ?? $caseStatuses->first()
        )->id;

        $ramos = Ramo::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'documents']);

        $ramoTypes = RamoType::query()
            ->orderBy('name')
            ->get(['id', 'ramo_id', 'name']);

        $providers = Proveedor::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        // 🔹 Catálogo de ciudades (select)
        $cities = City::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        // Pre-notificación (opcional)
        $preNotification = null;
        $preId = $request->input('pre_notification_id');

        if ($preId) {
            $pre = PreNotification::with('user')->findOrFail($preId);

            $preNotification = [
                'id'          => $pre->id,
                'occurred_at' => $pre->occurred_at,
                'location'    => $pre->location,
                'description' => $pre->description,
                'status'      => $pre->status,
                'city_id'     => $pre->city_id, // ✅ nuevo
                'user'        => $pre->user ? [
                    'id'             => $pre->user->id,
                    'name'           => $pre->user->name,
                    'email'          => $pre->user->email,
                    'phone'          => $pre->user->phone,
                    'identificacion' => $pre->user->identificacion,
                ] : null,
            ];
        }

        // Ramo por defecto:
        $requestedRamoId = $request->input('ramo_id');
        $defaultRamo = null;

        if ($requestedRamoId) {
            $defaultRamo = $ramos->firstWhere('id', (int) $requestedRamoId);
        }

        if (! $defaultRamo) {
            $defaultRamo = $ramos->first();
        }

        // 🔹 City por defecto: si viene de pre-notificación, usar esa; si no, null
        $defaultCityId = $preNotification['city_id'] ?? null;

        return Inertia::render('Cases/Create', [
            'caseStatuses'    => $caseStatuses,
            'defaultStatusId' => $defaultStatusId,
            'ramos'           => $ramos,
            'ramoTypes'       => $ramoTypes,
            'providers'       => $providers,
            'cities'          => $cities,        // ✅ nuevo
            'defaultCityId'   => $defaultCityId, // ✅ nuevo
            'preNotification' => $preNotification,
            'defaultRamoId'   => $defaultRamo?->id,
            'identificationTypes' => config('crm.identification_types', []),
        ]);
    }

    public function lookupClient(string $identification)
    {
        $client = Client::query()
            ->where('identification', $identification)
            ->first();

        if (! $client) {
            return response()->json(null);
        }

        return response()->json(app(ClientProfileService::class)->serialize($client));
    }

    public function store(Request $request)
    {
        $profileRules = ClientProfileRules::rules();

        // 1) Validar todo lo que viene del formulario
        $data = $request->validate([
            // Meta del caso
            'ramo_id'             => ['required', 'exists:ramos,id'],
            'ramo_type_id'        => ['nullable', 'exists:ramo_types,id'],
            'branch'              => ['nullable', 'string', 'max:50'],
            'case_status_id'      => ['nullable', 'exists:case_statuses,id'],
            'pre_notification_id' => ['nullable', 'exists:pre_notifications,id'],
            'city_id'             => ['nullable', 'exists:cities,id'],

            // Cliente
            'document'            => ['required', 'string', 'max:20'],
            'name'                => ['required', 'string', 'max:180'],
            'email'               => ['nullable', 'email', 'max:180'],
            'phone'               => ['nullable', 'string', 'max:30'],
            'person_kind'         => ['nullable', Rule::enum(PersonKind::class)],
            'identification_type' => ['nullable', Rule::in(array_keys(config('crm.identification_types', [])))],
            'first_name'          => $profileRules['first_name'],
            'middle_name'         => $profileRules['middle_name'],
            'first_surname'       => $profileRules['first_surname'],
            'second_surname'      => $profileRules['second_surname'],

            // Póliza
            'policy_number' => ['nullable', 'string', 'max:100'],
            'insurer_id'    => ['nullable', 'exists:proveedores,id'],
            'coverage'      => ['nullable', 'string', 'max:150'],
            'claim_number'  => ['nullable', 'string', 'max:100'],

            // Vehículos
            'plate' => ['nullable', 'string', 'max:20'],
            'vin'   => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'year'  => ['nullable', 'string', 'max:4'],
            'color' => ['nullable', 'string', 'max:50'],

            // Bien asegurado genérico
            'insured_asset' => ['nullable', 'string', 'max:180'],

            // Evento
            'incident_at'        => ['nullable', 'date'],
            'incident_place'     => ['nullable', 'string', 'max:255'],
            'damage_description' => ['nullable', 'string'],

            // Correo (si viene, NO obligatorio)
            'send_email' => ['nullable', 'boolean'],
            'email_body' => ['nullable', 'string'],
        ]);

        $ramo = Ramo::findOrFail($data['ramo_id']);

        $status = !empty($data['case_status_id'])
            ? CaseStatus::find($data['case_status_id'])
            : null;

        // Slug de estado textual del caso (para logs)
        $statusSlug = $status->slug ?? 'open';

        $case = null;
        $client = null;

        $sendEmail = $request->boolean('send_email');
        $emailBody = $sendEmail ? $request->input('email_body') : null;

        $createdFrom = 'direct';
        $teamsText = null;

        DB::transaction(function () use (
            $request,
            $data,
            $ramo,
            $status,
            $statusSlug,
            $sendEmail,
            &$emailBody,
            &$case,
            &$client,
            &$createdFrom
        ) {
            /*
            |--------------------------------------------------------------------------
            | 2) Resolver / crear cliente (Client)
            |--------------------------------------------------------------------------
            */
            $client = $this->syncCaseClient($data);

            /*
            |--------------------------------------------------------------------------
            | 3) Resolver / crear PreNotification
            |--------------------------------------------------------------------------
            | - Si viene pre_notification_id: la usamos y marcamos como "converted".
            | - Si NO viene: creamos una nueva "backoffice" en estado "converted".
            */
            $pre = null;

            if (!empty($data['pre_notification_id'])) {
                $pre = PreNotification::find($data['pre_notification_id']);

                if ($pre && $pre->status !== 'converted') {
                    $pre->update(['status' => 'converted']);
                }

                // 🔹 sincronizar ciudad si viene desde el form y la pre no la tenía
                if ($pre && empty($pre->city_id) && !empty($data['city_id'])) {
                    $pre->update(['city_id' => $data['city_id']]);
                }

                $createdFrom = 'from_pre_notification';
            } else {
                $pre = PreNotification::create([
                    'user_id'     => $client->id,
                    'document'    => $data['document'] ?? null,
                    'last_name'   => null,
                    'first_name'  => null,
                    'name'        => $data['name'] ?? null,
                    'email'       => $data['email'] ?? null,
                    'phone'       => $data['phone'] ?? null,
                    'city_id'     => $data['city_id'] ?? null,

                    'occurred_at' => $data['incident_at'] ?? null,
                    'location'    => $data['incident_place'] ?? null,
                    'description' => $data['damage_description'] ?? null,

                    'channel' => 'backoffice',
                    'status'  => 'converted',
                    'consent' => true,
                ]);

                $createdFrom = 'backoffice';
            }

            /*
            |--------------------------------------------------------------------------
            | 4) Crear el Case
            |--------------------------------------------------------------------------
            */
            $case = CaseModel::create([
                'pre_notification_id' => $pre?->id,
                'client_id'           => $client->id,
                'ramo_id'             => $ramo->id,
                'ramo_type_id'        => $data['ramo_type_id'] ?? null,
                'case_status_id'      => $status->id ?? null,
                'city_id'             => $data['city_id'] ?? null,
                'assigned_to'         => $request->user()->id ?? null,
                'taken_at'            => now(),
            ]);

            /*
            |--------------------------------------------------------------------------
            | 5) Crear detalle según ramo (vehicular / genérico)
            |--------------------------------------------------------------------------
            */
            $baseDetail = [
                'policy_number'      => $data['policy_number'] ?? null,
                'insurer_id'         => $data['insurer_id'] ?? null,
                'coverage'           => $data['coverage'] ?? null,
                'claim_number'       => $data['claim_number'] ?? null,
                'incident_at'        => $data['incident_at'] ?? null,
                'incident_place'     => $data['incident_place'] ?? null,
                'damage_description' => $data['damage_description'] ?? null,
            ];

            $isVehicles = in_array(
                strtolower($ramo->slug),
                ['vehiculos', 'vehicles', 'auto', 'vehículo', 'vehiculo'],
                true
            );

            if ($isVehicles) {
                $vehicleData = array_merge($baseDetail, [
                    'plate' => $data['plate'] ?? null,
                    'vin'   => $data['vin'] ?? null,
                    'brand' => $data['brand'] ?? null,
                    'model' => $data['model'] ?? null,
                    'year'  => $data['year'] ?? null,
                    'color' => $data['color'] ?? null,
                ]);

                if (collect($vehicleData)->filter()->isNotEmpty()) {
                    $case->vehicle()->create($vehicleData);
                }
            } else {
                $genericData = array_merge($baseDetail, [
                    'insured_asset' => $data['insured_asset'] ?? null,
                ]);

                if (collect($genericData)->filter()->isNotEmpty()) {
                    CaseGenericDetail::create(array_merge(
                        ['case_id' => $case->id],
                        $genericData
                    ));
                }
            }

            /*
            |--------------------------------------------------------------------------
            | 6) Log inicial del caso
            |--------------------------------------------------------------------------
            */
            CaseLog::create([
                'case_id'        => $case->id,
                'user_id'        => $request->user()->id ?? null,
                'action'         => 'created',
                'case_status_id' => $status->id ?? null,
                'notes'          => [
                    'type'   => 'created',
                    'status' => [
                        'from' => null,
                        'to'   => $statusSlug,
                    ],
                    'meta' => [
                        'ramo'                => $ramo->slug,
                        'created_from'        => $createdFrom,
                        'client_id'           => $client->id,
                        'client_name'         => $client->name,
                        'pre_notification_id' => $pre?->id,
                        'city_id'             => $data['city_id'] ?? null,
                    ],
                ],
            ]);
        });

        if ($case && $client) {
            $case->setRelation('client', $client);
        }

        // 🔹 (A) Enviar correo SOLO si aplica (y nunca debe romper la creación)
        if (
            $sendEmail === true &&
            $case &&
            $client &&
            !empty($client->email) &&
            !empty($emailBody)
        ) {
            $case->loadMissing(['ramoRef', 'ramoType', 'status', 'preNotification', 'vehicle', 'city']);

            try {
                Mail::to($client->email)
                    ->cc('dabad@gestionsegura.com.ec')
                    ->send(new \App\Mail\CaseCreatedNotification($case, $emailBody));
            } catch (\Throwable $e) {
                \Log::error('Error enviando correo de caso creado', [
                    'case_id' => $case->id ?? null,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        // 🔹 (B) Teams: SIEMPRE (independiente de send_email)
        if ($case) {
            $case->loadMissing(['city:id,name']);

            $cityName = $case->city?->name ?? '—';
            $clientName = $client?->name ?? ($data['name'] ?? '—');

            try {
                $response = Http::timeout(10)->post(config('services.teams.webhook_url'), [
                    'text' => "🚨 Alerta SGGS: se creó el siniestro #{$case->id} | Ciudad: {$cityName} | Cliente: {$clientName}",
                ]);

                if (! $response->successful()) {
                    \Log::error('Teams webhook failed', [
                        'case_id' => $case->id,
                        'status'  => $response->status(),
                        'body'    => $response->body(),
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::error('Teams webhook exception', [
                    'case_id' => $case->id,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        return redirect()
            ->route('cases.index')
            ->with('success', 'Caso creado correctamente.');
    }




    protected function resolveCaseClientUser(array $data): User
    {
        $query = User::query();

        if (! empty($data['email'])) {
            $query->where('email', $data['email']);
        }

        if (! empty($data['document'])) {
            $query->orWhere('identificacion', $data['document']);
        }

        $user = $query->first();

        if (! $user) {
            // Crear nuevo
            $user = new User;
            $user->name = $data['name'];
            $user->email = $data['email'] ?? \Str::uuid().'@placeholder.local';
            $user->identificacion = $data['document'];
            $user->phone = $data['phone'] ?? null;
            $user->password = \Hash::make(\Str::random(32));
            $user->save();
        } else {
            // Actualizar datos básicos
            $user->name = $data['name'];
            if (! empty($data['email'])) {
                $user->email = $data['email'];
            }
            if (! empty($data['document'])) {
                $user->identificacion = $data['document'];
            }
            if (! empty($data['phone'])) {
                $user->phone = $data['phone'];
            }
            $user->save();
        }

        return $user;
    }

    public function show(Request $request, CaseModel $case)
    {
        // Carga base (cliente + pre)
        $case->load([
            'client:id,name,email,identification,phone',
            'preNotification:id,occurred_at,location,description,created_at',
            'status:id,name,slug,is_final',
            'ramoRef:id,name,slug',
            'ramoType:id,ramo_id,name',
        ]);

        $logs = $case->logs()
            ->with(['user:id,name', 'attachments', 'caseStatus'])
            ->latest('id')
            ->get()
            ->map(function ($l) {
                return [
                    'id'             => $l->id,
                    'action'         => $l->action,
                    'created_at'     => $l->created_at,
                    'notes'          => $l->notes,
                    'user'           => $l->user?->only(['id', 'name']),
                    'attachments'    => $l->attachments->map->only(['id', 'path', 'original_name', 'mime', 'size']),
                    'case_status_id' => $l->case_status_id,
                    'case_status'    => $l->caseStatus?->only(['id', 'name', 'slug', 'is_final']),
                ];
            });

        $actions = FollowUpAction::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['slug as value', 'name as label']);

        $caseStatuses = CaseStatus::query()
            ->orderBy('order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'is_final']);
        if ($case->ramoRef->slug === 'vehiculos') {
            $case->load(['vehicle.insurer:id,name']);

            return Inertia::render('Case/Vehicles/Show', [
                'case'   => $this->caseHeader($case),
                'client' => $case->client ? [
                    'id'             => $case->client->id,
                    'name'           => $case->client->name,
                    'identificacion' => $case->client->identification ?? $case->client->document,
                    'email'          => $case->client->email,
                    'phone'          => $case->client->phone,
                ] : null,
                'preNotification' => $case->preNotification?->only(['occurred_at', 'location', 'description', 'created_at']),
                'vehicle'         => $case->vehicle ? array_merge(
                    $case->vehicle->toArray(),
                    ['insurer' => $case->vehicle->insurer?->only(['id', 'name'])]
                ) : null,
                'caseStatuses' => $caseStatuses,

                'followUpActions' => $actions,
                'logs'            => $logs,
            ]);
        }

        // Genérico (Hogar, Vida, Salud, Otros)
        $case->load(['generic.insurer:id,name']);

        $actions = FollowUpAction::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['slug as value', 'name as label']);

        return Inertia::render('Case/Generic/Show', [
            'case'   => $this->caseHeader($case),
            'client' => $case->client ? [
                'id'       => $case->client->id,
                'name'     => $case->client->name,
                'document' => $case->client->document ?? $case->client->identification,
                'email'    => $case->client->email,
                'phone'    => $case->client->phone,
            ] : null,

            'followUpActions' => $actions,
            'preNotification' => $case->preNotification?->only(['occurred_at', 'location', 'description', 'created_at']),
            'common'          => $case->generic ? array_merge(
                $case->generic->toArray(),
                ['insurer' => $case->generic->insurer?->only(['id', 'name'])]
            ) : null,
            'logs'            => $logs,
            'followUpActions' => $actions,
            'caseStatuses'    => $caseStatuses,
        ]);
    }

    public function edit(CaseModel $case)
    {
        // Carga base
        $case->load([
            'client:id,name,email,identification,phone',
            'preNotification:id,occurred_at,location,description,created_at,city_id',
            'status:id,name',
            'ramoRef:id,name,slug',
            'city:id,name',
        ]);

        // Catálogo de proveedores (aseguradoras)
        $providers = Proveedor::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        // 🔹 Catálogo de ciudades (para el select)
        $cities = City::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        // Logs para el timeline
        $logs = $this->logsFor($case->id);

        if ($case->ramoRef->slug === 'vehiculos') {
            $case->load(['vehicle']);

            return Inertia::render('Case/Vehicles/Form', [
                'case'                => $this->caseHeader($case),
                'vehicle'             => $case->vehicle,
                'preNotificationData' => $this->preData($case),
                'providers'           => $providers,
                'cities'              => $cities, // ✅ nuevo
                'logs'                => $logs,
            ]);
        }

        // Genérico
        $case->load(['generic']);

        return Inertia::render('Case/Generic/Form', [
            'case'                => $this->caseHeader($case),
            'common'              => $case->generic?->toArray() ?? [],
            'preNotificationData' => $this->preData($case),
            'providers'           => $providers,
            'cities'              => $cities, // ✅ nuevo
            'logs'                => $logs,
        ]);
    }

    public function update(Request $request, CaseModel $case)
    {
        // 🔹 Validación común: ciudad del evento
        $commonCityRules = [
            'city_id' => ['nullable', 'exists:cities,id'],
        ];

        if ($case->ramo === 'vehiculos') {
            /** @var UpdateCaseVehicleRequest $request */
            $data = app(UpdateCaseVehicleRequest::class)->validated();

            // ✅ sumar city_id a lo validado del FormRequest
            $cityData = $request->validate($commonCityRules);

            DB::transaction(function () use ($case, $data, $cityData, $request) {
                // ✅ guardar city_id en cases
                if (array_key_exists('city_id', $cityData)) {
                    $case->city_id = $cityData['city_id'];
                    $case->save();
                }

                $before = optional($case->vehicle)->only(array_keys($data)) ?? [];

                $vehicle = $case->vehicle()->updateOrCreate(
                    ['case_id' => $case->id],
                    $data
                );

                $this->logDiff(
                    $case->id,
                    $before,
                    $vehicle->only(array_keys($data)),
                    $request->user()->id ?? null
                );
            });

            return redirect()->route('cases.show', $case->id)
                ->with('success', 'Caso actualizado correctamente.');
        }

        // Genérico
        $data = $request->validate(array_merge([
            'policy_number'      => ['nullable', 'string', 'max:100'],
            'insurer_id'         => ['nullable', 'exists:proveedores,id'],
            'coverage'           => ['nullable', 'string', 'max:150'],
            'claim_number'       => ['nullable', 'string', 'max:100'],
            'insured_asset'      => ['nullable', 'string', 'max:180'],
            'incident_at'        => ['nullable', 'date'],
            'incident_place'     => ['nullable', 'string', 'max:255'],
            'damage_description' => ['nullable', 'string'],
        ], $commonCityRules));

        DB::transaction(function () use ($case, $data, $request) {
            // ✅ city_id se guarda en cases (no en detalle)
            if (array_key_exists('city_id', $data)) {
                $case->city_id = $data['city_id'];
                $case->save();
            }

            // no pasamos city_id al detalle
            $detailPayload = collect($data)->except(['city_id'])->toArray();

            $before = optional($case->generic)->only(array_keys($detailPayload)) ?? [];

            $detail = CaseGenericDetail::updateOrCreate(
                ['case_id' => $case->id],
                $detailPayload
            );

            $this->logDiff(
                $case->id,
                $before,
                $detail->only(array_keys($detailPayload)),
                $request->user()->id ?? null
            );
        });

        return redirect()->route('cases.show', $case->id)
            ->with('success', 'Datos del caso actualizados.');
    }



    public function storeFollowUp(StoreCaseFollowUpRequest $request, CaseModel $case)
    {
        $userId = $request->user()?->id;
        $now = now();

        $caseStatusId = $request->input('case_status_id');  // viene del select del drawer
        $valuePay = $request->input('value_pay');       // puede venir null
        $liquidatedAt = $request->input('liquidated_at');   // puede venir null (YYYY-MM-DD)

        DB::transaction(function () use ($request, $case, $userId, $now, $caseStatusId, $valuePay, $liquidatedAt) {

            $payload = [
                'description' => $request->string('description')->toString(),
                'actions'     => $request->input('actions', []), // array de slugs o ids
                'at'          => $now->toIso8601String(),
            ];

            // Guardar datos de liquidación en el payload del log (para auditoría)
            if ($valuePay !== null || $liquidatedAt) {
                $payload['liquidation'] = [
                    'value_pay'     => $valuePay,
                    'liquidated_at' => $liquidatedAt,
                ];
            }

            // 1) Crear log de seguimiento
            $log = CaseLog::create([
                'case_id'        => $case->id,
                'user_id'        => $userId,
                'action'         => 'follow_up',
                'case_status_id' => $caseStatusId, // estado del caso en este seguimiento
                'notes'          => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);

            // 2) Adjuntos
            if ($request->hasFile('files')) {
                foreach ($request->file('files') as $f) {
                    $path = $f->store("cases/{$case->id}/logs/{$log->id}", 'public');

                    CaseLogAttachment::create([
                        'case_log_id'   => $log->id,
                        'disk'          => 'public',
                        'path'          => $path,
                        'original_name' => $f->getClientOriginalName(),
                        'mime'          => $f->getClientMimeType(),
                        'size'          => $f->getSize(),
                    ]);
                }
            }

            // 3) Actualizar estado del caso + liquidación
            if ($caseStatusId) {
                $status = CaseStatus::find($caseStatusId);

                if ($status) {
                    $case->case_status_id = $status->id;
                    $statusSlug = Str::lower((string) $status->slug);
                    $isLiquidated = $statusSlug === 'liquidado';
                    $isClosed = $status->is_final || in_array($statusSlug, ['closed', 'cerrado'], true);

                    // Cierre del caso si es final o si quedó liquidado.
                    if ($isClosed) {
                        $case->closed_at = $now;
                    }

                    if ($isLiquidated) {
                        if ($valuePay !== null && $valuePay !== '') {
                            $case->value_pay = $valuePay;
                        }

                        if ($liquidatedAt) {
                            $case->liquidated_at = $liquidatedAt;
                            $case->closed_at = $liquidatedAt;
                        } else {
                            $case->liquidated_at = $now;
                            $case->closed_at = $now;
                        }
                    }

                    $case->save();
                }
            }
        });

        return back()->with('success', 'Seguimiento agregado correctamente.');
    }

    public function kpis(Request $request, CaseDashboardKpiService $caseDashboardKpiService)
    {
        $from = $request->date('fecha_inicio') ?? $request->date('from');
        $to = $request->date('fecha_fin') ?? $request->date('to');
        $ramoId = $request->integer('ramo_id');
        $statusId = $request->integer('case_status_id');

        $dateField = 'cases.created_at';
        $baseCases = $this->buildCaseKpiQuery($from, $to, $ramoId, $statusId);
        $executiveKpis = $caseDashboardKpiService->executiveKpis(clone $baseCases);
        $workflowOverview = $caseDashboardKpiService->workflowOverview(clone $baseCases);
        $liquidatedCaseSql = $this->liquidatedCaseSql();
        $closedCaseSql = $this->closedCaseSql();

        $aggregates = (clone $baseCases)
            ->selectRaw('COUNT(*) as total_cases')
            ->selectRaw("SUM(CASE WHEN {$liquidatedCaseSql} THEN 1 ELSE 0 END) as liquidated_cases")
            ->selectRaw("SUM(CASE WHEN {$closedCaseSql} THEN 1 ELSE 0 END) as closed_cases")
            ->selectRaw("SUM(CASE WHEN {$closedCaseSql} THEN 0 ELSE 1 END) as open_cases")
            ->selectRaw("COALESCE(SUM(CASE WHEN {$liquidatedCaseSql} THEN cases.value_pay ELSE 0 END), 0) as total_liquidated_amount")
            ->selectRaw("AVG(CASE WHEN {$liquidatedCaseSql} THEN cases.value_pay END) as avg_ticket")
            ->selectRaw("AVG(CASE WHEN {$liquidatedCaseSql} THEN DATEDIFF(cases.liquidated_at, cases.created_at) END) as avg_days_to_liquidate")
            ->first();

        $byStatus = (clone $baseCases)
            ->selectRaw('cs.id as id, cs.name as label, COUNT(*) as value')
            ->groupBy('cs.id', 'cs.name')
            ->orderByDesc('value')
            ->get()
            ->map(function ($row) {
                return [
                    'id'    => $row->id,
                    'label' => $row->label ?? 'Sin estado',
                    'value' => (int) $row->value,
                ];
            })
            ->values()
            ->all();

        $byRamo = (clone $baseCases)
            ->leftJoin('ramos as r', 'cases.ramo_id', '=', 'r.id')
            ->selectRaw('r.id as id, r.name as label, COUNT(*) as value')
            ->groupBy('r.id', 'r.name')
            ->orderByDesc('value')
            ->get()
            ->map(function ($row) {
                return [
                    'id'    => $row->id,
                    'label' => $row->label ?? 'Sin ramo',
                    'value' => (int) $row->value,
                ];
            })
            ->values()
            ->all();

        $byMonth = (clone $baseCases)
            ->selectRaw("DATE_FORMAT({$dateField}, '%Y-%m') as ym, COUNT(*) as value")
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->map(function ($row) {
                return [
                    'label' => $row->ym, // ej: 2025-11
                    'value' => (int) $row->value,
                ];
            })
            ->values()
            ->all();

        $preQuery = PreNotification::query();

        if ($from) {
            $preQuery->whereDate('pre_notifications.created_at', '>=', $from);
        }
        if ($to) {
            $preQuery->whereDate('pre_notifications.created_at', '<=', $to);
        }

        if ($ramoId && \Schema::hasColumn('pre_notifications', 'ramo_id')) {
            $preQuery->where('pre_notifications.ramo_id', $ramoId);
        }

        $preTotal = (clone $preQuery)->count();

        $preConverted = CaseModel::query()
            ->whereNotNull('pre_notification_id')
            ->when($from, fn ($q) => $q->whereDate($dateField, '>=', $from))
            ->when($to, fn ($q) => $q->whereDate($dateField, '<=', $to))
            ->when($ramoId, fn ($q) => $q->where('ramo_id', $ramoId))
            ->distinct()
            ->count('pre_notification_id');

        if ($preTotal > 0 && $preConverted > $preTotal) {
            $preConverted = $preTotal;
        }

        $preConversionRate = $preTotal > 0
            ? round(($preConverted * 100) / $preTotal)
            : 0;

        $preVsCases = [
            'pre_total'      => $preTotal,
            'pre_converted'  => $preConverted,
            'conversionRate' => $preConversionRate,
        ];

        $liquidation = [
            'totalLiquidated'    => (float) ($aggregates->total_liquidated_amount ?? 0),
            'avgTicket'          => (float) ($aggregates->avg_ticket ?? 0),
            'avgDaysToLiquidate' => (float) ($aggregates->avg_days_to_liquidate ?? 0),
        ];

        $totals = [
            'totalCases'      => (int) ($aggregates->total_cases ?? 0),
            'openCases'       => (int) ($aggregates->open_cases ?? 0),
            'liquidatedCases' => (int) ($aggregates->liquidated_cases ?? 0),
            'closedCases'     => (int) ($aggregates->closed_cases ?? 0),
        ];

        $ramoOptions = Ramo::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $statusOptions = CaseStatus::query()
            ->select('id', 'name')
            ->orderBy('order')
            ->orderBy('name')
            ->get();

        return Inertia::render('Cases/Kpis/Index', [
            'filters' => [
                'from'           => $from ? $from->toDateString() : null,
                'to'             => $to ? $to->toDateString() : null,
                'fecha_inicio'   => $from ? $from->toDateString() : null,
                'fecha_fin'      => $to ? $to->toDateString() : null,
                'ramo_id'        => $ramoId,
                'case_status_id' => $statusId,
            ],
            'totals' => $totals,
            'executiveKpis' => $executiveKpis,
            'workflowOverview' => $workflowOverview,
            'charts' => [
                'byStatus'    => $byStatus,
                'byRamo'      => $byRamo,
                'byMonth'     => $byMonth,
                'preVsCases'  => $preVsCases,
                'liquidation' => $liquidation,
            ],
            'ramoOptions'   => $ramoOptions,
            'statusOptions' => $statusOptions,
        ]);
    }

    protected function buildCaseKpiQuery(?Carbon $from, ?Carbon $to, ?int $ramoId, ?int $statusId): Builder
    {
        $query = CaseModel::query()
            ->leftJoin('case_statuses as cs', 'cases.case_status_id', '=', 'cs.id');

        return $this->applyCaseKpiFilters($query, $from, $to, $ramoId, $statusId);
    }

    protected function applyCaseKpiFilters(Builder $query, ?Carbon $from, ?Carbon $to, ?int $ramoId, ?int $statusId): Builder
    {
        return $query
            ->when($from, fn (Builder $q) => $q->whereDate('cases.created_at', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('cases.created_at', '<=', $to))
            ->when($ramoId, fn (Builder $q) => $q->where('cases.ramo_id', $ramoId))
            ->when($statusId, fn (Builder $q) => $q->where('cases.case_status_id', $statusId));
    }

    protected function liquidatedCaseSql(): string
    {
        return '(cases.liquidated_at IS NOT NULL AND cases.value_pay IS NOT NULL AND cases.value_pay > 0)';
    }

    protected function closedCaseSql(): string
    {
        $liquidatedCaseSql = $this->liquidatedCaseSql();

        return "({$liquidatedCaseSql} OR cases.closed_at IS NOT NULL OR cs.is_final = 1 OR LOWER(COALESCE(cs.slug, '')) IN ('closed', 'cerrado'))";
    }

    protected function applyCaseListStatusGroupFilter(Builder $query, ?string $statusGroup): Builder
    {
        if (! $statusGroup) {
            return $query;
        }

        $documentadoOrder = $this->documentadoStatusOrder();
        $overdueCutoff = now()->subDays((int) config('cases.workflow.overdue_days', 30))->startOfDay();

        return match ($statusGroup) {
            'closed' => $query->where(function (Builder $q) {
                $this->applyClosedCaseFilter($q);
            }),
            'completed' => $query->where(function (Builder $q) use ($documentadoOrder) {
                $this->applyCompletedCaseFilter($q, $documentadoOrder);
            }),
            'liquidated' => $query->where(function (Builder $q) {
                $q->whereNotNull('liquidated_at')
                    ->whereNotNull('value_pay')
                    ->where('value_pay', '>', 0);
            }),
            'with_followup' => $query->whereHas('caseLogs', function (Builder $q) {
                $q->whereRaw('LOWER(action) = ?', ['follow_up']);
            }),
            'without_followup' => $query->whereDoesntHave('caseLogs', function (Builder $q) {
                $q->whereRaw('LOWER(action) = ?', ['follow_up']);
            }),
            'documented' => $query->whereHas('status', fn (Builder $q) => $q->where('order', '>=', $documentadoOrder)),
            'overdue' => $query
                ->where(function (Builder $q) {
                    $this->applyOpenCaseFilter($q);
                })
                ->whereDate('created_at', '<', $overdueCutoff),
            'in_execution' => $query
                ->where(function (Builder $q) {
                    $this->applyOpenCaseFilter($q);
                })
                ->whereDate('created_at', '>=', $overdueCutoff)
                ->whereHas('status', fn (Builder $q) => $q->where('order', '>=', $documentadoOrder)),
            'pending' => $query
                ->where(function (Builder $q) {
                    $this->applyOpenCaseFilter($q);
                })
                ->whereDate('created_at', '>=', $overdueCutoff)
                ->where(function (Builder $q) use ($documentadoOrder) {
                    $q->whereNull('case_status_id')
                        ->orWhereHas('status', fn (Builder $statusQuery) => $statusQuery->where('order', '<', $documentadoOrder));
                }),
            default => $query,
        };
    }

    protected function applyClosedCaseFilter(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(function (Builder $liquidated) {
                $liquidated->whereNotNull('liquidated_at')
                    ->whereNotNull('value_pay')
                    ->where('value_pay', '>', 0);
            })->orWhereNotNull('closed_at')
                ->orWhereHas('status', function (Builder $statusQuery) {
                    $statusQuery->where('is_final', true)
                        ->orWhereIn('slug', ['closed', 'cerrado']);
                });
        });
    }

    protected function applyCompletedCaseFilter(Builder $query, ?int $documentadoOrder = null): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(function (Builder $liquidated) {
                $liquidated->whereNotNull('liquidated_at')
                    ->whereNotNull('value_pay')
                    ->where('value_pay', '>', 0);
            })->orWhereNotNull('closed_at')
                ->orWhereHas('status', function (Builder $statusQuery) {
                    $statusQuery->whereIn('slug', ['closed', 'cerrado', 'liquidado', 'entregado', 'delivered'])
                        ->orWhereRaw(
                            'LOWER(name) IN (?, ?, ?, ?, ?)',
                            ['closed', 'cerrado', 'liquidado', 'entregado', 'delivered']
                        );
                });
        })->when($documentadoOrder && $documentadoOrder !== PHP_INT_MAX, function (Builder $q) use ($documentadoOrder) {
            $q->whereHas('status', fn (Builder $statusQuery) => $statusQuery->where('order', '>=', $documentadoOrder));
        });
    }

    protected function applyOpenCaseFilter(Builder $query): Builder
    {
        return $query->whereNull('closed_at')
            ->where(function (Builder $liquidated) {
                $liquidated->whereNull('liquidated_at')
                    ->orWhereNull('value_pay')
                    ->orWhere('value_pay', '<=', 0);
            })
            ->whereDoesntHave('status', function (Builder $statusQuery) {
                $statusQuery->where('is_final', true)
                    ->orWhereIn('slug', ['closed', 'cerrado']);
            });
    }

    protected function documentadoStatusOrder(): int
    {
        return (int) (
            CaseStatus::query()
                ->where('slug', 'documentado')
                ->orWhereRaw('LOWER(name) = ?', ['documentado'])
                ->value('order')
            ?? PHP_INT_MAX
        );
    }

    public function export(Request $request)
    {
        // reutiliza la misma lógica de filtros que index():
        // s, ramo, from, to  => arma el query y pásalo al export
        return Excel::download(
            new CasesExport($request->all()),
            'casos_'.now()->format('Ymd_His').'.xlsx'
        );
    }

    protected function caseHeader(CaseModel $case): array
    {
        return [
            'id' => $case->id,

            // Estado actual
            'case_status_id' => $case->case_status_id,
            'status'         => $case->status?->only(['id', 'name', 'slug', 'is_final']),

            // Ramo y tipo de ramo
            'ramo_id'      => $case->ramo_id,
            'ramo_ref'     => $case->ramoRef?->only(['id', 'name,', 'slug']),
            'ramo_type_id' => $case->ramo_type_id,
            'ramo_type'    => $case->ramoType?->only(['id', 'name']),

            // Relaciones claves
            'client_id'           => $case->client_id,
            'pre_notification_id' => $case->pre_notification_id,

            // 🔹 nuevos campos de liquidación:
            'value_pay'     => $case->value_pay,
            'liquidated_at' => $case->liquidated_at,
            // Asignación / gestión
            'assigned_to'   => $case->assigned_to,
            'taken_at'      => $case->taken_at,
            'liquidated_at' => $case->liquidated_at,
            'value_pay'     => $case->value_pay,
            'payed_at'      => $case->payed_at,

            // Metadatos
            'created_at' => $case->created_at,
            'updated_at' => $case->updated_at,
        ];
    }

    private function preData(CaseModel $case): array
    {
        return [
            'occurred_at' => optional($case->preNotification)->occurred_at,
            'location'    => optional($case->preNotification)->location,
            'description' => optional($case->preNotification)->description,
        ];
    }

    private function logsFor(int $caseId)
    {
        return CaseLog::with('user:id,name')
            ->where('case_id', $caseId)
            ->orderBy('id') // mantener orden natural
            ->get(['id', 'action', 'notes', 'created_at', 'user_id'])
            ->map(function ($l) {
                return [
                    'id'         => $l->id,
                    'action'     => $l->action,
                    'created_at' => $l->created_at,
                    'notes'      => $l->notes,
                    'user'       => $l->user ? ['id' => $l->user->id, 'name' => $l->user->name] : null,
                ];
            });
    }

    private function logDiff(int $caseId, array $before, array $after, ?int $userId = null): void
    {
        $changed = [];
        foreach ($after as $k => $v) {
            $prev = $before[$k] ?? null;
            if ($prev != $v) {
                $changed[$k] = ['from' => $prev, 'to' => $v];
            }
        }

        if (! empty($changed)) {
            CaseLog::create([
                'case_id' => $caseId,
                'user_id' => $userId,
                'action'  => 'updated',
                'notes'   => json_encode(['fields' => $changed], JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncCaseClient(array $data): Client
    {
        $profiles = app(ClientProfileService::class);
        $kind = (string) ($data['person_kind'] ?? PersonKind::Natural->value);

        $payload = [
            'identification' => $data['document'],
            'identification_type' => $data['identification_type'] ?? 'cedula',
            'person_kind' => $kind,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
        ];

        if ($kind === PersonKind::Juridica->value) {
            $payload['name'] = $data['name'];

            return $profiles->upsert($payload);
        }

        foreach (['first_name', 'middle_name', 'first_surname', 'second_surname'] as $field) {
            $value = trim((string) ($data[$field] ?? ''));

            if ($value !== '') {
                $payload[$field] = $value;
            }
        }

        $hasParts = isset($payload['first_name'])
            || isset($payload['middle_name'])
            || isset($payload['first_surname'])
            || isset($payload['second_surname']);

        if (! $hasParts) {
            $payload['name'] = $data['name'];
        }

        $client = $profiles->upsert($payload);

        if (! $hasParts) {
            $composed = app(ClientDisplayNameService::class)->composedFromParts(
                $client->first_name,
                $client->middle_name,
                $client->first_surname,
                $client->second_surname,
            );

            if ($composed === '') {
                $legacyName = trim((string) $data['name']);

                if ($legacyName !== '' && $legacyName !== trim((string) $client->name)) {
                    $client->name = $legacyName;
                    $client->save();
                }
            }
        }

        return $client;
    }
}
