<?php

namespace App\Http\Controllers;

use App\Models\General\Agency;
use App\Models\Question;
use App\Models\User;
use Inertia\Inertia;

use Illuminate\Http\Request;

class CuestionarioController extends Controller
{
    public function index(?string $uuid = null)
    {
        $promoter = User::where('uuid', $uuid)->first();
        if(!$promoter | !$uuid) {
            return Inertia::render('Cuestionario/nocode');
        }

        $questions_query = Question::where('is_active', true)
            ->whereHas('type', fn ($query) => $query->where('slug', 'quiz_seguros'));

        if ($promoter->proveedor_id != 1) {
            $questions_query->where('proveedor_id', '<>', 4);
        }

        $questions = $questions_query->inRandomOrder()->take(10)->get();

        $agencies = Agency::all();

        return Inertia::render('Cuestionario/form', [
            'questions' => $questions,
            'agencies' => $agencies,
            'promoterId' => $promoter->id,
        ]);
    }
}
