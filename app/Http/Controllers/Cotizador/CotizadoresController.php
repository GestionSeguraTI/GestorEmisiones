<?php

namespace App\Http\Controllers\Cotizador;

use App\Http\Controllers\Controller;
use App\Services\AgencyService;
use App\Services\Cotizador\CotizadorProductService;
use App\Services\General\AgencyProductGoalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CotizadoresController extends Controller
{
    public function index(
        Request $request,
        CotizadorProductService $products,
        AgencyService $agencies,
        AgencyProductGoalService $goals
    ): Response {
        $user = $request->user();
        $canViewAll = $user->hasAnyRole(['Admin', 'SuperAdmin'])
            || $user->canAny(['admin.admin', 'cotizador.view.all']);

        if ($canViewAll) {
            $cotizadores = $products->available();
            $emptyMessage = 'No hay productos disponibles para el sponsor y los canales configurados.';
        } else {
            $period = CarbonImmutable::today();
            $agencyIds = $agencies->assignedAgencyIdsForCurrentUser($period->toDateString());
            $productIds = $goals->productIdsForAgenciesInPeriod($agencyIds, $period);
            $cotizadores = $products->availableForIds($productIds);

            $emptyMessage = match (true) {
                $agencyIds->isEmpty()   => 'Tu usuario no tiene una agencia vigente asignada.',
                $productIds->isEmpty()  => 'Tus agencias no tienen productos con metas configuradas para este período.',
                $cotizadores->isEmpty() => 'No hay productos con meta disponibles para el sponsor y los canales configurados.',
                default                 => 'No hay productos disponibles para este período.',
            };
        }

        return Inertia::render('Cotizador/Index', [
            'cotizadores'  => $cotizadores,
            'emptyMessage' => $emptyMessage,
        ]);
    }
}
