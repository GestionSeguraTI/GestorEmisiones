<?php

namespace App\Http\Requests\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\General\GenCity;
use App\Models\General\GenProvince;
use App\Models\Vehicles\VehModel;
use App\Services\Vehicles\VehVehicleService;
use App\Services\Cotizador\CotizadorConnectionResolver;
use App\Support\TextNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateQuotationVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation
            && ($this->user()?->can('update', $quotation) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $credit = is_array($this->input('credit')) ? $this->input('credit') : [];
        $credit['requires_inspection'] = filter_var(
            $credit['requires_inspection'] ?? false,
            FILTER_VALIDATE_BOOLEAN,
        );
        $credit['includes_insurance'] = filter_var(
            $credit['includes_insurance'] ?? false,
            FILTER_VALIDATE_BOOLEAN,
        );
        $credit['includes_loss_of_profit'] = filter_var(
            $credit['includes_loss_of_profit'] ?? false,
            FILTER_VALIDATE_BOOLEAN,
        );
        $credit['operation_number'] = TextNormalizer::singleLine(
            $credit['operation_number'] ?? null,
        );

        $normalized = [
            'plate' => filled($this->input('plate'))
                ? mb_strtoupper(trim((string) $this->input('plate')))
                : null,
            'accessories' => collect($this->input('accessories', []))
                ->map(function (mixed $accessory): mixed {
                    if (! is_array($accessory)) {
                        return $accessory;
                    }

                    $accessory['description'] = TextNormalizer::singleLine(
                        $accessory['description'] ?? null,
                    );

                    return $accessory;
                })
                ->all(),
            'credit' => $credit,
        ];

        if ($this->has('is_new')) {
            $normalized['is_new'] = filter_var($this->input('is_new'), FILTER_VALIDATE_BOOLEAN);
        }

        if ($this->has('requires_device')) {
            $normalized['requires_device'] = filter_var(
                $this->input('requires_device'),
                FILTER_VALIDATE_BOOLEAN,
            );
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);
        $maxAccessoryLines = max(0, (int) config('credivehiculos.vehicle_accessories.max_lines', 0));
        $vehicleYearsBack = max(0, (int) config('credivehiculos.vehicle.years_back', 0));
        $maxTermYears = max(1, (int) config('credivehiculos.credit.max_term_years', 1));

        return [
            'brand_id'                       => ['required', 'integer', Rule::exists("{$connection}.veh_brands", 'id')->where('status', true)],
            'model_id'                       => ['required', 'integer', Rule::exists("{$connection}.veh_models", 'id')->where('status', true)],
            'province_id'                    => ['required', 'integer', Rule::exists("{$connection}.gen_provinces", 'id')->where('status', true)],
            'city_id'                        => ['required', 'integer', Rule::exists("{$connection}.gen_cities", 'id')->where('status', true)],
            'color_id'                       => ['required', 'integer', Rule::exists("{$connection}.veh_colors", 'id')->where('status', true)],
            'vehicle_type_id'                => ['required', 'integer', Rule::exists("{$connection}.veh_vehicle_types", 'id')->where('status', true)],
            'vehicle_use_id'                 => ['required', 'integer', Rule::exists("{$connection}.veh_vehicle_uses", 'id')->where('status', true)],
            'chassis'                        => ['required', 'string', 'max:100'],
            'cpn_ramv'                       => ['required', 'string', 'max:100'],
            'engine'                         => ['required', 'string', 'max:100'],
            'plate'                          => ['nullable', 'string', 'max:16'],
            'year'                           => ['required', 'integer', 'min:'.(now()->year - $vehicleYearsBack), 'max:'.(now()->year + 1)],
            'commercial_value'               => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'is_new'                         => ['required', 'boolean'],
            'requires_device'                => ['required', 'boolean'],
            'reference'                      => ['nullable', 'string', 'max:255'],
            'accessories'                    => ['sometimes', 'array', 'max:'.$maxAccessoryLines],
            'accessories.*.id'               => ['nullable', 'integer', 'distinct', "exists:{$connection}.veh_vehicle_accessories,id"],
            'accessories.*.description'      => ['required', 'string', 'max:255'],
            'accessories.*.value'            => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999.99'],
            'credit'                         => ['required', 'array'],
            'credit.insurance_type_id' => ['required', 'integer', Rule::exists('core.pro_insurance_types', 'id')->where('status', true)],
            'credit.plan_id' => ['required', 'integer', Rule::exists('core.pro_plans', 'id')->where('status', true)],
            'credit.credit_term_years'       => ['required', 'integer', 'min:1', 'max:'.$maxTermYears],
            'credit.requires_inspection'     => ['required', 'boolean'],
            'credit.province_id'             => ['required', 'integer', Rule::exists("{$connection}.gen_provinces", 'id')->where('status', true)],
            'credit.city_id'                 => ['required', 'integer', Rule::exists("{$connection}.gen_cities", 'id')->where('status', true)],
            'credit.includes_insurance'      => ['required', 'boolean'],
            'credit.includes_loss_of_profit' => ['required', 'boolean'],
            'credit.credit_date'             => ['required', 'date'],
            'credit.first_payment_date'      => ['required', 'date', 'after_or_equal:credit.credit_date'],
            'credit.credit_end_date'         => ['required', 'date'],
            'credit.concessionaire_id'       => ['nullable', 'integer', Rule::exists("{$connection}.veh_concessionaires", 'id')->where('status', true)],
            'credit.operation_number'        => ['nullable', 'string', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateModelBelongsToBrand($validator);
            $this->validateVehicleLocation($validator);
            $this->validateCreditLocation($validator);
            $this->validateAccessoryOwnership($validator);
            $this->validateAccessoryLimit($validator);
            $this->validateChassisAvailability($validator);
        });
    }

    public function attributes(): array
    {
        return [
            'brand_id'                       => 'marca',
            'model_id'                       => 'modelo',
            'province_id'                    => 'provincia',
            'city_id'                        => 'ciudad',
            'color_id'                       => 'color',
            'vehicle_type_id'                => 'tipo de vehículo',
            'vehicle_use_id'                 => 'uso del vehículo',
            'chassis'                        => 'chasis',
            'cpn_ramv'                       => 'CPN/RAMV',
            'engine'                         => 'motor',
            'plate'                          => 'placa',
            'year'                           => 'año',
            'commercial_value'               => 'valor casco',
            'is_new'                         => 'vehículo nuevo',
            'requires_device'                => 'requiere dispositivo',
            'reference'                      => 'referencia',
            'accessories'                    => 'accesorios',
            'accessories.*.description'      => 'descripción del accesorio',
            'accessories.*.value'            => 'valor del accesorio',
            'credit.insurance_type_id'       => 'tipo de seguro',
            'credit.credit_term_years'       => 'plazo del crédito',
            'credit.requires_inspection'     => 'requiere inspección',
            'credit.province_id'             => 'región',
            'credit.city_id'                 => 'ciudad',
            'credit.includes_insurance'      => 'incluir seguro',
            'credit.includes_loss_of_profit' => 'lucro cesante',
            'credit.credit_date'             => 'fecha del crédito',
            'credit.first_payment_date'      => 'fecha del primer pago',
            'credit.credit_end_date'         => 'fecha de fin del crédito',
            'credit.concessionaire_id'       => 'concesionario',
            'credit.operation_number'        => 'número de operación',
        ];
    }

    private function validateModelBelongsToBrand(Validator $validator): void
    {
        if (! $this->input('model_id') || ! $this->input('brand_id')) {
            return;
        }

        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);
        $matches = VehModel::on($connection)
            ->whereKey($this->input('model_id'))
            ->where('brand_id', $this->input('brand_id'))
            ->exists();

        if (! $matches) {
            $validator->errors()->add('model_id', 'El modelo seleccionado no pertenece a la marca indicada.');
        }
    }

    private function validateChassisAvailability(Validator $validator): void
    {
        $quotation = $this->route('quotation');
        $vehicleService = app(VehVehicleService::class);
        $existingQuotation = $vehicleService->findActiveQuotationWithChassis(
            (string) $this->input('chassis'),
            $quotation instanceof Quotation ? (int) $quotation->getKey() : null,
            app(CotizadorConnectionResolver::class)->fromRequest($this),
        );

        if ($existingQuotation) {
            $validator->errors()->add(
                'chassis',
                $vehicleService->chassisConflictMessage($existingQuotation),
            );
        }
    }

    private function validateVehicleLocation(Validator $validator): void
    {
        $provinceId = $this->input('province_id');
        $cityId = $this->input('city_id');

        if ($provinceId) {
            $isEcuador = GenProvince::on(app(CotizadorConnectionResolver::class)->fromRequest($this))
                ->whereKey($provinceId)
                ->whereHas('country', fn ($query) => $query->where('unidos_id', 1))
                ->exists();

            if (! $isEcuador) {
                $validator->errors()->add('province_id', 'La provincia seleccionada debe pertenecer a Ecuador.');
            }
        }

        if ($provinceId && $cityId) {
            $matches = GenCity::on(app(CotizadorConnectionResolver::class)->fromRequest($this))
                ->whereKey($cityId)
                ->where('province_id', $provinceId)
                ->exists();

            if (! $matches) {
                $validator->errors()->add('city_id', 'La ciudad seleccionada no pertenece a la provincia indicada.');
            }
        }
    }

    private function validateAccessoryOwnership(Validator $validator): void
    {
        $quotation = $this->route('quotation');
        $vehicleId = $quotation?->vehicle_id;

        foreach ($this->input('accessories', []) as $index => $accessory) {
            $accessoryId = is_array($accessory) ? ($accessory['id'] ?? null) : null;

            if (! $accessoryId) {
                continue;
            }

            $belongsToVehicle = $vehicleId && $quotation->vehicle()
                ->whereHas('accessories', fn ($query) => $query->whereKey($accessoryId))
                ->exists();

            if (! $belongsToVehicle) {
                $validator->errors()->add(
                    "accessories.{$index}.id",
                    'El accesorio seleccionado no pertenece al vehículo de esta cotización.',
                );
            }
        }
    }

    private function validateCreditLocation(Validator $validator): void
    {
        $provinceId = $this->input('credit.province_id');
        $cityId = $this->input('credit.city_id');

        if ($provinceId) {
            $isEcuador = GenProvince::on(app(CotizadorConnectionResolver::class)->fromRequest($this))
                ->whereKey($provinceId)
                ->whereHas('country', fn ($query) => $query->where('unidos_id', 1))
                ->exists();

            if (! $isEcuador) {
                $validator->errors()->add(
                    'credit.province_id',
                    'La región seleccionada debe pertenecer a Ecuador.',
                );
            }
        }

        if ($provinceId && $cityId) {
            $matches = GenCity::on(app(CotizadorConnectionResolver::class)->fromRequest($this))
                ->whereKey($cityId)
                ->where('province_id', $provinceId)
                ->exists();

            if (! $matches) {
                $validator->errors()->add(
                    'credit.city_id',
                    'La ciudad seleccionada no pertenece a la región indicada.',
                );
            }
        }
    }

    private function validateAccessoryLimit(Validator $validator): void
    {
        $commercialValue = $this->moneyToCents($this->input('commercial_value'));
        $accessoryValues = collect($this->input('accessories', []))
            ->map(fn ($accessory) => is_array($accessory)
                ? $this->moneyToCents($accessory['value'] ?? null)
                : null);

        if ($commercialValue === null || $accessoryValues->contains(null)) {
            return;
        }

        $percentage = max(0, (int) config(
            'credivehiculos.vehicle_accessories.max_percentage',
            0,
        ));

        if ($accessoryValues->sum() * 100 <= $commercialValue * $percentage) {
            return;
        }

        $message = str_replace(
            ':percentage',
            (string) $percentage,
            (string) config(
                'credivehiculos.vehicle_accessories.limit_message',
                'El valor total de los accesorios supera el límite permitido.',
            ),
        );

        $validator->errors()->add('accessories', $message);
    }

    private function moneyToCents(mixed $value): ?int
    {
        $value = trim((string) $value);

        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $matches)) {
            return null;
        }

        $decimals = str_pad($matches[2] ?? '', 2, '0');

        return ((int) $matches[1] * 100) + (int) $decimals;
    }
}
