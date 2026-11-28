<?php

namespace App\Http\Controllers;

use App\Models\PaymentOrderStageFile;
use App\Services\PaymentOrders\PaymentOrderFileService;
use Illuminate\Http\Request;

class PaymentOrderFilesController extends Controller
{
    public function show(
        Request $request,
        PaymentOrderStageFile $file,
        PaymentOrderFileService $paymentOrderFileService
    ) {
        $this->authorize('view', $file->paymentOrder);

        return $paymentOrderFileService->view($file, $request->boolean('download'));
    }
}
