<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Product\BillingFrequency;
use App\Models\Product\Channel;
use App\Models\Product\InsuranceType;
use App\Models\Product\Modality;
use App\Models\Product\Plan;
use App\Models\Product\PlanDeductible;
use App\Models\Product\PlanInsuredAmountRange;
use App\Models\Product\ProductAssistance;
use App\Models\Product\ProductCoverage;
use App\Models\Product\Product;
use App\Models\Product\Type;
use App\Services\FileService;
use App\Services\Products\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductController extends Controller
{
    private string $connectionName;

    private function selectConnection(Request $request): void
    {
        $requested = $request->query('connection', $request->input('connection'));
        abort_if($requested !== null && ! in_array($requested, ['core', 'mysql'], true), 404);
        $this->connectionName = $requested ?? config('database.default');
    }

    private function productService(): ProductService
    {
        return new ProductService($this->connectionName);
    }

    private function usesPublicReferences(): bool
    {
        return $this->productService()->usesPublicReferences();
    }

    private function routeConnection(): array
    {
        return $this->connectionName === config('database.default') ? [] : ['connection' => $this->connectionName];
    }

    private function productQuery()
    {
        return Product::on($this->connectionName);
    }

    private function localTable(string $table)
    {
        return DB::connection($this->connectionName)->table($table);
    }

    private function hasColumn(string $table, string $column): bool
    {
        return Schema::connection($this->connectionName)->hasColumn($table, $column);
    }

    public function index(Request $request)
    {
        $this->selectConnection($request);
        $filters = $this->listFilters($request);

        $usesPublicReferences = $this->productService()->usesPublicReferences();
        $productsQuery = $this->productQuery()->with(['insurer', 'ramo', 'channelNodes:id,name', 'type:id,name', 'modality:id,name', 'billingFrequency:id,name']);
        if (! $usesPublicReferences) {
            $productsQuery->select('pro_products.*')
                ->leftJoin('proveedores as insurers', 'insurers.id', '=', 'pro_products.insurer_id')
                ->leftJoin('ramos', 'ramos.id', '=', 'pro_products.ramo_id');
        }

        $products = $productsQuery
            ->when($filters['search'] !== null, function (Builder $query) use ($filters) {
                $search = $filters['search'];

                $query->where(function (Builder $where) use ($search) {
                    $where->where('pro_products.name', 'like', "%{$search}%")
                        ->orWhere('pro_products.identifier', 'like', "%{$search}%")
                        ->orWhere('pro_products.policy_number', 'like', "%{$search}%")
                        ->orWhere('pro_products.contractor', 'like', "%{$search}%")
                        ->orWhereIn($this->usesPublicReferences() ? 'pro_products.insurer_public_id' : 'pro_products.insurer_id', $this->productService()->idsMatching('proveedores', $search))
                        ->orWhereIn($this->usesPublicReferences() ? 'pro_products.ramo_public_id' : 'pro_products.ramo_id', $this->productService()->idsMatching('ramos', $search));
                });
            })
            ->when($filters['name'] !== null, fn (Builder $query) => $query->where('pro_products.name', 'like', "%{$filters['name']}%"))
            ->when($filters['insurer_id'], fn (Builder $query, array $ids) => $query->whereIn('pro_products.'.($usesPublicReferences ? 'insurer_public_id' : 'insurer_id'), $ids))
            ->when($filters['ramo_id'], fn (Builder $query, array $ids) => $query->whereIn('pro_products.'.($usesPublicReferences ? 'ramo_public_id' : 'ramo_id'), $ids))
            ->when($filters['policy_number'] !== null, fn (Builder $query) => $query->where('pro_products.policy_number', 'like', "%{$filters['policy_number']}%"))
            ->when($filters['valid_to_from'], fn (Builder $query, string $date) => $query->whereDate('pro_products.valid_to', '>=', $date))
            ->when($filters['valid_to_to'], fn (Builder $query, string $date) => $query->whereDate('pro_products.valid_to', '<=', $date))
            ->when($filters['status'], function (Builder $query, array $statuses) {
                $query->whereIn('pro_products.status', array_map(fn (string $status) => $status === '1', $statuses));
            })
            ->when($filters['sort_by'] === 'insurer_id' || $filters['sort_by'] === 'ramo_id', function (Builder $query) use ($filters, $usesPublicReferences) {
                $field = $filters['sort_by'] === 'insurer_id' ? 'insurer' : 'ramo';
                $table = $field === 'insurer' ? 'proveedores' : 'ramos';
                if ($usesPublicReferences) {
                    $ids = $this->productService()->orderedIds($table);
                    if ($ids !== []) {
                        $column = $field === 'insurer' ? 'insurer_public_id' : 'ramo_public_id';
                        $case = 'CASE '."pro_products.{$column} ".implode(' ', array_map(fn ($id, $index) => 'WHEN '.DB::connection($this->connectionName)->getPdo()->quote($id).' THEN '.$index, $ids, array_keys($ids))).' ELSE '.count($ids).' END';
                        $query->orderByRaw($case.' '.$filters['sort_direction']);
                    }
                } else {
                    $query->orderBy($field === 'insurer' ? 'insurers.name' : 'ramos.name', $filters['sort_direction']);
                }
            }, fn (Builder $query) => $query->orderBy($this->sortColumn($filters['sort_by']), $filters['sort_direction']))
            ->orderBy('pro_products.id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return Inertia::render('Products/Index', [
            'filters' => $filters,
            'products' => $products->through(fn (Product $product) => $this->serializeProductListItem($product)),
            'catalogs' => $this->catalogs(),
            'can' => $this->permissions($request),
            'connection' => $this->connectionName,
        ]);
    }

    private function listFilters(Request $request): array
    {
        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 10;
        }

        $sortDirection = strtolower((string) $request->input('sort_direction', 'asc')) === 'desc'
            ? 'desc'
            : 'asc';

        $sortBy = (string) $request->input('sort_by', 'name');
        if (! array_key_exists($sortBy, $this->sortableColumns())) {
            $sortBy = 'name';
        }

        return [
            'search' => $this->nullableString($request->input('search')),
            'name' => $this->nullableString($request->input('name')),
            'insurer_id' => $this->stringArrayFilter($request->input('insurer_id')),
            'ramo_id' => $this->stringArrayFilter($request->input('ramo_id')),
            'policy_number' => $this->nullableString($request->input('policy_number')),
            'valid_to_from' => $this->nullableString($request->input('valid_to_from') ?: $request->input('valid_to.from')),
            'valid_to_to' => $this->nullableString($request->input('valid_to_to') ?: $request->input('valid_to.to')),
            'status' => $this->stringArrayFilter($request->input('status'), ['0', '1']),
            'sort_by' => $sortBy,
            'sort_direction' => $sortDirection,
            'per_page' => $perPage,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value !== '' ? $value : null;
    }

    private function stringArrayFilter(mixed $value, ?array $allowed = null): ?array
    {
        if (is_array($value)) {
            $items = $value;
        } elseif ($value !== null && $value !== '') {
            $items = explode(',', (string) $value);
        } else {
            return null;
        }

        $items = array_values(array_filter(array_map(
            fn ($item) => trim((string) $item),
            $items
        ), fn (string $item) => $item !== ''));

        if ($allowed !== null) {
            $items = array_values(array_intersect($items, $allowed));
        }

        return $items !== [] ? $items : null;
    }

    private function intArrayFilter(mixed $value): ?array
    {
        $items = $this->stringArrayFilter($value);
        if ($items === null) {
            return null;
        }

        $ids = array_values(array_unique(array_filter(array_map(
            fn (string $item) => filter_var($item, FILTER_VALIDATE_INT),
            $items
        ), fn ($id) => $id !== false && $id > 0)));

        return $ids !== [] ? $ids : null;
    }

    private function sortColumn(string $sortBy): string
    {
        return $this->sortableColumns()[$sortBy] ?? 'pro_products.name';
    }

    private function sortableColumns(): array
    {
        return [
            'name' => 'pro_products.name',
            'identifier' => 'pro_products.identifier',
            'insurer_id' => 'insurers.name',
            'ramo_id' => 'ramos.name',
            'policy_number' => 'pro_products.policy_number',
            'valid_to' => 'pro_products.valid_to',
            'status' => 'pro_products.status',
        ];
    }

    public function create(Request $request)
    {
        $this->selectConnection($request);
        return Inertia::render('Products/Form', [
            'product' => null,
            'cloneSource' => null,
            'catalogs' => $this->catalogs(),
            'can' => $this->permissions($request),
            'connection' => $this->connectionName,
        ]);
    }

    public function store(Request $request, FileService $fileService)
    {
        $this->selectConnection($request);
        $data = $this->validatedData($request);
        $product = null;

        DB::connection($this->connectionName)->transaction(function () use ($data, &$product) {
            $product = $this->productQuery()->create($this->productPayload($data));
            $this->syncPlans($product, $data['plans']);
            $this->syncMatrices($product, $data);
        });

        $this->storeCreateDocuments($request, $product, $fileService);

        return redirect()->route('products.index', $this->routeConnection())->with('success', 'Producto guardado exitosamente.');
    }

    public function edit(Request $request, string $product)
    {
        $this->selectConnection($request);
        $product = $this->productQuery()->findOrFail($product);
        $product->load([
            'plans.insuredAmountRanges',
            'plans.deductibles',
            'coverages.values',
            'assistances.values',
            'document.file',
            'documents.file',
        ]);

        return Inertia::render('Products/Form', [
            'product' => $this->serializeProduct($product),
            'cloneSource' => null,
            'catalogs' => $this->catalogs(),
            'can' => $this->permissions($request),
            'connection' => $this->connectionName,
        ]);
    }

    public function duplicate(Request $request, string $product)
    {
        $this->selectConnection($request);
        $product = $this->productQuery()->findOrFail($product);
        $product->load([
            'plans.insuredAmountRanges',
            'plans.deductibles',
            'coverages.values',
            'assistances.values',
        ]);

        return Inertia::render('Products/Form', [
            'product' => null,
            'cloneSource' => $this->serializeProduct($product, includeDocument: false),
            'catalogs' => $this->catalogs(),
            'can' => $this->permissions($request),
            'connection' => $this->connectionName,
        ]);
    }

    public function update(Request $request, string $product)
    {
        $this->selectConnection($request);
        $product = $this->productQuery()->findOrFail($product);
        $data = $this->validatedData($request, $product);

        DB::connection($this->connectionName)->transaction(function () use ($product, $data) {
            $product->update($this->productPayload($data));
            $product->coverages()->delete();
            $product->assistances()->delete();
            $this->syncPlans($product, $data['plans']);
            $this->syncMatrices($product, $data);
        });

        return redirect()->route('products.index', $this->routeConnection())->with('success', 'Producto actualizado correctamente.');
    }

    public function destroy(Request $request, string $product, FileService $fileService)
    {
        $this->selectConnection($request);
        $product = $this->productQuery()->findOrFail($product);
        $product->load('documents.file');
        foreach ($product->documents as $document) {
            if ($document->file) {
                $fileService->delete($document->file);
            }
        }

        $product->delete();

        return redirect()->route('products.index', $this->routeConnection())->with('success', 'Producto eliminado correctamente.');
    }

    private function validatedData(Request $request, ?Product $product = null): array
    {
        $isAssistanceProgram = Type::on($this->connectionName)
        ->whereKey($request->input('pro_type_id'))
        ->where('slug', 'programa-de-asistencia')
        ->exists();
        
        $usesPublicReferences = $this->usesPublicReferences();
        $masterConnection = $usesPublicReferences ? 'core' : $this->connectionName;
        $masterKey = $usesPublicReferences ? 'public_id' : 'id';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'identifier' => ['required', 'string', 'max:100', Rule::unique($this->connectionName.'.pro_products', 'identifier')->ignore($product?->id)],
            'contractor' => ['nullable', 'string', 'max:255'],
            'insurer_id' => ['required', $usesPublicReferences ? 'uuid' : 'integer', Rule::exists($masterConnection.'.proveedores', $masterKey)],
            'prestador_id' => ['nullable', $usesPublicReferences ? 'uuid' : 'integer', Rule::exists($masterConnection.'.proveedores', $masterKey)],
            'provider_branch' => ['nullable', 'string', Rule::in(collect(config('products.provider_branches', []))->pluck('slug')->all())],
            'ramo_id' => [$isAssistanceProgram ? 'nullable' : 'required', $usesPublicReferences ? 'uuid' : 'integer', Rule::exists($masterConnection.'.ramos', $masterKey)],
            'policy_number' => ['required', 'string', 'max:100'],
            'pro_type_id' => ['required', 'integer', Rule::exists($this->connectionName.'.pro_types', 'id')],
            'pro_modality_id' => ['required', 'integer', Rule::exists($this->connectionName.'.pro_modalities', 'id')],
            'pro_billing_frequency_id' => ['nullable', 'integer', Rule::exists($this->connectionName.'.pro_billing_frequencies', 'id')],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'commercialization_date' => ['nullable', 'date'], 'contact_info' => ['nullable', 'string', 'max:255'],
            'channel_commission' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'assistance_commission' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'gs_commission' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'gs_renewal_commission' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'percentage_on_net_premium' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'percentage_on_subtotal' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'commission_input' => ['nullable', 'array'],
            'commission_input.*.mode' => ['nullable', 'string', Rule::in(collect(config('products.commission_input_modes', []))->pluck('slug')->all())],
            'commission_input.*.basis' => ['nullable', 'string'],
            'commission_input.channel.incendio' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'commission_input.channel.terremoto' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'commission_input.gs.incendio' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'commission_input.gs.terremoto' => ['nullable', 'numeric', 'min:0', 'max:9999.9999'],
            'policy_document' => ['nullable', 'file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg'],
            'annex_documents' => ['nullable', 'array'],
            'annex_documents.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg'],
            'status' => ['boolean'],
            'is_masive_card' => ['boolean'],
            'plans' => ['required', 'array', 'min:1'], 'plans.*.id' => ['nullable', 'integer'],
            'plans.*.name' => ['required', 'string', 'max:255'],
            'plans.*.description' => ['nullable', 'string'],
            'plans.*.net_monthly_premium' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'plans.*.total_monthly_premium' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'plans.*.other_charges_without_vat' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'plans.*.other_charges_with_vat' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'plans.*.insured_amount_ranges' => ['nullable', 'array'],
            'plans.*.deductibles' => ['nullable', 'array'],
            'coverages' => ['nullable', 'array'], 'assistances' => ['nullable', 'array'],
        ]);

        $data['commission_input'] = $this->normalizedCommissionInput($data['commission_input'] ?? null);

        $planIds = collect($data['plans'])->pluck('id')->filter()->map(fn ($id): int => (int) $id);
        if ($planIds->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['plans' => 'Un plan existente aparece más de una vez.']);
        }
        if ($planIds->isNotEmpty() && (! $product || $product->plans()->whereIn('id', $planIds)->count() !== $planIds->count())) {
            throw ValidationException::withMessages(['plans' => 'Uno de los planes enviados no pertenece a este producto.']);
        }

        $names = collect($data['plans'])->pluck('name')->map(fn ($name) => mb_strtolower(trim((string) $name)));
        if ($names->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['plans' => 'No se pueden repetir nombres de planes en el mismo producto.']);
        }

        $errors = [];
        $planCount = count($data['plans']);
        $data['coverages'] = $this->normalizeMatrixNodes($data['coverages'] ?? [], 'coverage', $planCount, 'coverages', $errors);
        $data['assistances'] = $this->normalizeMatrixNodes($data['assistances'] ?? [], 'assistance', $planCount, 'assistances', $errors);

        foreach ($data['plans'] as $planIndex => &$plan) {
            $plan['insured_amount_ranges'] = $this->normalizePlanDetailNodes(
                $plan['insured_amount_ranges'] ?? [],
                'range',
                $planIndex,
                "plans.{$planIndex}.insured_amount_ranges",
                $errors,
            );
            $plan['deductibles'] = $this->normalizePlanDetailNodes(
                $plan['deductibles'] ?? [],
                'deductible',
                $planIndex,
                "plans.{$planIndex}.deductibles",
                $errors,
            );
        }
        unset($plan);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $data['status'] = (bool) ($data['status'] ?? true);
        $data['is_masive_card'] = (bool) ($data['is_masive_card'] ?? false);
        foreach (['valid_from', 'valid_to', 'commercialization_date'] as $dateField) {
            if (($data[$dateField] ?? null) === '') {
                $data[$dateField] = null;
            }
        }
        return $data;
    }

    private function normalizePlanDetailNodes(
        array $nodes,
        string $detailType,
        int $planIndex,
        string $path,
        array &$errors,
        ?int $inheritedInsuranceTypeId = null,
        int $depth = 0,
    ): array {
        if ($depth >= 20) {
            $errors[$path] = 'La jerarquía no puede superar 20 niveles.';
            return [];
        }

        $normalized = [];
        foreach ($nodes as $index => $node) {
            $nodePath = "{$path}.{$index}";
            if (! is_array($node)) {
                $errors[$nodePath] = 'El elemento no tiene un formato válido.';
                continue;
            }

            $type = $node['type'] ?? $detailType;
            if (! in_array($type, ['group', $detailType], true)) {
                $errors["{$nodePath}.type"] = 'Tipo de nodo no válido.';
                continue;
            }

            $hasInsuranceType = array_key_exists('pro_insurance_type_id', $node);
            $rawInsuranceTypeId = $hasInsuranceType ? $node['pro_insurance_type_id'] : $inheritedInsuranceTypeId;
            $insuranceTypeId = ($rawInsuranceTypeId === '' || $rawInsuranceTypeId === null)
                ? null
                : (filter_var($rawInsuranceTypeId, FILTER_VALIDATE_INT) !== false ? (int) $rawInsuranceTypeId : null);

            if ($rawInsuranceTypeId !== null && $rawInsuranceTypeId !== '' && $insuranceTypeId === null) {
                $errors["{$nodePath}.pro_insurance_type_id"] = 'Tipo de seguro no válido.';
            } elseif ($insuranceTypeId !== null && ! $this->localTable('pro_insurance_types')->where('id', $insuranceTypeId)->exists()) {
                $errors["{$nodePath}.pro_insurance_type_id"] = 'El tipo de seguro seleccionado no existe.';
            }

            if ($depth > 0 && $hasInsuranceType && $insuranceTypeId !== $inheritedInsuranceTypeId) {
                $errors["{$nodePath}.pro_insurance_type_id"] = 'Los elementos de un grupo deben conservar el mismo tipo de seguro.';
            }

            $item = [
                'id' => isset($node['id']) && filter_var($node['id'], FILTER_VALIDATE_INT) !== false
                    ? (int) $node['id']
                    : null,
                'type' => $type,
                'pro_insurance_type_id' => $insuranceTypeId,
                'display_value' => trim((string) ($node['display_value'] ?? '')),
            ];
            if (isset($node['id']) && $item['id'] === null) {
                $errors["{$nodePath}.id"] = 'El identificador del detalle no es válido.';
            }

            if ($type === 'group') {
                if (blank($item['display_value'])) {
                    $errors["{$nodePath}.display_value"] = 'Ingrese el nombre del grupo.';
                }
                $children = $node['children'] ?? [];
                if (! is_array($children)) {
                    $errors["{$nodePath}.children"] = 'Los elementos del grupo no tienen un formato válido.';
                    $children = [];
                }
                $item['children'] = $this->normalizePlanDetailNodes(
                    $children,
                    $detailType,
                    $planIndex,
                    "{$nodePath}.children",
                    $errors,
                    $insuranceTypeId,
                    $depth + 1,
                );
                $normalized[] = $item;
                continue;
            }

            if ($detailType === 'range') {
                $min = $node['min_amount'] ?? null;
                $max = $node['max_amount'] ?? null;
                $rate = $node['net_rate'] ?? null;
                foreach (['min_amount' => $min, 'max_amount' => $max, 'net_rate' => $rate] as $key => $value) {
                    if ($value !== null && $value !== '' && (! is_numeric($value) || (float) $value < 0 || ($key === 'net_rate' && (float) $value > 9999.9999))) {
                        $errors["{$nodePath}.{$key}"] = 'Ingrese un valor numérico válido.';
                    }
                }
                if (($min === null || $min === '') && ($max === null || $max === '') && blank($item['display_value'])) {
                    $errors["{$nodePath}.display_value"] = 'Ingrese un rango o su valor visible.';
                }
                if (is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
                    $errors["{$nodePath}.max_amount"] = 'El máximo debe ser mayor o igual al mínimo.';
                }
                $item += [
                    'min_amount' => is_numeric($min) ? $min : null,
                    'max_amount' => is_numeric($max) ? $max : null,
                    'net_rate' => is_numeric($rate) ? $rate : null,
                ];
            } else {
                if (blank($node['event'] ?? null)) {
                    $errors["{$nodePath}.event"] = 'Ingrese el evento del deducible.';
                }
                foreach (['claim_percentage', 'insured_value_percentage', 'minimum_amount'] as $key) {
                    $value = $node[$key] ?? null;
                    $maxValue = $key === 'minimum_amount' ? null : 9999.9999;
                    if ($value !== null && $value !== '' && (! is_numeric($value) || (float) $value < 0 || ($maxValue !== null && (float) $value > $maxValue))) {
                        $errors["{$nodePath}.{$key}"] = 'Ingrese un valor numérico válido.';
                    }
                }
                if (! in_array($node['calculation_rule'] ?? null, [null, '', 'max'], true)) {
                    $errors["{$nodePath}.calculation_rule"] = 'Regla de cálculo no válida.';
                }
                $item += [
                    'event' => trim((string) ($node['event'] ?? '')),
                    'claim_percentage' => is_numeric($node['claim_percentage'] ?? null) ? $node['claim_percentage'] : null,
                    'insured_value_percentage' => is_numeric($node['insured_value_percentage'] ?? null) ? $node['insured_value_percentage'] : null,
                    'minimum_amount' => is_numeric($node['minimum_amount'] ?? null) ? $node['minimum_amount'] : null,
                    'calculation_rule' => $node['calculation_rule'] ?? null,
                ];
            }

            $normalized[] = $item;
        }

        return $normalized;
    }

    private function normalizeMatrixNodes(array $nodes, string $entity, int $planCount, string $path, array &$errors): array
    {
        $leafType = $entity === 'coverage' ? 'coverage' : 'assistance';
        $labelKey = $entity === 'coverage' ? 'description' : 'assistance';
        $normalized = [];

        foreach ($nodes as $index => $node) {
            $nodePath = "{$path}.{$index}";
            $type = $node['type'] ?? $leafType;
            if (! in_array($type, ['group', $leafType], true)) {
                $errors["{$nodePath}.type"] = 'Tipo de nodo no válido.';
                continue;
            }
            if (blank($node[$labelKey] ?? null)) {
                $errors["{$nodePath}.{$labelKey}"] = 'El nombre es obligatorio.';
            }

            $item = [
                'type' => $type,
                $labelKey => trim((string) ($node[$labelKey] ?? '')),
                'display_value' => $node['display_value'] ?? null,
            ];
            if ($type === 'group') {
                $item['children'] = $this->normalizeMatrixNodes($node['children'] ?? [], $entity, $planCount, "{$nodePath}.children", $errors);
            } else {
                $values = $node['values'] ?? [];
                if (count($values) !== $planCount) {
                    $errors["{$nodePath}.values"] = 'Debe existir un valor por plan.';
                }
                $item['values'] = array_map(fn ($value, $valueIndex) => $this->normalizeTypedValue($value, $entity, "{$nodePath}.values.{$valueIndex}", $errors), array_values($values), array_keys(array_values($values)));
            }
            $normalized[] = $item;
        }

        return $normalized;
    }

    private function normalizeTypedValue(mixed $value, string $entity, string $path, array &$errors): array
    {
        $value = is_array($value) ? $value : [];
        $type = $value['value_type'] ?? 'text';
        $allowed = ['amount', 'up_to', 'range', 'annual_aggregate', 'boolean', 'not_applicable', 'text'];
        if (! in_array($type, $allowed, true)) {
            $errors["{$path}.value_type"] = 'Tipo de valor no válido.';
        }
        $amount = $value['amount'] ?? null;
        $min = $value['min_value'] ?? null;
        $max = $value['max_value'] ?? null;
        if (in_array($type, ['amount', 'up_to'], true) && ! is_numeric($amount)) {
            $errors["{$path}.amount"] = 'Ingrese el monto.';
        }
        if ($type === 'annual_aggregate') {
            if (! is_numeric($amount) || (float) $amount < 0) {
                $errors["{$path}.amount"] = 'Ingrese un límite por evento válido.';
            }
            if (! is_numeric($max) || (float) $max < 0) {
                $errors["{$path}.max_value"] = 'Ingrese un límite anual válido.';
            }
        }
        if ($type === 'range' && (! is_numeric($min) && ! is_numeric($max))) {
            $errors["{$path}.min_value"] = 'Ingrese al menos un límite.';
        }
        if ($type === 'range' && is_numeric($min) && is_numeric($max) && (float) $min > (float) $max) {
            $errors["{$path}.max_value"] = 'El máximo debe ser mayor o igual al mínimo.';
        }
        $booleanValue = $type === 'boolean'
            ? filter_var($value['boolean_value'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;
        if ($type === 'boolean' && $booleanValue === null) $errors["{$path}.boolean_value"] = 'Seleccione Sí o No.';

        return [
            'value_type' => $type,
            'display_value' => $value['display_value'] ?? null,
            'description' => $entity === 'assistance' ? ($value['description'] ?? null) : null,
            'amount' => is_numeric($amount) ? $amount : null,
            'min_value' => is_numeric($min) ? $min : null,
            'max_value' => is_numeric($max) ? $max : null,
            'boolean_value' => $booleanValue,
        ];
    }

    private function normalizedCommissionInput(mixed $input): ?array
    {
        if (! is_array($input)) {
            return null;
        }

        $modes = collect(config('products.commission_input_modes', []))->pluck('slug');
        $bases = collect(config('products.commission_bases', []))->pluck('slug');
        $sections = collect(config('products.commission_sections', []))->pluck('slug');
        $splitSections = ['channel', 'gs'];
        $amountMode = 'amount';
        $clean = [];

        foreach ($input as $slug => $row) {
            if (! $sections->contains($slug) || ! is_array($row)) {
                continue;
            }

            $mode = (string) ($row['mode'] ?? '');
            $mode = $modes->contains($mode) ? $mode : (string) $modes->first();
            $basis = $row['basis'] ?? null;
            $basis = is_string($basis) && $bases->contains($basis) ? $basis : null;

            $clean[$slug] = [
                'mode' => $mode,
                'basis' => $mode === $amountMode ? null : ($basis ?: (string) $bases->first()),
            ];

            if (in_array((string) $slug, $splitSections, true)) {
                $clean[$slug]['incendio'] = $this->nullableCommissionPercent($row['incendio'] ?? null);
                $clean[$slug]['terremoto'] = $this->nullableCommissionPercent($row['terremoto'] ?? null);
            }
        }

        return $clean ?: null;
    }

    private function nullableCommissionPercent(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return $number < 0 ? null : $number;
    }

    private function storeCreateDocuments(Request $request, Product $product, FileService $fileService): void
    {
        $this->attachCreateDocument($request, $product, $fileService, $request->file('policy_document'), 'poliza');

        foreach ($request->file('annex_documents', []) ?? [] as $annex) {
            $this->attachCreateDocument($request, $product, $fileService, $annex, 'anexo');
        }
    }

    private function attachCreateDocument(Request $request, Product $product, FileService $fileService, mixed $upload, string $type): void
    {
        if (! $upload) {
            return;
        }

        $file = $fileService->store('products', $product, $upload, metadata: [
            'document_type' => $type,
        ]);

        $documentData = [
            'file_id' => $file->id,
            'document_type' => $type,
            'created_by' => $this->usesPublicReferences() ? null : $request->user()?->id,
        ];
        if ($this->hasColumn('pro_product_files', 'created_by_user_uuid')) {
            $documentData['created_by_user_uuid'] = $this->usesPublicReferences() ? $request->user()?->uuid : null;
        }
        $product->documents()->create($documentData);
    }

    private function productPayload(array $data): array
    {
        $payload = collect($data)
            ->only([
                'name',
                'identifier',
                'contractor',
                'insurer_id',
                'prestador_id',
                'provider_branch',
                'ramo_id',
                'policy_number',
                'pro_type_id',
                'pro_modality_id',
                'pro_billing_frequency_id',
                'valid_from',
                'valid_to',
                'commercialization_date',
                'contact_info',
                'channel_commission',
                'assistance_commission',
                'gs_commission',
                'gs_renewal_commission',
                'percentage_on_net_premium',
                'percentage_on_subtotal',
                'commission_input',
                'status',
                'is_masive_card',
            ])
            ->all();

        if ($this->usesPublicReferences()) {
            $payload['insurer_public_id'] = $data['insurer_id'] ?? null;
            $payload['prestador_public_id'] = $data['prestador_id'] ?? null;
            $payload['ramo_public_id'] = $data['ramo_id'] ?? null;
            $payload['insurer_id'] = null;
            $payload['prestador_id'] = null;
            $payload['ramo_id'] = null;
        } elseif ($this->hasColumn('pro_products', 'insurer_public_id')) {
            $payload['insurer_public_id'] = null;
            $payload['prestador_public_id'] = null;
            $payload['ramo_public_id'] = null;
        }

        return $payload;
    }

    private function syncPlans(Product $product, array $plans): void
    {
        $retainedPlanIds = [];

        foreach ($plans as $planIndex => $planData) {
            $payload = [
                'name' => $planData['name'],
                'description' => $planData['description'] ?? null,
                'net_monthly_premium' => $planData['net_monthly_premium'] ?? null,
                'total_monthly_premium' => $planData['total_monthly_premium'] ?? null,
                'other_charges_without_vat' => $planData['other_charges_without_vat'] ?? null,
                'other_charges_with_vat' => $planData['other_charges_with_vat'] ?? null,
                'sort_order' => $planIndex + 1,
                'status' => true,
            ];

            $plan = isset($planData['id'])
                ? $product->plans()->whereKey($planData['id'])->first()
                : null;

            if (isset($planData['id']) && ! $plan) {
                throw ValidationException::withMessages([
                    'plans' => 'Uno de los planes enviados ya no pertenece a este producto.',
                ]);
            }

            if ($plan) {
                $plan->update($payload);
            } else {
                $plan = $product->plans()->create($payload);
            }

            $retainedPlanIds[] = $plan->id;
            $this->syncPlanDetails($plan, $planData);
        }

        $removedPlans = $product->plans()->whereNotIn('id', $retainedPlanIds)->get();
        foreach ($removedPlans as $removedPlan) {
            if ($this->hasQuotationsForPlan($removedPlan->id)) {
                throw ValidationException::withMessages([
                    'plans' => "No se puede quitar el plan {$removedPlan->name}: ya está asociado a cotizaciones.",
                ]);
            }

            $removedPlan->delete();
        }
    }

    private function syncMatrices(Product $product, array $data): void
    {
        $plans = $product->plans()->get()->values();

        $this->syncMatrixNodes($product, $plans, $data['coverages'], 'coverage');
        $this->syncMatrixNodes($product, $plans, $data['assistances'], 'assistance');
    }

    private function syncMatrixNodes(Product $product, $plans, array $nodes, string $entity, ?int $parentId = null): void
    {
        $relation = $entity === 'coverage' ? $product->coverages() : $product->assistances();
        $labelKey = $entity === 'coverage' ? 'description' : 'assistance';
        foreach ($nodes as $index => $node) {
            $model = $relation->create([
                'parent_id' => $parentId, 'type' => $node['type'], $labelKey => $node[$labelKey],
                'display_value' => $node['display_value'], 'sort_order' => $index + 1, 'status' => true,
            ]);
            if ($node['type'] === 'group') {
                $this->syncMatrixNodes($product, $plans, $node['children'], $entity, $model->id);
                continue;
            }
            foreach ($plans as $planIndex => $plan) {
                $value = $node['values'][$planIndex];
                $payload = [
                    'pro_plan_id' => $plan->id, 'value_type' => $value['value_type'],
                    'display_value' => $value['display_value'], 'amount' => $value['amount'],
                    'min_value' => $value['min_value'], 'max_value' => $value['max_value'],
                    'boolean_value' => $value['boolean_value'], 'status' => true,
                ];
                if ($entity === 'coverage') {
                    $model->values()->create([...$payload, 'value' => $value['amount']]);
                } else {
                    $model->values()->create([...$payload, 'description' => $value['description']]);
                }
            }
        }
    }

    private function syncPlanDetails(Plan $plan, array $data): void
    {
        $this->syncPlanDetailNodes($plan, $data['insured_amount_ranges'] ?? [], 'range');
        $this->syncPlanDetailNodes($plan, $data['deductibles'] ?? [], 'deductible');
    }

    private function syncPlanDetailNodes(Plan $plan, array $nodes, string $detailType, ?int $parentId = null): void
    {
        $relation = $detailType === 'range' ? $plan->insuredAmountRanges() : $plan->deductibles();
        $retainedIds = [];

        foreach ($nodes as $index => $node) {
            $isGroup = $node['type'] === 'group';
            $payload = [
                'node_type' => $isGroup ? 'group' : $detailType,
                'parent_id' => $parentId,
                'pro_insurance_type_id' => $node['pro_insurance_type_id'] ?? null,
                'display_value' => $node['display_value'],
                'sort_order' => $index + 1,
                'status' => true,
            ];

            if (! $isGroup && $detailType === 'range') {
                $payload += [
                    'min_amount' => $node['min_amount'],
                    'max_amount' => $node['max_amount'],
                    'net_rate' => $node['net_rate'],
                ];
            } elseif (! $isGroup) {
                $payload += [
                    'event' => $node['event'],
                    'claim_percentage' => $node['claim_percentage'],
                    'insured_value_percentage' => $node['insured_value_percentage'],
                    'minimum_amount' => $node['minimum_amount'],
                    'calculation_rule' => $node['calculation_rule'],
                ];
            }

            $model = isset($node['id'])
                ? $relation->where('parent_id', $parentId)->whereKey($node['id'])->first()
                : null;

            if (isset($node['id']) && ! $model) {
                throw ValidationException::withMessages([
                    'plans' => 'Uno de los detalles enviados no pertenece al plan correspondiente.',
                ]);
            }

            if ($model) {
                $model->update($payload);
            } else {
                $model = $relation->create($payload);
            }

            $retainedIds[] = $model->id;
            if ($isGroup) {
                $this->syncPlanDetailNodes($plan, $node['children'], $detailType, $model->id);
            } else {
                $this->syncPlanDetailNodes($plan, [], $detailType, $model->id);
            }
        }

        $removedNodes = $relation->where('parent_id', $parentId)
            ->when($retainedIds !== [], fn ($query) => $query->whereNotIn('id', $retainedIds))
            ->get();

        foreach ($removedNodes as $removedNode) {
            $subtreeIds = [$removedNode->id, ...$this->planDetailDescendantIds($plan, $detailType, $removedNode->id)];
            if ($detailType === 'range' && $this->hasQuotationsForInsuredAmountRanges($subtreeIds)) {
                throw ValidationException::withMessages([
                    'plans' => 'No se puede quitar un rango de suma asegurada asociado a cotizaciones.',
                ]);
            }

            $removedNode->delete();
        }
    }

    private function planDetailDescendantIds(Plan $plan, string $detailType, int $parentId): array
    {
        $relation = $detailType === 'range' ? $plan->insuredAmountRanges() : $plan->deductibles();
        $children = $relation->where('parent_id', $parentId)->get(['id', 'node_type']);
        $ids = $children->pluck('id')->map(fn ($id): int => (int) $id)->all();

        foreach ($children->where('node_type', 'group') as $child) {
            $ids = [...$ids, ...$this->planDetailDescendantIds($plan, $detailType, (int) $child->id)];
        }

        return $ids;
    }

    private function hasQuotationsForPlan(int $planId): bool
    {
        return Schema::connection($this->connectionName)->hasTable('cot_quotations')
            && Schema::connection($this->connectionName)->hasColumn('cot_quotations', 'plan_id')
            && DB::connection($this->connectionName)->table('cot_quotations')->where('plan_id', $planId)->exists();
    }

    private function hasQuotationsForInsuredAmountRanges(array $rangeIds): bool
    {
        return $rangeIds !== []
            && Schema::connection($this->connectionName)->hasTable('cot_quotations')
            && Schema::connection($this->connectionName)->hasColumn('cot_quotations', 'insured_amount_range_id')
            && DB::connection($this->connectionName)->table('cot_quotations')->whereIn('insured_amount_range_id', $rangeIds)->exists();
    }

    private function serializeDocument(?\App\Models\Product\ProductFile $document): ?array
    {
        if (! $document?->file) {
            return null;
        }

        return [
            'id' => $document->id,
            'document_type' => $document->document_type,
            'public_id' => $document->file->public_id,
            'original_name' => $document->file->original_name,
            'mime' => $document->file->mime,
            'size' => $document->file->size,
            'view_url' => route('products.documents.view', [...$this->routeConnection(), 'file' => $document->file->public_id]),
            'download_url' => route('products.documents.view', [
                ...$this->routeConnection(),
                'file' => $document->file->public_id,
                'download' => 1,
            ]),
        ];
    }

    private function serializeProductListItem(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'identifier' => $product->identifier,
            'contractor' => $product->contractor,
            'insurer' => $product->insurer?->only(['name']),
            'ramo' => $product->ramo?->only(['name', 'slug']),
            'policy_number' => $product->policy_number,
            'channels' => $product->channelNodes->map(fn ($channel) => $channel->only(['id', 'name']))->values()->all(),
            'valid_to' => $product->valid_to?->toDateString(),
            'status' => (bool) $product->status,
        ];
    }

    private function serializeProduct(Product $product, bool $includeDocument = true): array
    {
        if ($includeDocument) {
            $product->loadMissing(['document.file', 'documents.file']);
        }

        $plans = $product->plans->values();

        $serialized = [
            ...$product->only([
                'id',
                'name',
                'identifier',
                'contractor',
                'insurer_id',
                'prestador_id',
                'provider_branch',
                'ramo_id',
                'policy_number',
                'pro_type_id',
                'pro_modality_id',
                'pro_billing_frequency_id',
                'contact_info',
                'channel_commission',
                'assistance_commission',
                'gs_commission',
                'gs_renewal_commission',
                'percentage_on_net_premium',
                'percentage_on_subtotal',
                'commission_input',
                'status',
                'is_masive_card',
            ]),
            'document' => $includeDocument ? $this->serializeDocument($product->document) : null,
            'documents' => $includeDocument
                ? $product->documents->map(fn ($document) => $this->serializeDocument($document))->filter()->values()
                : [],
            'valid_from' => $product->valid_from?->toDateString(),
            'valid_to' => $product->valid_to?->toDateString(),
            'commercialization_date' => $product->commercialization_date?->toDateString(),
            'plans' => $plans->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'net_monthly_premium' => $plan->net_monthly_premium,
                'total_monthly_premium' => $plan->total_monthly_premium,
                'other_charges_without_vat' => $plan->other_charges_without_vat,
                'other_charges_with_vat' => $plan->other_charges_with_vat,
                'insured_amount_ranges' => $this->serializePlanDetailTree($plan->insuredAmountRanges, 'range'),
                'deductibles' => $this->serializePlanDetailTree($plan->deductibles, 'deductible'),
            ])->values(),
            'coverages' => $this->serializeMatrixTree($product->coverages, $plans, 'coverage'),
            'assistances' => $this->serializeMatrixTree($product->assistances, $plans, 'assistance'),
        ];

        if ($this->usesPublicReferences()) {
            $serialized['insurer_id'] = $product->insurer_public_id;
            $serialized['prestador_id'] = $product->prestador_public_id;
            $serialized['ramo_id'] = $product->ramo_public_id;
        }

        return $serialized;
    }

    private function serializeMatrixTree($nodes, $plans, string $entity): array
    {
        $nodesByParent = $nodes->groupBy(fn ($node) => $node->parent_id ?? 0);
        $labelKey = $entity === 'coverage' ? 'description' : 'assistance';
        $serialize = function ($parentId) use (&$serialize, $nodesByParent, $plans, $entity, $labelKey): array {
            return ($nodesByParent->get($parentId, collect()))->map(function ($node) use (&$serialize, $plans, $entity, $labelKey) {
                $result = [
                    'type' => $node->type,
                    $labelKey => $node->{$labelKey},
                    'display_value' => $node->display_value,
                ];
                if ($node->type === 'group') {
                    $result['children'] = $serialize($node->id);
                    return $result;
                }
                $result['values'] = $plans->map(function (Plan $plan) use ($node, $entity) {
                    $value = $node->values->firstWhere('pro_plan_id', $plan->id);
                    return [
                        'value_type' => $value?->value_type ?? 'text',
                        'display_value' => $value?->display_value,
                        'description' => $entity === 'assistance' ? $value?->description : null,
                        'amount' => $value?->amount,
                        'min_value' => $value?->min_value,
                        'max_value' => $value?->max_value,
                        'boolean_value' => $value?->boolean_value,
                    ];
                })->values()->all();
                return $result;
            })->values()->all();
        };

        return $serialize(0);
    }

    private function serializePlanDetailTree($nodes, string $detailType): array
    {
        $nodesByParent = $nodes->groupBy(fn ($node) => $node->parent_id ?? 0);
        $serialize = function ($parentId) use (&$serialize, $nodesByParent, $detailType): array {
            return $nodesByParent->get($parentId, collect())->map(function ($node) use (&$serialize, $detailType) {
                $result = [
                    'id' => $node->id,
                    'type' => $node->node_type ?: $detailType,
                    'pro_insurance_type_id' => $node->pro_insurance_type_id,
                    'display_value' => $node->display_value,
                ];
                if ($node->node_type === 'group') {
                    $result['children'] = $serialize($node->id);
                    return $result;
                }

                if ($detailType === 'range') {
                    $result += [
                        'min_amount' => $node->min_amount,
                        'max_amount' => $node->max_amount,
                        'net_rate' => $node->net_rate,
                    ];
                } else {
                    $result += [
                        'event' => $node->event,
                        'claim_percentage' => $node->claim_percentage,
                        'insured_value_percentage' => $node->insured_value_percentage,
                        'minimum_amount' => $node->minimum_amount,
                        'calculation_rule' => $node->calculation_rule,
                    ];
                }

                return $result;
            })->values()->all();
        };

        return $serialize(0);
    }

    private function ramoFamilyIds(): array
    {
        return $this->productService()->ramos()
            ->groupBy(fn ($ramo) => mb_strtoupper(trim(str_replace(["\t", "\n", "\r"], '', (string) $ramo->name))))
            ->map(fn ($rows) => $rows->pluck('id')->map(fn ($id) => $this->usesPublicReferences() ? (string) $id : (int) $id)->values()->all())
            ->all();
    }

    private function uniqueRamos()
    {
        $configured = collect(config('products.ramos', []));

        return $this->productService()->ramos()
            ->map(function ($ramo) use ($configured) {
                $normalized = $this->normalizedRamoLabel($ramo->name);
                $match = $configured->first(function (array $item) use ($normalized) {
                    $labels = collect([$item['name'] ?? '', ...($item['match_names'] ?? [])])
                        ->map(fn ($label) => $this->normalizedRamoLabel($label));

                    return $labels->contains($normalized);
                });

                return [
                    'id' => $ramo->id,
                    'name' => $match['name'] ?? $this->collapsedRamoName($ramo->name),
                    'slug' => $ramo->slug,
                ];
            })
            ->unique(fn (array $ramo) => $this->normalizedRamoLabel($ramo['name']))
            ->sortBy(fn (array $ramo) => $this->normalizedRamoLabel($ramo['name']))
            ->values();
    }

    private function collapsedRamoName(?string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(["\t", "\n", "\r"], ' ', (string) $value)));
    }

    private function normalizedRamoLabel(?string $value): string
    {
        return mb_strtoupper($this->collapsedRamoName($value));
    }

    private function sentenceCase(?string $value): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_strtolower(mb_substr($text, 1));
    }

    private function catalogs(): array
    {
        return [
            'insurers' => $this->productService()->providers(),
            'ramos' => $this->uniqueRamos(),
            // 'ramos' => Ramo::query()->orderBy('name')->get(['id', 'name', 'slug']),
            'types' => Type::on($this->connectionName)->where('status', true)->orderBy('name')->get(['id', 'name', 'slug']),
            'channels' => Channel::on($this->connectionName)
                ->where('status', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Channel $channel) => [
                    'id' => $channel->id,
                    'name' => $this->sentenceCase($channel->name),
                ]),
            'modalities' => Modality::on($this->connectionName)->where('status', true)->orderBy('name')->get(['id', 'name']),
            'billingFrequencies' => BillingFrequency::on($this->connectionName)->where('status', true)->orderBy('name')->get(['id', 'name']),
            'insuranceTypes' => InsuranceType::on($this->connectionName)
                ->with('ramo')
                ->where('status', true)
                ->orderBy('id')
                ->get($this->usesPublicReferences() ? ['id', 'ramo_public_id', 'name', 'slug'] : ['id', 'ramo_id', 'name', 'slug'])
                ->map(fn (InsuranceType $type) => [
                    'id' => $type->id,
                    'ramo_id' => $this->usesPublicReferences() ? $type->ramo_public_id : $type->ramo_id,
                    'name' => $type->name,
                    'slug' => $type->slug,
                    'ramo_name' => $type->ramo?->name,
                    'ramo_slug' => $type->ramo?->slug,
                ]),
            'ramoFamilyIds' => $this->ramoFamilyIds(),
            'rateBasis' => config('products.rate_basis'),
            'ramoAliases' => config('products.ramo_aliases', []),
            'tabs' => config('products.tabs', []),
            'detailGroups' => config('products.detail_groups', []),
            'providerBranches' => config('products.provider_branches', []),
            'documentTypes' => config('products.document_types', []),
            'commissionBases' => config('products.commission_bases', []),
            'commissionInputModes' => config('products.commission_input_modes', []),
            'commissionSections' => config('products.commission_sections', []),
        ];
    }

    private function permissions(Request $request): array
    {
        $user = $request->user();

        return [
            'create' => $user?->can('products.create') || $user?->hasRole('SuperAdmin'),
            'update' => $user?->can('products.update') || $user?->hasRole('SuperAdmin'),
            'delete' => $user?->can('products.delete') || $user?->hasRole('SuperAdmin'),
            'channels' => $user?->can('products.channels') || $user?->hasRole('SuperAdmin'),
        ];
    }

}
