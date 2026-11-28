<?php

namespace App\Http\Controllers\Endosos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Endosos\OdooContractRequest;
use App\Models\Endosos\EndosoContract;
use App\Services\Endosos\OdooContractService;
use Illuminate\Http\JsonResponse;

class OdooContractController extends Controller
{
    public function __construct(private readonly OdooContractService $service) {}

    public function store(OdooContractRequest $request): JsonResponse
    {
        $contract = $this->service->store($request->all());
        return response()->json(['codigo_externo' => $contract->codigo_externo, 'status' => 'received', 'contract_id' => $contract->id, 'contract' => $contract]);
    }

    public function show(string $codigoExterno): JsonResponse
    {
        return response()->json(EndosoContract::where('codigo_externo', $codigoExterno)->with('client', 'insured', 'payer', 'ramo', 'commissions', 'objects', 'installments')->firstOrFail());
    }
}
