<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function __invoke(): Response
    {
        $promoters = User::query()
            ->select('id', 'name', 'uuid')
            ->where('is_promoter', '1') // Ajusta según tu lógica
            ->orderBy('name')
            ->get();

        return Inertia::render('Sggs', [
            'promoters' => $promoters,
        ]);
    }
}
