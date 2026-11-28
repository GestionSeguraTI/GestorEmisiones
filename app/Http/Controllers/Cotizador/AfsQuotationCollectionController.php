<?php

namespace App\Http\Controllers\Cotizador;

use App\Http\Controllers\Controller;
use App\Models\CrediVehiculos\QuotationPaymentFile;
use App\Services\CrediVehiculos\QuotationCollectionService;
use App\Services\FileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class AfsQuotationCollectionController extends Controller
{
    public function index(Request $request, QuotationCollectionService $collections): Response
    {

        return Inertia::render('Cotizador/Collections/Index', $collections->pageData(
            $request->filled('product_id') ? (int) $request->query('product_id') : null,
            (string) $request->query('tab', 'generate'),
        ));
    }

    public function generate(Request $request, QuotationCollectionService $collections): RedirectResponse
    {
        $data = Validator::make($request->all(), [
            'product_id' => ['required', 'integer', 'exists:core.pro_products,id'],
            'due_date' => ['required', 'date_format:Y-m-d'],
        ])->validate();

        $batch = $collections->generate(
            (int) $data['product_id'],
            $data['due_date'],
            $request->user(),
        );

        return redirect()->route('cotizadores.afs-collections.index', [
            'product_id' => $batch->pro_product_id,
            'tab' => 'responses',
        ])->with('success', 'Archivo de cobro generado correctamente.');
    }

    public function download(
        Request $request,
        QuotationPaymentFile $paymentFile,
        QuotationCollectionService $collections,
    ) {
        abort_unless($paymentFile->getConnectionName() === 'mysql', 404);

        return $collections->download($paymentFile);
    }

    public function downloadResponse(
        Request $request,
        QuotationPaymentFile $paymentFile,
        FileService $files,
    ) {
        abort_unless($paymentFile->getConnectionName() === 'mysql' && $paymentFile->response_file_id, 404);

        return $files->view($paymentFile->responseFile, true);
    }

    public function processResponse(
        Request $request,
        QuotationPaymentFile $paymentFile,
        QuotationCollectionService $collections,
    ): RedirectResponse {
        abort_unless($paymentFile->getConnectionName() === 'mysql', 404);

        $data = Validator::make($request->all(), [
            'response_file' => ['required', 'file', 'mimes:xlsx', 'max:51200'],
        ])->validate();

        $totals = $collections->processResponse($paymentFile, $data['response_file'], $request->user());

        return redirect()->route('cotizadores.afs-collections.index', [
            'product_id' => $paymentFile->pro_product_id,
            'tab' => 'responses',
        ])->with('success', sprintf(
            'Respuesta procesada: %d correctos, %d errores y %d sin coincidencia.',
            $totals['success_count'],
            $totals['error_count'],
            $totals['unmatched_count'],
        ));
    }

}
