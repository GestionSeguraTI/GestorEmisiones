<?php

namespace App\Http\Controllers;

use App\Models\Marcacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarcacionController extends Controller
{
    public function marcaciones(Request $request)
    {

        $token = $request->header('Authorization');

        if (! $token) {
            abort(401, 'Unauthorized');
        }

        if (! auth()->user()) {
            abort(401, 'Unauthorized');
        } // Abort unauthorized requests

        try {
            $request->validate([
                'fechaInicio' => 'required|date_format:Y-m-d',
                'fechaFin' => 'required|date_format:Y-m-d',
            ]);
        } catch (ValidationException) {
            return response()->json(['error' => 'Faltan parámetros requeridos, el formato de las fechas es YYYY-MM-DD'], 401);
        }

        $marcaciones = Marcacion::from('marcaciones as m')
            ->leftjoin('users as u', 'u.id', '=', 'm.usuarioId')
            ->whereBetween('fecha', [$request->input('fechaInicio'), $request->input('fechaFin')])
            ->select('u.identificacion as cedulaEmpleado', 'm.fecha as fechaTimbrado', 'm.hora_entrada1 as horaTimbrado', DB::raw('"" AS tipoTimbrada'))
            ->get();

        return response()->json([
            'marcaciones' => $marcaciones,
        ]);

    }
}
