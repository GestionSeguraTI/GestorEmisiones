<?php

namespace App\Http\Controllers;

use App\Models\Marcacion;
use App\Models\Regionales;
use App\Models\Proveedor;
use App\Models\AgencyVisit;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $proveedorId = $request->integer('proveedor_id') ?: null;

        $users = User::query()
            ->select(['id','uuid','name','email','identificacion','phone','regionalId','proveedor_id','is_promoter','is_client'])
            ->with(['proveedor:id,name', 'regional:id,nombre'])
            ->when($q !== '', function ($qq) use ($q) {
                $qq->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                      ->orWhere('email', 'like', "%{$q}%")
                      ->orWhere('identificacion', 'like', "%{$q}%");
                });
            })
            ->when($proveedorId, fn($qq) => $qq->where('proveedor_id', $proveedorId))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $proveedores = Proveedor::query()->orderBy('name')->get(['id','name']);
        $regionales = Regionales::query()->orderBy('nombre')->get(['id', 'nombre']);

        return Inertia::render('Admin/Users/Index', [
            'filters' => ['q' => $q, 'proveedor_id' => $proveedorId],
            'users' => $users,
            'proveedores' => $proveedores,
            'regionales' => $regionales,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'identificacion' => ['required', 'string', 'max:12', 'unique:users,identificacion'],
            'proveedor_id' => ['nullable', 'integer', 'exists:proveedores,id'],
            'regionalId' => ['nullable', 'integer', 'exists:regionales,id'],
            'is_promoter' => ['required', 'boolean'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'identificacion' => $data['identificacion'],
            'proveedor_id' => $data['proveedor_id'] ?? null,
            'regionalId' => $data['regionalId'] ?? null,
            'is_promoter' => $data['is_promoter'],
            'password' => Hash::make($data['password']),
        ]);

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Usuario creado correctamente.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'identificacion' => [
                'required',
                'string',
                'max:12',
                Rule::unique('users', 'identificacion')->ignore($user->id),
            ],
            'proveedor_id' => ['nullable', 'integer', 'exists:proveedores,id'],
            'regionalId' => ['nullable', 'integer', 'exists:regionales,id'],
            'is_promoter' => ['required', 'boolean'],
            'password' => ['nullable', 'confirmed', Rules\Password::defaults()],
        ]);

        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'identificacion' => $data['identificacion'],
            'proveedor_id' => $data['proveedor_id'] ?? null,
            'regionalId' => $data['regionalId'] ?? null,
            'is_promoter' => $data['is_promoter'],
        ];

        if (! blank($data['password'] ?? null)) {
            $payload['password'] = Hash::make($data['password']);
        }

        $user->update($payload);

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'Usuario actualizado correctamente.');
    }

    public function marcar()
    {
        return Inertia::render('Welcome', [
            'canLogin'       => false,
            'canRegister'    => false,
            'laravelVersion' => Application::VERSION,
            'showSms'        => false,
            'msj'            => '',
        ]);
    }

    public function byIdentification(string $identificacion)
    {
        $user = User::query()
            ->where('identificacion', $identificacion)
            ->first();

        if (! $user) {
            return response()->json(null, 200);
        }

        return response()->json([
            'id'    => $user->id,
            'name'  => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
        ]);
    }

    public function registrarMarcacion(Request $request)
    {
        $data = $request->all();

        $user = User::where('identificacion', '=', $data['identificacion'])->first();

        if (! $user) {
            return Inertia::render('Marcaciones/nouser');
        }
        $insurerSoftControl = config("promotoria.insuerer_soft_control");
        
        $isGestionSegura = in_array(
                                $user->proveedor_id,
                                $insurerSoftControl,
                                true
                            );

        $ahora = now();    
        $fecha = $ahora->toDateString();
        $regional =  $isGestionSegura ? Regionales::find($user->regionalId) : null;
        /*
        $agencyVisit = $this->closestAgencyVisitForMarking(
            $user,
            $fecha,
            (float) $data['latitud'],
            (float) $data['longitud'],
            $ahora
        );
        $agency = $agencyVisit?->agency;
        $nearestVisit = $agencyVisit ?: $this->nearestAgencyVisitForMarking(
            $user,
            $fecha,
            (float) $data['latitud'],
            (float) $data['longitud'],
            $ahora
        );*/

        if($isGestionSegura){
            $agencyVisit =  $this->closestAgencyVisitForMarking(
                        $user,
                        $fecha,
                        (float) $data['latitud'],
                        (float) $data['longitud'],
                        $ahora
                    );
        }else{
            $agencyVisit = $this->nearestAgencyVisitForMarking(
                    $user,
                    $fecha,
                    (float) $data['latitud'],
                    (float) $data['longitud'],
                    $ahora
                );
        }
        $agency = $agencyVisit?->agency;
        $targetLatitud  = $agency?->latitud  ?? $regional?->latitud;
        $targetLongitud = $agency?->longitud ?? $regional?->longitud;

       /* if ($targetLatitud === null || $targetLongitud === null) {
            return Inertia::render('Marcacion', [
                'showSms' => true,
                'msj'     => 'No se encontró una visita programada para esta hora.',
                'msjRango' => '',
            ]);
        }*/
        $fueraDeRango = false;
        $isCheckinRegister = false;
        
        if ($targetLatitud !== null || $targetLongitud !== null) {
            $distancia = $this->getDistance($data['latitud'], $data['longitud'], $targetLatitud, $targetLongitud);
            $checkinRadius = config("promotoria.checkin_radius");
            // $fueraDeRango = ! $agencyVisit;
            $fueraDeRango = $distancia > $checkinRadius;
        }

        $marcacion = [
            'usuarioId'        => $user->id,
            'regionalId'       => $regional?->id ?? 0,
            'agency_visit_id'   => $agencyVisit?->id,
            'latitudMarca'     => $data['latitud'],
            'longitudMarca'    => $data['longitud'],
            'latitudRegional'  => $targetLatitud  ?? $data['latitud'],
            'longitudRegional' => $targetLongitud  ?? $data['longitud'],
            'hora_entrada1'    => date('H:i:s'),
            'fecha'            => $fecha,
        ];

        Marcacion::create($marcacion);

        if ($agencyVisit && !$fueraDeRango) {
            AgencyVisit::query()
                ->whereKey($agencyVisit->id)
                ->whereNull('checkin_at')
                ->update([
                    'checkin_at' => $ahora,
                ]);
            $isCheckinRegister = true;
        }

        return Inertia::render('Marcacion', [
            'showSms' => true,
            'msj'     => 'Se registró la marcación exitosamente',
            'checkInSms' => $isCheckinRegister ? 'Check In asociado a agencia' : '',
            'msjRango' => ($fueraDeRango && $user->is_promoter != 0 )
                            ? 'Su ubicación actual no corresponde a la agencia programada'
                            : '',
            'pendingAgencyVisitCheckout' => $this->pendingAgencyVisitCheckout($user, $agencyVisit->id ?? null),
        ]);
    }

    public function checkoutPendingAgencyVisit(Request $request)
    {
        $data = $request->validate([
            'identificacion' => ['required', 'string'],
            'agency_visit_id' => ['required', 'integer', 'exists:agency_visits,id'],
            'observacion' => ['required', 'string', 'max:2000'],
        ]);

        $user = User::where('identificacion', '=', $data['identificacion'])->first();

        if (! $user) {
            return response()->json([
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        $agencyVisit = AgencyVisit::query()
            ->where('id', $data['agency_visit_id'])
            ->where('user_id', $user->id)
            ->whereNotNull('checkin_at')
            ->whereNull('checkout_at')
            ->first();

        if (! $agencyVisit) {
            return response()->json([
                'message' => 'No se encontró una visita pendiente de checkout para este usuario.',
            ], 404);
        }

        $agencyVisit->update([
            'checkout_at' => now(),
            'status' => 'forced',
            'notes' => $data['observacion'],
        ]);

        return response()->json([
            'message' => 'Visita cerrada correctamente.',
            'pendingAgencyVisitCheckout' => $this->pendingAgencyVisitCheckout($user),
        ]);
    }

    public function ultimaMarcacion(string $identificacion)
    {
        $user = User::where('identificacion', '=', $identificacion)->first();

        if (! $user) {
            return response()->json([
                'fecha' => null,
                'hora' => null,
            ]);
        }

        $marcacion = Marcacion::query()
            ->where('usuarioId', $user->id)
            ->whereNotNull('fecha')
            ->whereNotNull('hora_entrada1')
            ->orderByDesc('fecha')
            ->orderByDesc('hora_entrada1')
            ->orderByDesc('id')
            ->first(['id', 'fecha', 'hora_entrada1', 'hora_salida1', 'observacion']);

        if (! $marcacion) {
            return response()->json([
                'fecha' => null,
                'hora' => null,
                'id' => null,
                'hora_salida' => null,
                'observacion' => null,
                'can_checkout' => false,
            ]);
        }

        return response()->json([
            'id' => $marcacion->id,
            'fecha' => $marcacion->fecha,
            'hora' => $marcacion->hora_entrada1,
            'hora_salida' => $marcacion->hora_salida1,
            'observacion' => $marcacion->observacion,
            'can_checkout' => blank($marcacion->hora_salida1),
        ]);
    }

    public function checkoutMarcacion(Request $request)
    {
        $data = $request->validate([
            'identificacion' => ['required', 'string'],
            'marcacion_id' => ['required', 'integer', 'exists:marcaciones,id'],
            'observacion' => ['required', 'string', 'max:1000'],
        ]);

        $user = User::where('identificacion', '=', $data['identificacion'])->first();

        if (! $user) {
            return response()->json([
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        $marcacion = Marcacion::query()
            ->where('id', $data['marcacion_id'])
            ->where('usuarioId', $user->id)
            ->first();

        if (! $marcacion) {
            return response()->json([
                'message' => 'Marcación no encontrada para esta identificación.',
            ], 404);
        }

        $checkoutAt = now();

        $marcacion->update([
            'hora_salida1' => $marcacion->hora_salida1 ?: $checkoutAt->format('H:i:s'),
            'observacion' => $data['observacion'],
        ]);

        if ($marcacion->agencyVisit) {
            $marcacion->agencyVisit->update([
                'checkout_at' => $marcacion->agencyVisit->checkout_at ?: $checkoutAt,
                'notes' => $data['observacion'],
            ]);
        }

        return response()->json([
            'message' => 'Checkout registrado correctamente.',
            'id' => $marcacion->id,
            'fecha' => $marcacion->fecha,
            'hora' => $marcacion->hora_entrada1,
            'hora_salida' => $marcacion->hora_salida1,
            'observacion' => $marcacion->observacion,
            'can_checkout' => false,
        ]);
    }

    private function closestAgencyVisitForMarking(User $user, string $date, float $latitude, float $longitude, $now): ?AgencyVisit
    {
        $checkinRadius = config("promotoria.checkin_radius");
        $candidate = $this->candidateAgencyVisitsForMarking($user, $date, $latitude, $longitude, $now)
            ->first(fn (array $candidate) => $candidate['distance'] <= $checkinRadius);
        return $candidate['visit'] ?? null;
    }

    private function nearestAgencyVisitForMarking(User $user, string $date, float $latitude, float $longitude, $now): ?AgencyVisit
    {
        $checkinTolerance = config("promotoria.checkin_tolerance");
        $candidate = $this->candidateAgencyVisitsForMarking($user, $date, $latitude, $longitude, $now)
                  ->first(fn (array $candidate) => $candidate['time_distance'] >= -($checkinTolerance * 60)  && $candidate['time_distance'] <= ($checkinTolerance * 60));
        return $candidate['visit'] ?? null;
    }

    private function candidateAgencyVisitsForMarking(User $user, string $date, float $latitude, float $longitude, $now)
    {
        return AgencyVisit::query()
            ->with('agency')
            ->where('user_id', $user->id)
            ->whereDate('scheduled_date', $date)
            ->whereHas('agency', fn ($query) => $query
                ->whereNotNull('latitud')
                ->whereNotNull('longitud'))
            ->get()
            ->map(fn (AgencyVisit $visit) => [
                'visit' => $visit,
                'distance' => $this->getDistance(
                    $latitude,
                    $longitude,
                    (float) $visit->agency->latitud,
                    (float) $visit->agency->longitud
                ),
                'time_distance' => $this->scheduledTimeDistance($visit, $now),
            ])
            ->sort(fn (array $a, array $b) => [
                //$a['time_distance'],    
                $a['distance'],
                //$a['visit']->id,
            ] <=> [
                //$b['time_distance'],    
                $b['distance'],
                //$b['visit']->id,
            ])
            ->values();
    }

    private function scheduledTimeDistance(AgencyVisit $visit, $now): int
    {
        if (! $visit->start_time) {
            return PHP_INT_MAX;
        }

        $scheduledAt = $now->copy()->setTimeFromTimeString(substr((string) $visit->start_time, 0, 8));

        return (int) $now->diffInSeconds($scheduledAt, false);
    }

    private function pendingAgencyVisitCheckout(User $user, ?int $agencyVisitId = null): ?array
    {
        $agencyVisit = AgencyVisit::query()
            ->with('agency:id,name')
            ->where('user_id', $user->id)
            ->whereNotNull('checkin_at')
            ->whereNull('checkout_at')
            ->when(
                    $agencyVisitId !== null,
                    fn ($query) => $query->where('id', '<>', $agencyVisitId)
                )          
            ->orderBy('checkin_at')
            ->orderBy('id')
            ->first();

        if (! $agencyVisit) {
            return null;
        }

        return [
            'id' => $agencyVisit->id,
            'identificacion' => $user->identificacion,
            'agency_name' => $agencyVisit->agency?->name ?? 'Agencia sin nombre',
            'checkin_at' => $agencyVisit->checkin_at?->format('Y-m-d H:i:s'),
        ];
    }

    public function getDistance($lat1, $lon1, $lat2, $lon2)
    {
        $lat1 = deg2rad($lat1);
        $lon1 = deg2rad($lon1);
        $lat2 = deg2rad($lat2);
        $lon2 = deg2rad($lon2);

        $d = acos(
            cos($lat1) * cos($lat2) * cos($lon1 - $lon2) + sin($lat1) * sin($lat2)
        );

        return 6371 * $d; //  6371 es el radio de la circunferencia de la tierra
    }

    public function setHoraMarcacion($marcacion, $salida)
    {
        if (! $marcacion) {
            return [(! $salida ? 'hora_entrada1' : 'hora_salida1') => date('H:i:s')];
        }

        if (! $marcacion->hora_entrada1 && ! $salida) {
            return ['hora_entrada1' => date('H:i:s')];
        }
        if (! $marcacion->hora_salida1 && $salida) {
            return ['hora_salida1' => date('H:i:s')];
        }

        if (! $marcacion->hora_entrada2 && ! $salida) {
            return ['hora_entrada2' => date('H:i:s')];
        }
        if (! $marcacion->hora_salida2 && $salida) {
            return ['hora_salida2' => date('H:i:s')];
        }

        if (! $marcacion->hora_entrada3 && ! $salida) {
            return ['hora_entrada3' => date('H:i:s')];
        }
        if (! $marcacion->hora_salida3 && $salida) {
            return ['hora_salida3' => date('H:i:s')];
        }

        return [(! $salida ? 'hora_entrada4' : 'hora_salida4') => date('H:i:s')];
    }
}
