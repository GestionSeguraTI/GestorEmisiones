<?php

namespace App\Http\Controllers;

use App\Jobs\ParseXmlJob;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderLog;
use App\Models\PaymentOrderStageFile;
use App\Services\PaymentOrders\PaymentOrderFileService;
use App\Services\PaymentOrderWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PaymentOrderFileController extends Controller
{
    public function store(
        Request $request,
        PaymentOrder $paymentOrder,
        PaymentOrderWorkflowService $workflow,
        PaymentOrderFileService $paymentOrderFileService
    ) {
        Gate::authorize('view', $paymentOrder);

        $validated = $request->validate([
            'stage' => ['required', 'string', Rule::in([
                'STAGE_1_CONTAB_DOCS',
                'STAGE_2_ASIST_ORDEN',
                'STAGE_4_ASIST_TRANSFER',
            ])],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:20480'], // 20MB
        ]);

        $stage = $validated['stage'];

        if ($stage === 'STAGE_1_CONTAB_DOCS') {
            Gate::authorize('uploadStage1', $paymentOrder);
        } elseif ($stage === 'STAGE_2_ASIST_ORDEN') {
            Gate::authorize('uploadStage2', $paymentOrder);
        } else {
            Gate::authorize('uploadStage4', $paymentOrder);
        }

        $saved = [];

        foreach ($request->file('files') as $uploadedFile) {
            $original = $uploadedFile->getClientOriginalName();
            $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: $uploadedFile->extension() ?: '');
            $mime = $uploadedFile->getMimeType();

            $type = $this->inferType($stage, $ext, $mime);

            if (! $type) {
                abort(422, "Tipo de archivo no permitido para $stage: {$original}");
            }

            $sha256 = hash_file('sha256', $uploadedFile->getRealPath());

            // Idempotencia existente: mismo sha256 en misma OP/stage/type no duplica StageFile.
            $existing = PaymentOrderStageFile::query()
                ->where('payment_order_id', $paymentOrder->id)
                ->where('stage', $stage)
                ->where('type', $type)
                ->where('sha256', $sha256)
                ->first();

            if ($existing) {
                $saved[] = $existing;
                continue;
            }

            $stageFile = $paymentOrderFileService->store(
                $paymentOrder,
                $uploadedFile,
                $stage,
                $type,
                $request->user()->id
            );

            $saved[] = $stageFile;

            PaymentOrderLog::query()->create([
                'payment_order_id' => $paymentOrder->id,
                'user_id' => $request->user()->id,
                'event' => 'file_uploaded',
                'comment' => null,
                'meta' => [
                    'stage' => $stage,
                    'type' => $type,
                    'stage_file_id' => $stageFile->id,
                    'original_name' => $original,
                ],
            ]);

            if ($stage === 'STAGE_1_CONTAB_DOCS' && $type === 'xml') {
                ParseXmlJob::dispatch($paymentOrder->id, $stageFile->id, $request->user()->id)
                    ->onQueue('default');
            }
        }

        $workflow->maybeAutoAdvanceFromDraft($paymentOrder->fresh(), $request->user()->id);

        return back()->with('success', 'Archivos cargados correctamente.');
    }

    private function inferType(string $stage, string $ext, ?string $mime): ?string
    {
        $ext = strtolower($ext);
        $mime = strtolower($mime ?? '');

        if ($stage === 'STAGE_1_CONTAB_DOCS') {
            if ($ext === 'xml' || str_contains($mime, 'xml') || str_contains($mime, 'text/xml')) {
                return 'xml';
            }
            if ($ext === 'pdf' || $mime === 'application/pdf') {
                return 'pdf';
            }

            return null;
        }

        if ($stage === 'STAGE_2_ASIST_ORDEN') {
            if ($ext === 'pdf' || $mime === 'application/pdf') {
                return 'pdf';
            }

            return null;
        }

        if ($stage === 'STAGE_4_ASIST_TRANSFER') {
            if ($ext === 'pdf' || $mime === 'application/pdf') {
                return 'transfer';
            }
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || str_starts_with($mime, 'image/')) {
                return 'transfer';
            }

            return null;
        }

        return null;
    }
}
