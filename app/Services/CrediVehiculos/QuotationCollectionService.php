<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\CrediVehiculos\QuotationPayment;
use App\Models\CrediVehiculos\QuotationPaymentFile;
use App\Models\CrediVehiculos\QuotationPaymentFileDetail;
use App\Models\CrediVehiculos\QuotationStatus;
use App\Models\File;
use App\Models\Product\Product;
use App\Models\User;
use App\Services\ClientDisplayNameService;
use App\Services\FileService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class QuotationCollectionService
{
    /** @var array<int,array<string,mixed>> */
    private array $productConfigurations = [];

    public function __construct(
        private readonly FileService $files,
        private readonly ClientDisplayNameService $clientNames,
        private readonly QuotationActivityService $activity,
    ) {}

    public function products(): array
    {
        $configured = array_keys((array) config('afs.cobros.products', []));

        return Product::on('core')
            ->whereIn('identifier', $configured)
            ->orderBy('name')
            ->get(['id', 'identifier', 'name'])
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'identifier' => $product->identifier,
                'name' => $product->name,
            ])
            ->all();
    }

    public function pageData(?int $productId, string $tab): array
    {
        $products = $this->products();
        $selectedProductId = collect($products)->contains(fn (array $product): bool => (int) $product['id'] === $productId)
            ? $productId
            : ($products[0]['id'] ?? null);

        $files = QuotationPaymentFile::on('mysql')
            ->with([
                'product:id,identifier,name',
                'outboundFile:id,original_name,path,created_at',
                'responseFile:id,original_name,path,created_at',
            ])
            ->when($selectedProductId, fn (Builder $query) => $query->where('pro_product_id', $selectedProductId))
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (QuotationPaymentFile $file): array => [
                'id' => $file->id,
                'public_id' => $file->public_id,
                'product' => $file->product?->only(['identifier', 'name']),
                'due_date' => $file->due_date?->format('Y-m-d'),
                'processing_status' => $file->processing_status,
                'total_lines' => $file->total_lines,
                'success_count' => $file->success_count,
                'error_count' => $file->error_count,
                'unmatched_count' => $file->unmatched_count,
                'outbound_file_name' => $file->outboundFile?->original_name,
                'response_file_name' => $file->responseFile?->original_name,
                'processed_at' => $file->processed_at?->toISOString(),
                'created_at' => $file->created_at?->toISOString(),
            ]);

        return [
            'products' => $products,
            'selectedProductId' => $selectedProductId,
            'activeTab' => in_array($tab, ['generate', 'responses'], true) ? $tab : 'generate',
            'files' => $files,
            'initialDueDate' => now()->toDateString(),
        ];
    }

    public function generate(int $productId, string $dueDate, User $user): QuotationPaymentFile
    {
        $product = Product::on('core')->findOrFail($productId);
        $productConfig = $this->productConfiguration($product);
        $statusSlugs = $productConfig['status_slug'];
        $dueDate = Validator::make(['due_date' => $dueDate], [
            'due_date' => ['required', 'date_format:Y-m-d'],
        ])->validate()['due_date'];

        $batch = QuotationPaymentFile::on('mysql')
            ->where('pro_product_id', $product->id)
            ->whereDate('due_date', $dueDate)
            ->first();

        if ($batch?->outbound_file_id) {
            throw ValidationException::withMessages([
                'due_date' => 'Ya existe un archivo de cobro para este producto y vencimiento.',
            ]);
        }

        $quotations = Quotation::on('mysql')
            ->with(['owner', 'plan'])
            ->where('pro_product_id', $product->id)
            ->whereHas('status', fn (Builder $query) => $query->whereIn('slug', $statusSlugs))
            ->orderBy('id')
            ->get();

        if ($quotations->isEmpty()) {
            throw ValidationException::withMessages([
                'product_id' => 'No hay cotizaciones elegibles para generar el archivo.',
            ]);
        }

        //dd($quotations);

        $invalid = $quotations->filter(fn (Quotation $quotation): bool =>
            $quotation->payment_account_type !== config('afs.cobros.account_type')
            || blank($quotation->payment_account_number)
            || ! preg_match('/^\d+$/', (string) $quotation->payment_account_number)
            || $this->identificationCodeForOwner($quotation) === null
            || ! preg_match('/^\d{10}$/', $this->normalizeIdentification((string) $quotation->owner?->identification))
            || blank($this->clientNames->fullName($quotation->owner))
            || ! is_numeric($this->amountFor($quotation))
            || (float) $this->amountFor($quotation) <= 0
        );

        if ($invalid->isNotEmpty()) {
            throw ValidationException::withMessages([
                'product_id' => sprintf(
                    'Hay %d cotización(es) sin identificación, nombre, cuenta AHO o prima mensual total válida. Completa esos datos y vuelve a generar.',
                    $invalid->count(),
                ),
            ]);
        }

        $filename = sprintf(
            'pCta_%s_VN_%s.txt',
            $product->identifier,
            date('dmY', strtotime($dueDate)),
        );
        $lines = $quotations->map(fn (Quotation $quotation): string => implode("\t", [
            config('afs.cobros.operation_code'),
            $this->identificationCodeForOwner($quotation),
            $this->normalizeIdentification((string) $quotation->owner->identification),
            $this->normalizeIdentification((string) $quotation->owner->identification),
            $this->clientNames->fullName($quotation->owner),
            config('afs.cobros.account_type'),
            $quotation->payment_account_number,
            config('afs.cobros.currency'),
            $this->formatAmountForFile((string) $this->amountFor($quotation)),
            config('afs.cobros.bank_code'),
        ]));
        $contents = implode("\r\n", $lines->all())."\r\n";

        if (! $batch) {
            $batch = QuotationPaymentFile::on('mysql')->create([
                'pro_product_id' => $product->id,
                'due_date' => $dueDate,
                'processing_status' => 'generating',
                'total_lines' => $quotations->count(),
                'created_by_user_uuid' => $user->uuid,
            ]);
        } else {
            $batch->update([
                'processing_status' => 'generating',
                'total_lines' => $quotations->count(),
                'created_by_user_uuid' => $user->uuid,
            ]);
        }

        try {
            $storedFile = $this->files->storeContents(
                domain: config('afs.cobros.file_domain'),
                owner: $batch,
                contents: $contents,
                originalName: $filename,
                mime: 'text/plain',
                connectionName: 'mysql',
                createdByUserUuid: $user->uuid,
                metadata: [
                    'kind' => 'quotation-collection-outbound',
                    'product_identifier' => $product->identifier,
                    'due_date' => $dueDate,
                ],
            );

            $batch->update(['outbound_file_id' => $storedFile->id]);
        } catch (\Throwable $exception) {
            $batch->update(['processing_status' => 'generation_failed']);
            throw $exception;
        }

        return $batch->fresh(['outboundFile']);
    }

    public function download(QuotationPaymentFile $batch): \Symfony\Component\HttpFoundation\StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        abort_unless($batch->outbound_file_id, 404);

        return $this->files->view($batch->outboundFile, true);
    }

    /** @return array{success_count:int,error_count:int,unmatched_count:int,total_lines:int} */
    public function processResponse(
        QuotationPaymentFile $batch,
        UploadedFile $upload,
        User $user,
    ): array {
        $product = Product::on('core')->findOrFail($batch->pro_product_id);
        $this->productConfiguration($product);
        $storedHash = hash_file('sha256', $upload->getRealPath());
        if ($batch->response_file_id) {
            $existingFile = File::on('mysql')->find($batch->response_file_id);
            if ($existingFile?->checksum_sha256 !== $storedHash) {
                throw ValidationException::withMessages([
                    'response_file' => 'Este lote ya tiene un archivo de respuesta distinto asociado.',
                ]);
            }
            if ($batch->processed_at) {
                return [
                    'success_count' => $batch->success_count,
                    'error_count' => $batch->error_count,
                    'unmatched_count' => $batch->unmatched_count,
                    'total_lines' => $batch->total_lines,
                ];
            }
        }

        $spreadsheet = IOFactory::load($upload->getRealPath());
        $sheet = $spreadsheet->getSheetByName((string) config('afs.cobros.response_sheet'))
            ?? $spreadsheet->getSheet(0);
        $rows = $this->readResponseRows($sheet);
        $outboundName = $batch->outboundFile?->original_name;

        foreach ($rows as $row) {
            if (filled($row['Descripcion'] ?? null)
                && basename(str_replace('\\', '/', (string) $row['Descripcion'])) !== $outboundName) {
                throw ValidationException::withMessages([
                    'response_file' => 'El XLSX contiene una respuesta para otro archivo de cobro.',
                ]);
            }
        }

        $responseFile = $batch->response_file_id
            ? File::on('mysql')->findOrFail($batch->response_file_id)
            : $this->files->store(
                domain: config('afs.cobros.file_domain'),
                owner: $batch,
                upload: $upload,
                connectionName: 'mysql',
                metadata: [
                    'kind' => 'quotation-collection-response',
                    'product_identifier' => $product->identifier,
                    'payment_file_public_id' => $batch->public_id,
                ],
            );

        if (! $batch->response_file_id) {
            $batch->update(['response_file_id' => $responseFile->id]);
        }

        $totals = ['success_count' => 0, 'error_count' => 0, 'unmatched_count' => 0, 'total_lines' => count($rows)];

        DB::connection('mysql')->transaction(function () use ($batch, $rows, $user, &$totals): void {
            $batch->update([
                'processing_status' => 'processing',
            ]);

            foreach ($rows as $row) {
                $match = $this->matchingQuotation($batch, $row);
                $lineNumber = (int) $row['_line_number'];
                $isOk = strtoupper(trim((string) ($row['Estado'] ?? ''))) === 'OK';
                $rowResult = $match === null
                    ? 'unmatched'
                    : ($isOk ? 'success' : 'error');
                $account = $this->parseResponseAccount((string) ($row['Cuenta'] ?? ''));
                $amount = $this->parseResponseAmount($row['Valor'] ?? null);
                $identification = $this->normalizeIdentification((string) ($row['Identificacion'] ?? ''));

                $detail = QuotationPaymentFileDetail::on('mysql')->updateOrCreate(
                    ['payment_file_id' => $batch->id, 'line_number' => $lineNumber],
                    [
                        'quotation_id' => $match?->id,
                        'external_item_id' => $this->stringValue($row['Item'] ?? null),
                        'identification' => $identification ?: null,
                        'account_type' => $account['type'],
                        'account_number' => $account['number'],
                        'amount' => $amount,
                        'currency' => $this->stringValue($row['Moneda'] ?? null),
                        'response_status' => $this->stringValue($row['Estado'] ?? null),
                        'response_message' => $this->stringValue($row['Estado'] ?? null),
                        'row_result' => $rowResult,
                        'raw_payload' => collect($row)->except('_line_number')->all(),
                        'processed_at' => now(),
                    ],
                );

                if (! $match) {
                    $totals['unmatched_count']++;
                    continue;
                }

                $targetSlug = $isOk ? 'recaudado' : 'error-en-recaudacion';
                $previousStatus = $match->status?->slug;
                $match->update([
                    'status_id' => QuotationStatus::on('mysql')->where('slug', $targetSlug)->value('id'),
                    'last_activity_at' => now(),
                ]);

                $this->activity->record(
                    quotation: $match,
                    user: $user,
                    event: $isOk ? 'collection_payment_succeeded' : 'collection_payment_failed',
                    description: $isOk
                        ? 'Cobro confirmado por el banco.'
                        : 'El banco reportó un error en la recaudación.',
                    metadata: [
                        'response_status' => $row['Estado'] ?? null,
                        'response_message' => $row['Estado'] ?? null,
                        'from_status' => $previousStatus,
                        'to_status' => $targetSlug,
                        'payment_file_public_id' => $batch->public_id,
                        'line_number' => $lineNumber,
                        'payment_file_detail_id' => $detail->id,
                    ],
                );

                if ($isOk) {
                    QuotationPayment::on('mysql')->updateOrCreate(
                        ['quotation_id' => $match->id, 'due_date' => $batch->due_date->toDateString()],
                        [
                            'payment_file_id' => $batch->id,
                            'payment_file_detail_id' => $detail->id,
                            'amount' => $amount,
                            'account_type' => $account['type'] ?? config('afs.cobros.account_type'),
                            'account_number' => $account['number'] ?? $match->payment_account_number,
                            'external_item_id' => $detail->external_item_id,
                        ],
                    );
                    $totals['success_count']++;
                } else {
                    $totals['error_count']++;
                }
            }

            $batch->update([
                ...$totals,
                'processing_status' => 'processed',
                'processed_at' => now(),
            ]);
        });

        return $totals;
    }

    private function productConfiguration(Product $product): array
    {
        if (isset($this->productConfigurations[$product->id])) {
            return $this->productConfigurations[$product->id];
        }

        $configuration = config('afs.cobros.products.'.$product->identifier);
        $statusSlugs = is_array($configuration)
            ? array_values(array_unique(array_filter(array_map(
                static fn ($slug): string => trim((string) $slug),
                (array) ($configuration['status_slug'] ?? []),
            ), static fn (string $slug): bool => $slug !== '')))
            : [];

        if ($statusSlugs === []) {
            throw ValidationException::withMessages([
                'product_id' => 'El producto no tiene configurado el estado elegible para recaudación.',
            ]);
        }

        $configuration['status_slug'] = $statusSlugs;

        return $this->productConfigurations[$product->id] = $configuration;
    }

    /** @return list<array<string,mixed>> */
    private function readResponseRows(Worksheet $sheet): array
    {
        $rows = $sheet->toArray(null, true, false, false);
        $headers = array_map(fn ($value) => trim((string) $value), array_shift($rows) ?? []);
        $required = (array) config('afs.cobros.response_headers', []);
        if (array_diff($required, $headers) !== []) {
            throw ValidationException::withMessages([
                'response_file' => 'La hoja de respuesta no tiene las columnas esperadas.',
            ]);
        }

        $result = [];
        foreach ($rows as $index => $values) {
            if (collect($values)->every(fn ($value) => $value === null || $value === '')) {
                continue;
            }

            $mapped = [];
            foreach ($headers as $column => $header) {
                if ($header !== '') {
                    $mapped[$header] = $values[$column] ?? null;
                }
            }
            $mapped['_line_number'] = $index + 2;
            $result[] = $mapped;
        }

        return $result;
    }

    private function matchingQuotation(QuotationPaymentFile $batch, array $row): ?Quotation
    {
        $account = $this->parseResponseAccount((string) ($row['Cuenta'] ?? ''));
        $identification = $this->normalizeIdentification((string) ($row['Identificacion'] ?? ''));
        $amount = $this->parseResponseAmount($row['Valor'] ?? null);
        if ($account['type'] !== config('afs.cobros.account_type') || ! $identification || $amount === null) {
            return null;
        }

        $candidates = Quotation::on('mysql')
            ->with(['owner', 'status'])
            ->where('pro_product_id', $batch->pro_product_id)
            ->where('payment_account_type', $account['type'])
            ->where('payment_account_number', $account['number'])
            ->whereHas('owner', fn (Builder $query) => $query->where('identification', $identification))
            ->get()
            ->filter(fn (Quotation $quotation): bool =>
                number_format((float) $this->amountFor($quotation), 2, '.', '') === $amount
            )
            ->values();

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    private function identificationCodeForOwner(Quotation $quotation): ?string
    {
        return preg_match('/^\d{10}$/', $this->normalizeIdentification((string) $quotation->owner?->identification))
            ? 'C'
            : null;
    }

    /** @return array{type:?string,number:?string} */
    private function parseResponseAccount(string $value): array
    {
        [$type, $number] = array_pad(explode('|', trim($value), 2), 2, null);

        return [
            'type' => filled($type) ? strtoupper(trim($type)) : null,
            'number' => filled($number) ? preg_replace('/\D+/', '', $number) : null,
        ];
    }

    private function normalizeIdentification(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value));
        if (strlen($digits) === 9) {
            return '0'.$digits;
        }

        return $digits;
    }

    private function parseResponseAmount(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function formatAmountForFile(string $amount): string
    {
        $formatted = number_format((float) $amount, 2, '.', '');
        $digits = str_replace('.', '', $formatted);
        if (strlen($digits) > 13) {
            throw ValidationException::withMessages([
                'product_id' => 'Una prima supera el ancho de valor permitido por el archivo bancario.',
            ]);
        }

        return str_pad($digits, 13, '0', STR_PAD_LEFT);
    }

    private function amountFor(Quotation $quotation): mixed
    {
        $configuration = $this->productConfigurations[$quotation->pro_product_id] ?? [];
        if ($configuration === []) {
            $product = Product::on('core')->find($quotation->pro_product_id);
            $configuration = $product ? $this->productConfiguration($product) : [];
        }

        return data_get($quotation, $configuration['amount_source'] ?? 'plan.total_monthly_premium');
    }

    private function stringValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_float($value) && floor($value) === $value
            ? sprintf('%.0f', $value)
            : (string) $value;
    }
}
