<?php

namespace App\Services\CrediVehiculos;

use App\Models\Client;
use App\Models\CrediVehiculos\Quotation;
use App\Models\CrediVehiculos\QuotationFile;
use App\Models\File;
use App\Models\Product\Plan;
use App\Models\Product\PlanDeductible;
use App\Models\Product\Product;
use App\Models\User;
use App\Services\ClientDisplayNameService;
use App\Services\FileService;
use App\Services\General\DocxPdfService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuotationDocumentGenerationService
{
    public function __construct(
        private readonly DocxPdfService $pdfGenerator,
        private readonly FileService $files,
        private readonly QuotationService $quotations,
        private readonly ClientDisplayNameService $clientNames,
    ) {}

    public function invalidateCurrentDocuments(Quotation $quotation, Product $product): void
    {
        $connectionName = $quotation->getConnectionName() ?? 'mysql';
        $documentTypes = collect(config("afs.cotizador_documents.products.{$product->identifier}.documents", []))
            ->pluck('document_type')
            ->filter()
            ->values()
            ->all();

        if ($documentTypes === []) {
            return;
        }

        $quotation->files()
            ->whereIn('document_type', $documentTypes)
            ->where('is_current', true)
            ->update(['is_current' => false]);
    }

    public function generate(
        string $connectionName,
        int $quotationId,
        string $productIdentifier,
        string $documentKey,
        User $user,
    ): File {
        if ($connectionName !== 'mysql') {
            abort(404);
        }

        $document = config("afs.cotizador_documents.products.{$productIdentifier}.documents.{$documentKey}");
        abort_unless(is_array($document), 404, 'El documento no está configurado para este producto.');

        $productConfiguration = config("cotizador.products.{$productIdentifier}");
        abort_unless(is_array($productConfiguration), 404);

        $product = Product::on('core')
            ->where('identifier', $productIdentifier)
            ->firstOrFail();
        $quotation = $this->loadQuotation($connectionName, $quotationId, $product->id);
        $this->assertConfiguredSections($productConfiguration, $document);
        $this->assertCanGenerateForStatus($quotation, (string) ($document['status_slug'] ?? ''));

        $documentDate = now();
        $renderData = $this->buildRenderData($quotation, $product, $document, $documentDate);
        $pdf = $this->pdfGenerator->generate((string) $document['template'], $renderData);
        $renderHash = $this->renderHash($renderData);

        $file = $this->files->storeContents(
            domain: 'credivehiculos',
            owner: $quotation,
            contents: $pdf,
            originalName: (string) $document['file_name'],
            mime: 'application/pdf',
            metadata: [
                'document_type' => $document['document_type'],
                'document_key' => $documentKey,
                'template_version' => $document['version'] ?? null,
                'quotation_id' => $quotation->id,
                'product_identifier' => $productIdentifier,
            ],
            connectionName: $connectionName,
            createdByUserUuid: $user->uuid,
        );

        try {
            DB::connection($connectionName)->transaction(function () use (
                $connectionName,
                $quotationId,
                $product,
                $document,
                $documentKey,
                $user,
                $file,
                $renderHash,
                $documentDate,
            ): void {
                $latestQuotation = $this->loadQuotation(
                    $connectionName,
                    $quotationId,
                    $product->id,
                    lockForUpdate: true,
                );
                $latestData = $this->buildRenderData($latestQuotation, $product, $document, $documentDate);

                if (! hash_equals($renderHash, $this->renderHash($latestData))) {
                    throw ValidationException::withMessages([
                        'document' => 'La cotización cambió durante la generación. Vuelve a generar el documento.',
                    ]);
                }

                $latestQuotation->files()
                    ->where('document_type', $document['document_type'])
                    ->where('is_current', true)
                    ->update(['is_current' => false]);

                QuotationFile::on($connectionName)->create([
                    'quotation_id' => $latestQuotation->id,
                    'file_id' => $file->id,
                    'user_uuid' => $user->uuid,
                    'document_type' => $document['document_type'],
                    'is_current' => true,
                ]);

                $this->quotations->recordDocumentGenerated(
                    quotation: $latestQuotation,
                    user: $user,
                    documentType: $document['document_type'],
                    filePublicId: $file->public_id,
                    targetStatus: $document['status_slug'],
                );
            });
        } catch (\Throwable $exception) {
            $this->files->delete($file);
            throw $exception;
        }

        return $file;
    }

    private function loadQuotation(
        string $connectionName,
        int $quotationId,
        int $productId,
        bool $lockForUpdate = false,
    ): Quotation {
        $query = Quotation::on($connectionName)
            ->with([
                'owner.gender:id,description',
                'owner.maritalStatus:id,description',
                'owner.occupation:id,description',
                'owner.birthCity:id,description',
                'owner.birthProvince:id,description',
                'owner.birthCountry:id,description',
                'payer.gender:id,description',
                'payer.maritalStatus:id,description',
                'payer.occupation:id,description',
                'payer.birthCity:id,description',
                'payer.birthProvince:id,description',
                'payer.birthCountry:id,description',
                'paymentMethod:id,description',
                'beneficiaries.client',
                'beneficiaries' => fn ($query) => $query->orderBy('id'),
                'insurabilityDetails',
                'status:id,slug',
            ])
            ->where('pro_product_id', $productId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($quotationId);
    }

    private function assertConfiguredSections(array $productConfiguration, array $document): void
    {
        $configuredSections = collect($productConfiguration['tabs'] ?? [])
            ->flatMap(fn (array $tab) => $tab['sections'] ?? [])
            ->unique()
            ->values();

        if (! $configuredSections->contains('document_generation')) {
            throw ValidationException::withMessages([
                'document' => 'La sección de generación documental no está habilitada en el producto.',
            ]);
        }

        foreach ($document['required_sections'] ?? [] as $section) {
            if (! $configuredSections->contains($section)) {
                throw ValidationException::withMessages([
                    'document' => "El producto no tiene configurada la sección requerida: {$section}.",
                ]);
            }
        }
    }

    private function assertCanGenerateForStatus(Quotation $quotation, string $targetStatus): void
    {
        $currentStatus = $quotation->status?->slug;
        if ($currentStatus === $targetStatus) {
            return;
        }

        if (! in_array($targetStatus, config("credivehiculos.lifecycle.transitions.{$currentStatus}", []), true)) {
            throw ValidationException::withMessages([
                'document' => 'El estado actual de la cotización no permite generar este documento.',
            ]);
        }
    }

    private function buildRenderData(
        Quotation $quotation,
        Product $product,
        array $document,
        \DateTimeInterface $documentDate,
    ): array
    {
        if (! $quotation->owner || ! $quotation->payer || ! $quotation->paymentMethod) {
            throw ValidationException::withMessages([
                'document' => 'Completa los datos del titular, pagador y forma de pago antes de generar el documento.',
            ]);
        }

        $plan = Plan::on($product->getConnectionName() ?? 'core')
            ->where('pro_product_id', $product->id)
            ->where('status', true)
            ->find($quotation->plan_id);

        if (! $plan) {
            throw ValidationException::withMessages([
                'document' => 'Selecciona y guarda un plan antes de generar el documento.',
            ]);
        }

        $context = [
            'owner' => $this->clientContext($quotation->owner),
            'payer' => $this->clientContext($quotation->payer),
            'payment_method' => $quotation->paymentMethod->description,
            'payment' => [
                'account_number' => $quotation->payment_account_number,
                'financial_entity' => $quotation->payment_financial_entity,
                'account_type' => $quotation->payment_account_type,
            ],
            'document_date' => $documentDate,
            'plan' => $this->planDocumentContext($plan),
            'insurability' => [
                'answer' => (bool) $quotation->has_insurability_conditions,
                'details' => $quotation->insurabilityDetails
                    ->map(fn ($detail): string => implode(' | ', array_filter([
                        $detail->condition_description,
                        $detail->doctor_name,
                        $this->formatDate($detail->diagnosis_date),
                    ], fn ($value) => filled($value))))
                    ->implode('; '),
            ],
            'beneficiaries' => $quotation->beneficiaries
                ->map(fn ($beneficiary): array => [
                    'name' => $beneficiary->client ? $this->clientNames->fullName($beneficiary->client) : '',
                    'identification' => $beneficiary->client?->identification,
                    'participation' => $beneficiary->participation_percentage,
                    'kinship' => $beneficiary->kinship,
                    'phone' => $beneficiary->client?->phone,
                    'address' => $beneficiary->client?->residence_address,
                ])
                ->values()
                ->all(),
            'coverages' => $this->coverageRows($product, $plan),
            'assistances' => $this->assistanceRows($product, $plan),
            'deductibles' => $this->deductibleRows($plan),
        ];

        foreach ($document['required_context'] ?? [] as $requiredPath) {
            if (blank(data_get($context, $requiredPath))) {
                throw ValidationException::withMessages([
                    'document' => "Completa el dato requerido para generar el documento: {$requiredPath}.",
                ]);
            }
        }

        $mapping = $document['mapping'] ?? $document;

        return [
            'values' => $this->mapValues($context, $mapping['values'] ?? []),
            'rows' => $this->mapRows($context, $mapping['rows'] ?? []),
        ];
    }

    private function clientContext(Client $client): array
    {
        return [
            'full_name' => $this->clientNames->fullName($client),
            'identification' => $client->identification,
            'first_surname' => $client->first_surname,
            'second_surname' => $client->second_surname,
            'marital_status' => $client->maritalStatus?->description,
            'gender' => $client->gender?->description,
            'birth_date' => $client->birth_date,
            'nationality' => $client->nationality,
            'birth_place' => $client->birthCity?->description
                ?? $client->birthProvince?->description
                ?? $client->birthCountry?->description,
            'occupation' => $client->occupation?->description,
            'income' => $client->income,
            'residence_address' => $client->residence_address,
            'office_address' => $client->office_address,
            'residence_phone' => $client->residence_phone,
            'phone' => $client->phone,
            'email' => $client->email,
            'office_phone' => $client->office_phone,
        ];
    }

    private function coverageRows(Product $product, Plan $plan): array
    {
        $nodes = $product->coverages()
            ->where('status', true)
            ->with(['values' => fn ($query) => $query
                ->where('status', true)
                ->where('pro_plan_id', $plan->id)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $this->flattenCoverageNodes($nodes);
    }

    private function flattenCoverageNodes(Collection $nodes, ?int $parentId = null, string $prefix = ''): array
    {
        $rows = [];

        foreach ($nodes->where('parent_id', $parentId) as $node) {
            $nodeName = trim((string) ($node->display_value ?: $node->description));
            $name = implode(' - ', array_filter([$prefix, $nodeName]));

            if ($node->type === 'group') {
                array_push($rows, ...$this->flattenCoverageNodes($nodes, (int) $node->id, $name));
                continue;
            }

            $value = $node->values->first();
            if (! $value) {
                continue;
            }

            $rows[] = ['name' => $name, 'limit' => $this->displayPlanValue($value)];
        }

        return $rows;
    }

    private function assistanceRows(Product $product, Plan $plan): array
    {
        $nodes = $product->assistances()
            ->where('status', true)
            ->with(['values' => fn ($query) => $query
                ->where('status', true)
                ->where('pro_plan_id', $plan->id)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $this->flattenAssistanceNodes($nodes);
    }

    private function deductibleRows(Plan $plan): array
    {
        $nodes = PlanDeductible::on($plan->getConnectionName() ?? 'core')
            ->where('pro_plan_id', $plan->id)
            ->where('status', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $this->flattenDeductibleNodes($nodes);
    }

    private function flattenDeductibleNodes(Collection $nodes, ?int $parentId = null, string $prefix = ''): array
    {
        $rows = [];

        foreach ($nodes->where('parent_id', $parentId) as $node) {
            $nodeName = trim((string) ($node->event ?: $node->display_value));
            $name = implode(' - ', array_filter([$prefix, $nodeName]));

            if ($node->node_type === 'group') {
                array_push($rows, ...$this->flattenDeductibleNodes($nodes, (int) $node->id, $name));
                continue;
            }

            $rows[] = [
                'name' => $name,
                'limit' => trim((string) ($node->display_value ?: $node->event)),
            ];
        }

        return $rows;
    }

    private function planDocumentContext(Plan $plan): array
    {
        $netPremium = $plan->net_monthly_premium
            ?? $this->premiumFromDescription($plan->description, 'Prima neta anual por asegurado');
        $totalPremium = $plan->total_monthly_premium
            ?? $this->premiumFromDescription($plan->description, 'Prima total anual por asegurado');
        $scvsRate = (float) config('afs.cotizador_documents.costs.scvs_rate', 0.035);
        $farmerRate = (float) config('afs.cotizador_documents.costs.farmer_insurance_rate', 0.005);
        $scvsAmount = $netPremium === null ? null : round((float) $netPremium * $scvsRate, 2);
        $farmerAmount = $netPremium === null ? null : round((float) $netPremium * $farmerRate, 2);
        $issuanceFee = null;

        if ($netPremium !== null && $totalPremium !== null
            && config('afs.cotizador_documents.costs.issuance_fee_strategy') === 'reconcile_to_total') {
            $issuanceFee = round((float) $totalPremium - (float) $netPremium - $scvsAmount - $farmerAmount, 2);
        }

        return [
            'name' => $plan->name,
            'display_name' => preg_replace('/^PLAN\s+/iu', '', $plan->name),
            'description' => $plan->description,
            'net_monthly_premium' => $plan->net_monthly_premium,
            'total_monthly_premium' => $plan->total_monthly_premium,
            'net_premium' => $netPremium,
            'scvs_amount' => $scvsAmount,
            'farmer_insurance_amount' => $farmerAmount,
            'issuance_fee' => $issuanceFee,
            'total_premium' => $totalPremium,
        ];
    }

    private function premiumFromDescription(?string $description, string $label): ?float
    {
        if (! $description || ! preg_match('/'.preg_quote($label, '/').':\s*(?:USD\.?\s*)?([\d.,]+)/iu', $description, $matches)) {
            return null;
        }

        return (float) str_replace(',', '', $matches[1]);
    }

    private function flattenAssistanceNodes(Collection $nodes, ?int $parentId = null, string $prefix = ''): array
    {
        $rows = [];

        foreach ($nodes->where('parent_id', $parentId) as $node) {
            $nodeName = trim((string) ($node->assistance ?: $node->display_value));
            $name = implode(' - ', array_filter([$prefix, $nodeName]));

            if ($node->type === 'group') {
                array_push($rows, ...$this->flattenAssistanceNodes($nodes, (int) $node->id, $name));
                continue;
            }

            $value = $node->values->first();
            $rows[] = [
                'name' => $name,
                'limit' => $value ? $this->displayPlanValue($value) : (string) ($node->display_value ?? ''),
            ];
        }

        return $rows;
    }

    private function displayPlanValue(object $value): string
    {
        foreach (['display_value', 'description', 'amount', 'value'] as $attribute) {
            if (filled($value->{$attribute} ?? null)) {
                return (string) $value->{$attribute};
            }
        }

        if (($value->boolean_value ?? null) !== null) {
            return $value->boolean_value ? 'Sí' : 'No';
        }

        if (filled($value->min_value ?? null) || filled($value->max_value ?? null)) {
            return trim(($value->min_value ?? '').' - '.($value->max_value ?? ''), ' -');
        }

        return '';
    }

    private function formatDate(mixed $value): string
    {
        if (! filled($value)) {
            return '';
        }

        return $value instanceof \DateTimeInterface
            ? $value->format('d/m/Y')
            : \Illuminate\Support\Carbon::parse($value)->format('d/m/Y');
    }

    private function mapValues(array $context, array $fieldMap): array
    {
        $values = [];
        foreach ($fieldMap as $marker => $definition) {
            $values[$marker] = $this->resolveMappedValue($context, $definition);
        }

        return $values;
    }

    private function mapRows(array $context, array $rowMap): array
    {
        $rows = [];
        foreach ($rowMap as $marker => $definition) {
            $source = data_get($context, $definition['source'], []);
            $rows[$marker] = collect($source)->map(function (array $item) use ($definition): array {
                $row = [];
                foreach ($definition['columns'] ?? [] as $column => $columnDefinition) {
                    $row[$column] = $this->resolveMappedValue($item, $columnDefinition);
                }

                return $row;
            })->values()->all();
        }

        return $rows;
    }

    private function resolveMappedValue(array $context, array|string $definition): string
    {
        $definition = is_string($definition) ? ['source' => $definition] : $definition;
        $value = data_get($context, $definition['source'] ?? null);

        return $this->formatValue($value, $definition['format'] ?? 'text');
    }

    private function formatValue(mixed $value, string $format): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($format) {
            'date' => $value instanceof \DateTimeInterface
                ? $value->format('d/m/Y')
                : (\Illuminate\Support\Carbon::parse($value)->format('d/m/Y')),
            'currency_usd' => '$'.number_format((float) $value, 2, '.', ','),
            'currency_ec' => number_format((float) $value, 2, ',', '.'),
            'yes_no' => $value ? 'Sí' : 'No',
            default => is_scalar($value) || $value instanceof \Stringable ? (string) $value : '',
        };
    }

    private function renderHash(array $renderData): string
    {
        return hash('sha256', json_encode($renderData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
