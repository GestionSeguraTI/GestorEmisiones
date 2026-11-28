<?php

namespace App\Http\Controllers\Cotizador;

use App\Http\Controllers\Controller;
use App\Http\Requests\CrediVehiculos\CancelQuotationRequest;
use App\Http\Requests\CrediVehiculos\DeleteQuotationRequest;
use App\Http\Requests\CrediVehiculos\QuotationHistoryRequest;
use App\Models\General\Agency;
use App\Models\CrediVehiculos\Quotation;
use App\Models\CrediVehiculos\QuotationStatus;
use App\Models\General\GenDocumentType;
use App\Models\User;
use App\Services\Cotizador\CotizadorProductService;
use App\Services\Cotizador\CotizadorConnectionResolver;
use App\Services\CrediVehiculos\QuotationActivityService;
use App\Services\CrediVehiculos\QuotationAttachmentService;
use App\Services\CrediVehiculos\QuotationCancellationReasonCatalogService;
use App\Services\CrediVehiculos\QuotationHistoryService;
use App\Services\CrediVehiculos\QuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CredivehiculoHistoryController extends Controller
{
    public function index(
        QuotationHistoryRequest $request,
        QuotationHistoryService $history,
        CotizadorProductService $products,
        QuotationCancellationReasonCatalogService $cancellationReasons,
        CotizadorConnectionResolver $connectionResolver,
    ): Response {
        $filters = $this->listFilters($request);
        $connection = $connectionResolver->fromRequest($request);

        return Inertia::render('Cotizador/CvhHistory', [
            'filters'  => $filters,
            'items'    => $history->paginate($request->user(), $filters, $connection),
            'catalogs' => [
                'products' => $products->available()->map(fn (array $product): array => [
                    'value' => $product['identifier'],
                    'label' => $product['name'],
                ])->values(),
                'documentTypes'       => GenDocumentType::on($connection)->where('status', true)->orderBy('description')->get(['id', 'description as label']),
                'statuses'            => QuotationStatus::on($connection)->where('status', true)->orderBy('sort_order')->get(['id', 'description as label']),
                'agencies'            => Agency::on($connection)->orderBy('name')->get(['id', 'name as label']),
                'sellers'             => $this->sellers($connection),
                'cancellationReasons' => $cancellationReasons->options($connection),
            ],
            'can' => [
                'viewAll' => $request->user()->can('cotizador.view.all'),
                'cancel'  => $request->user()->can('cotizador.cancelar'),
                'delete'  => $request->user()->can('cotizador.delete'),
            ],
            'lifecycle' => config('credivehiculos.lifecycle', []),
        ]);
    }

    private function sellers(string $connection): \Illuminate\Support\Collection
    {
        $creatorColumn = $connection === 'mysql' ? 'created_by_user_uuid' : 'created_by';
        $ids = Quotation::on($connection)->whereNotNull($creatorColumn)->distinct()->pluck($creatorColumn);

        $query = User::on('core')->orderBy('name');

        return $connection === 'mysql'
            ? $query->whereIn('uuid', $ids)->get(['uuid as id', 'name as label'])
            : $query->whereIn('id', $ids)->get(['id', 'name as label']);
    }

    private function listFilters(QuotationHistoryRequest $request): array
    {
        $array = function (string $key): array {
            $value = request()->input($key);
            if (is_array($value)) {
                return array_values(array_filter(array_map('trim', $value), 'strlen'));
            }

            return filled($value) ? array_values(array_filter(array_map('trim', explode(',', (string) $value)), 'strlen')) : [];
        };

        $perPage = (int) $request->input('per_page', 15);

        return [
            'search'             => $request->filled('search') ? trim((string) $request->input('search')) : '',
            'date'               => $request->filled('date') ? (string) $request->input('date') : '',
            'product_identifier' => $request->filled('product_identifier') ? (string) $request->input('product_identifier') : '',
            'id'                 => $request->filled('id') ? trim((string) $request->input('id')) : '',
            'identification'     => $request->filled('identification') ? trim((string) $request->input('identification')) : '',
            'document_type_id'   => $array('document_type_id'),
            'names'              => $request->filled('names') ? trim((string) $request->input('names')) : '',
            'surnames'           => $request->filled('surnames') ? trim((string) $request->input('surnames')) : '',
            'birth_date'         => $request->filled('birth_date') ? (string) $request->input('birth_date') : '',
            'email'              => $request->filled('email') ? trim((string) $request->input('email')) : '',
            'phone'              => $request->filled('phone') ? trim((string) $request->input('phone')) : '',
            'residence_address'  => $request->filled('residence_address') ? trim((string) $request->input('residence_address')) : '',
            'residence_phone'    => $request->filled('residence_phone') ? trim((string) $request->input('residence_phone')) : '',
            'operation_number'   => $request->filled('operation_number') ? trim((string) $request->input('operation_number')) : '',
            'status'             => $array('status'),
            'seller_id'          => $array('seller_id'),
            'agency_id'          => $array('agency_id'),
            'sort_by'            => (string) $request->input('sort_by', 'id'),
            'sort_direction'     => strtolower((string) $request->input('sort_direction', 'desc')) === 'asc' ? 'asc' : 'desc',
            'per_page'           => $perPage >= 1 && $perPage <= 100 ? $perPage : 15,
        ];
    }

    public function cancel(
        CancelQuotationRequest $request,
        Quotation $quotation,
        QuotationService $quotationService,
    ): RedirectResponse {
        $quotationService->cancel(
            $quotation,
            $request->integer('cancellation_reason_id'),
            $request->validated('cancellation_note'),
            $request->user(),
        );

        return back()->with('success', 'Cotización cancelada.');
    }

    public function destroy(
        DeleteQuotationRequest $request,
        Quotation $quotation,
        QuotationService $quotationService,
    ): RedirectResponse {
        $quotationService->delete($quotation, $request->user());

        return back()->with('success', 'Cotización eliminada.');
    }

    public function resendToSise(
        Request $request,
        Quotation $quotation,
        QuotationService $quotationService,
    ): RedirectResponse {
        $this->authorize('sendToSise', $quotation);

        $result = $quotationService->sendToSise($quotation, $request->user());
        $flashKey = $result['sent'] ? 'success' : 'error';

        return back()->with($flashKey, $result['message']);
    }

    public function activity(
        Request $request,
        Quotation $quotation,
        QuotationActivityService $activity,
    ): JsonResponse {
        $this->authorize('view', $quotation);

        return response()->json([
            'entries' => $activity->entries($quotation),
        ]);
    }

    public function attachments(
        Request $request,
        Quotation $quotation,
        QuotationAttachmentService $attachments,
    ): JsonResponse {
        $this->authorize('view', $quotation);

        $types = config('credivehiculos.attachments.types', []);
        $files = collect($attachments->serialize($quotation))
            ->flatMap(fn (array $items, string $type) => collect($items)->map(fn (array $file): array => [
                ...$file,
                'document_type'  => $type,
                'document_label' => $types[$type]['label'] ?? $type,
            ]))
            ->values();

        return response()->json(['attachments' => $files]);
    }
}
