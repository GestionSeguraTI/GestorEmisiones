<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePreNotificationRequest;
use App\Models\CaseLog;
use App\Models\CaseModel;
use App\Models\PreNotification;
use App\Models\Ramo;
use App\Models\User;
use App\Services\ClientProfileService;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PreNotificationController extends Controller
{
    public function __construct(
        private readonly ClientProfileService $clients,
    ) {}

    // acceso público (sin auth)
    public function create()
    {
        return Inertia::render('PreNotification/Create');
    }

    public function store(StorePreNotificationRequest $request)
    {
        $data = $request->validated();
        $firstName = $this->normalizeNamePart($data['first_name'] ?? null);
        $middleName = $this->normalizeNamePart($data['middle_name'] ?? null);
        $firstSurname = $this->normalizeNamePart($data['first_surname'] ?? null);
        $secondSurname = $this->normalizeNamePart($data['second_surname'] ?? null);
        $givenNames = $this->joinNameParts([$firstName, $middleName]);
        $surnames = $this->joinNameParts([$firstSurname, $secondSurname]);
        $fullName = mb_strtoupper(trim($surnames.' '.$givenNames));
        $data['name'] = $fullName;
        unset($data['first_name'], $data['middle_name'], $data['first_surname'], $data['second_surname']);

        DB::transaction(function () use ($data, $firstName, $middleName, $firstSurname, $secondSurname) {
            $user = User::query()
                ->where(function ($q) use ($data) {
                    if (! empty($data['email'])) {
                        $q->where('email', $data['email']);
                    }
                    if (! empty($data['document'])) {
                        $q->orWhere('identificacion', $data['document']);
                    }
                })
                ->first();

            if (! $user) {
                $user = new User;
                $user->name = $data['name'];
                $user->email = $data['email'] ?? (Str::uuid().'@placeholder.local');
                $user->phone = $data['phone'];
                $user->identificacion = $data['document'];
                $user->password = Hash::make(Str::random(32));
                $user->save();
            } else {
                $user->name = $data['name'];
                if (! empty($data['email'])) {
                    $user->email = $data['email'];
                }
                if (! empty($data['document'])) {
                    $user->identificacion = $data['document'];
                }
                $user->save();
            }

            PreNotification::create([
                ...$data,
                'user_id' => $user->id,
                'channel' => 'web',
            ]);

            $this->clients->upsert([
                'identification' => $data['document'],
                'identification_type' => 'cedula',
                'person_kind' => 'natural',
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                ...array_filter([
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'first_surname' => $firstSurname,
                    'second_surname' => $secondSurname,
                ], fn ($part) => $part !== null),
            ]);
        });

        return redirect()->route('prenotification.create')
            ->with('success', 'Tu pre-notificación fue registrada. Te contactaremos pronto.');
    }

    private function normalizeNamePart(mixed $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $value)) ?? '';

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<int, string|null>  $parts
     */
    private function joinNameParts(array $parts): string
    {
        return collect($parts)
            ->filter(fn ($part) => $part !== null && $part !== '')
            ->implode(' ');
    }

    // Bandeja interna (auth requerida)
    public function index(Request $request)
    {
        // $s = $request->string('s')->toString();
        // $status = $request->string('status')->toString() ?: 'new'; // 'new' | 'converted' | 'all'

        // $q = PreNotification::query()
        //     ->select('id', 'document', 'name', 'email', 'phone', 'occurred_at', 'location', 'status', 'created_at')
        //     ->when($status !== 'all', fn ($w) => $w->where('status', $status))
        //     ->when($s, function ($w) use ($s) {
        //         $w->where(function ($x) use ($s) {
        //             $x->where('document', 'like', "%$s%")
        //                 ->orWhere('name', 'like', "%$s%")
        //                 ->orWhere('email', 'like', "%$s%");
        //         });
        //     })
        //     ->latest('created_at');

        // return \Inertia\Inertia::render('PreNotification/Inbox', [
        //     'items'   => $q->paginate(15)->withQueryString(),
        //     'filters' => ['s' => $s, 'status' => $status],
        // ]);

        $search = $request->string('s')->toString();

        $q = \App\Models\PreNotification::query()
            ->with(['user:id,name']) // cliente
            ->select('id', 'status', 'occurred_at', 'location', 'created_at', 'user_id')
            ->when($search, function ($w) use ($search) {
                $w->where('id', $search)
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            })
            ->latest('created_at');

        return \Inertia\Inertia::render('PreNotification/Inbox', [
            'items'   => $q->paginate(15)->withQueryString(),
            'filters' => ['s' => $search],
        ]);
    }

    public function show(Request $request, PreNotification $pre)
    {
        // Carga de relaciones útiles
        $pre->load([
            'user:id,name,identificacion,email,phone',
            // 'logs.user:id,name' // si manejas logs a nivel pre, descomenta y ajusta relación
        ]);

        // Si manejas un flag/relación de conversión a caso:
        $alreadyConverted = (bool) $pre->case; // o tu mecánica equivalente
        $ramosOptions = Ramo::select('id', 'name', 'slug')
            ->orderBy('name')
            ->get()
            ->map(function ($ramo) {
                return [
                    // aquí decides si usar slug o id como value
                    'value' => $ramo->slug ?? (string) $ramo->id,
                    'label' => $ramo->name,
                ];
            })
            ->values();
        // Logs (opcionales)
        $logs = method_exists($pre, 'logs')
            ? $pre->logs()
                ->with('user:id,name')
                ->latest('id')
                ->get()
                ->map(fn ($l) => [
                    'id'         => $l->id,
                    'action'     => $l->action,
                    'created_at' => $l->created_at,
                    'notes'      => $l->notes,
                    'user_name'  => optional($l->user)->name,
                ])
            : collect();

        return Inertia::render('PreNotification/Show', [
            'pre' => [
                'id'          => $pre->id,
                'status'      => $pre->status, // ej: pending|taken|converted
                'occurred_at' => $pre->occurred_at,
                'location'    => $pre->location,
                'description' => $pre->description,
                'created_at'  => $pre->created_at,
            ],
            'ramos'            => $ramosOptions,
            'client'           => $pre->user?->only(['id', 'name', 'identificacion', 'email', 'phone']),
            'alreadyConverted' => $alreadyConverted,
            'logs'             => $logs,
        ]);
    }

    public function convert(Request $request, PreNotification $pre)
    {
        // Normaliza el ramo
        $raw = (string) $request->input('ramo', '');
        $slug = Str::of($raw)->trim()->lower()->ascii()->value(); // "Vehículos" -> "vehiculos"

        // Obtiene el ramo_id (fallback a 'otros' si no existe)
        $ramoId = Ramo::query()
            ->where('slug', $slug)
            ->value('id');

        if (! $ramoId) {
            $ramoId = Ramo::where('slug', 'otros')->value('id');
        }

        return redirect()->route('cases.create', [
            'pre_notification_id' => $pre->id,
            'ramo_id'             => $ramoId,
        ]);
    }

    public function convert_ant(Request $request, PreNotification $pre)
    {
        // Normaliza el ramo
        $raw = (string) $request->input('ramo', '');
        $slug = Str::of($raw)->trim()->lower()->ascii()->value(); // "Vehículos" -> "vehiculos"

        // Valida
        $data = $request->validate([
            'ramo' => ['required', Rule::in(['vehiculos', 'hogar', 'vida', 'salud', 'otros'])],
        ]);
        // Obtiene el ramo_id (fallback a 'otros' si no existe)
        $ramoId = Ramo::query()
            ->where('slug', $slug)
            ->value('id');

        if (! $ramoId) {
            $ramoId = Ramo::where('slug', 'otros')->value('id');
        }

        $case = DB::transaction(function () use ($pre, $ramoId, $request) {
            $case = CaseModel::create([
                'pre_notification_id' => $pre->id,
                'client_id'           => $pre->user_id,
                'ramo_id'             => $ramoId,            // ← IMPORTANTE
                'status'              => 'open',
                'assigned_to'         => $request->user()->id ?? null,
                'taken_at'            => now(),
            ]);

            CaseLog::create([
                'case_id'        => $case->id,
                'user_id'        => $request->user()->id ?? null,
                'action'         => 'created',
                'case_status_id' => 1,
                'notes'          => 'Caso creado desde pre-notificación '.$pre->id,
            ]);

            $pre->update(['status' => 'converted']);

            return $case;
        });

        return redirect()->route('cases.edit', $case)->with('success', 'Caso creado satisfactoriamente.');
    }
}
