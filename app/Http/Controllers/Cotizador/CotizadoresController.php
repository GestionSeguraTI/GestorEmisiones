<?php

namespace App\Http\Controllers\Cotizador;

use App\Http\Controllers\Controller;
use App\Services\Cotizador\CotizadorProductService;
use Inertia\Inertia;
use Inertia\Response;

class CotizadoresController extends Controller
{
    public function index(CotizadorProductService $products): Response
    {
        return Inertia::render('Cotizador/Index', [
            'cotizadores' => $products->available(),
        ]);
    }
}
