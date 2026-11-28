<?php

namespace App\Http\Requests\CrediVehiculos;

use App\Models\General\GenCity;
use App\Models\General\GenProvince;
use App\Models\General\GenPaymentMethod;
use App\Models\CrediVehiculos\Quotation;
use App\Models\Product\Product;
use App\Services\AgencyService;
use App\Services\Cotizador\CotizadorConnectionResolver;
use App\Services\Cotizador\CotizadorProductService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cotizador.view') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'payer_is_owner' => filter_var($this->input('payer_is_owner'), FILTER_VALIDATE_BOOLEAN),
        ]);

        if ($this->hasConfiguredSection('insurability')) {
            $insurability = is_array($this->input('insurability')) ? $this->input('insurability') : [];
            $hasConditions = filter_var($insurability['has_conditions'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $this->merge([
                'insurability' => [
                    ...$insurability,
                    'has_conditions' => $hasConditions,
                    'details' => $hasConditions ? ($insurability['details'] ?? []) : [],
                ],
            ]);
        }
    }

    public function rules(): array
    {
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);

        $rules = array_merge(
            [
                'replace_existing' => ['sometimes', 'boolean'],
                'payer_is_owner'    => ['required', 'boolean'],
                'agency_id'         => ['required', 'integer', "exists:{$connection}.agencies,id"],
                'payment_method_id' => [
                    'required',
                    'integer',
                    Rule::exists("{$connection}.gen_payment_methods", 'id')->where('status', true),
                ],
                'owner' => ['required', 'array'],
                'payer' => [$this->boolean('payer_is_owner') ? 'nullable' : 'required', 'array'],
            ],
            $this->personRules('owner', true),
            $this->personRules('payer', ! $this->boolean('payer_is_owner')),
        );

        if ($this->requiresAccountDetails($connection)) {
            $rules = array_merge($rules, [
                'payment_account_type' => ['required', 'string', 'in:AHO'],
                'payment_account_number' => ['required', 'string', 'max:40', 'regex:/^[0-9]+$/'],
            ]);
        } else {
            $rules = array_merge($rules, [
                'payment_account_type' => ['nullable', 'string', 'in:AHO'],
                'payment_account_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9]+$/'],
            ]);
        }

        if ($this->hasConfiguredSection('beneficiaries')) {
            $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);
            $rules = array_merge($rules, [
                'beneficiaries' => ['sometimes', 'array', 'max:'.max(1, (int) config('credivehiculos.beneficiaries.max_count', 5))],
                'beneficiaries.*.client' => ['required', 'array'],
                'beneficiaries.*.client.id' => ['nullable', 'integer', "exists:{$connection}.clients,id"],
                'beneficiaries.*.client.identification_type_id' => ['required', 'integer', "exists:{$connection}.gen_document_types,id"],
                'beneficiaries.*.client.identification' => ['required', 'string', 'max:20', 'distinct'],
                'beneficiaries.*.client.first_name' => ['required', 'string', 'max:100'],
                'beneficiaries.*.client.first_surname' => ['required', 'string', 'max:100'],
                'beneficiaries.*.client.birth_date' => ['required', 'date', 'before_or_equal:today'],
                'beneficiaries.*.client.gender_id' => ['required', 'integer', "exists:{$connection}.gen_genders,id"],
                'beneficiaries.*.client.phone' => ['required', 'digits:10'],
                'beneficiaries.*.client.residence_address' => ['required', 'string', 'max:255'],
                'beneficiaries.*.participation_percentage' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'lte:100'],
                'beneficiaries.*.kinship' => ['required', 'string', Rule::in((array) config('credivehiculos.beneficiaries.kinships', []))],
            ]);
        }

        if ($this->hasConfiguredSection('insurability')) {
            $hasConditions = $this->boolean('insurability.has_conditions');
            $detailRequirement = $hasConditions ? 'required' : 'nullable';
            $detailRules = $hasConditions
                ? ['required', 'array', 'min:1', 'max:1']
                : ['sometimes', 'array', 'max:1'];

            $rules = array_merge($rules, [
                'insurability' => ['required', 'array'],
                'insurability.has_conditions' => ['required', 'boolean'],
                'insurability.details' => $detailRules,
                'insurability.details.*.condition_description' => [$detailRequirement, 'string', 'max:2000'],
                'insurability.details.*.doctor_name' => [$detailRequirement, 'string', 'max:255'],
                'insurability.details.*.diagnosis_date' => [$detailRequirement, 'date', 'before_or_equal:today'],
            ]);
        }

        return $rules;
    }

    private function requiresAccountDetails(string $connection): bool
    {
        if ($connection !== 'mysql' || ! $this->filled('payment_method_id')) {
            return false;
        }

        return GenPaymentMethod::on('mysql')
            ->whereKey((int) $this->input('payment_method_id'))
            ->where('slug', 'pago-a-cuentas')
            ->exists();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validatePersonHierarchy($validator, 'owner');

            if (! $this->boolean('payer_is_owner')) {
                $this->validatePersonHierarchy($validator, 'payer');
            }

            if ($this->hasConfiguredSection('beneficiaries')) {
                $this->validateBeneficiarySet($validator);
            }

            $this->validateAgencyAssignment($validator);
        });
    }

    private function validateAgencyAssignment(Validator $validator): void
    {
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);
        if ($connection !== 'mysql' || $validator->errors()->has('agency_id')) {
            return;
        }

        $quotation = $this->route('quotation');
        $asOf = $quotation instanceof Quotation
            ? $quotation->created_at?->toDateString()
            : null;

        if (! app(AgencyService::class)->userCanSelect(
            (int) $this->input('agency_id'),
            'mysql',
            $asOf,
        )) {
            $validator->errors()->add(
                'agency_id',
                'La agencia no está asignada a tu ejecutivo en la fecha de la cotización.',
            );
        }
    }

    public function attributes(): array
    {
        return [
            'agency_id'                    => 'agencia',
            'payment_method_id'            => 'forma de pago',
            'payment_account_type'         => 'tipo de cuenta',
            'payment_account_number'       => 'número de cuenta',
            'owner.identification_type_id' => 'tipo de identificación del propietario',
            'owner.identification'         => 'identificación del propietario',
            'owner.first_name'             => 'primer nombre del propietario',
            'owner.first_surname'          => 'primer apellido del propietario',
            'owner.birth_date'             => 'fecha de nacimiento del propietario',
            'owner.residence_address'      => 'dirección de residencia del propietario',
            'owner.residence_province_id'  => 'provincia de residencia del propietario',
            'owner.residence_city_id'      => 'ciudad de residencia del propietario',
            'payer.identification_type_id' => 'tipo de identificación del pagador',
            'payer.identification'         => 'identificación del pagador',
            'payer.first_name'             => 'primer nombre del pagador',
            'payer.first_surname'          => 'primer apellido del pagador',
            'payer.birth_date'             => 'fecha de nacimiento del pagador',
            'payer.residence_address'      => 'dirección de residencia del pagador',
            'payer.residence_province_id'  => 'provincia de residencia del pagador',
            'payer.residence_city_id'      => 'ciudad de residencia del pagador',
            'beneficiaries.*.client.identification_type_id' => 'tipo de identificación del beneficiario',
            'beneficiaries.*.client.identification' => 'identificación del beneficiario',
            'beneficiaries.*.client.first_name' => 'nombres del beneficiario',
            'beneficiaries.*.client.first_surname' => 'apellidos del beneficiario',
            'beneficiaries.*.client.birth_date' => 'fecha de nacimiento del beneficiario',
            'beneficiaries.*.client.gender_id' => 'sexo del beneficiario',
            'beneficiaries.*.client.phone' => 'celular del beneficiario',
            'beneficiaries.*.client.residence_address' => 'dirección del beneficiario',
            'beneficiaries.*.participation_percentage' => 'participación del beneficiario',
            'beneficiaries.*.kinship' => 'parentesco del beneficiario',
            'insurability.details.*.condition_description' => 'enfermedades',
            'insurability.details.*.doctor_name' => 'médicos',
            'insurability.details.*.diagnosis_date' => 'fecha de diagnóstico',
        ];
    }

    public function messages(): array
    {
        return array_merge(
            [
                'payer.required' => 'Debes ingresar los datos del pagador cuando no es el propietario.',
                'beneficiaries.max' => 'No puedes registrar más de :max beneficiarios.',
                'insurability.details.min' => 'Completa los datos de asegurabilidad cuando la respuesta sea Sí.',
            ],
            $this->configuredFieldMessages('owner'),
            $this->configuredFieldMessages('payer'),
        );
    }

    private function personRules(string $prefix, bool $required): array
    {
        $requiredRule = $required ? 'required' : 'nullable';
        $birthCountryId = $this->input("{$prefix}.birth_country_id");
        $birthProvinceId = $this->input("{$prefix}.birth_province_id");
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);
        $birthProvinceHasOptions = $birthCountryId && GenProvince::on($connection)
            ->where('country_id', $birthCountryId)
            ->where('status', true)
            ->exists();
        $birthCityHasOptions = $birthProvinceId && GenCity::on($connection)
            ->where('province_id', $birthProvinceId)
            ->where('status', true)
            ->exists();
        $birthProvinceRequired = $this->isRequiredForConfiguredCatalog(
            $prefix,
            'birth_province_id',
            (bool) $birthProvinceHasOptions,
        );
        $birthCityRequired = $this->isRequiredForConfiguredCatalog(
            $prefix,
            'birth_city_id',
            (bool) $birthCityHasOptions,
        );

        return [
            "{$prefix}.id"                     => ['nullable', 'integer', "exists:{$connection}.clients,id"],
            "{$prefix}.identification_type_id" => [$requiredRule, 'integer', "exists:{$connection}.gen_document_types,id"],
            "{$prefix}.identification"         => [$requiredRule, 'string', 'max:20'],
            "{$prefix}.first_name"             => [$requiredRule, 'string', 'max:100'],
            "{$prefix}.middle_name"            => ['nullable', 'string', 'max:100'],
            "{$prefix}.first_surname"          => [$requiredRule, 'string', 'max:100'],
            "{$prefix}.second_surname"         => ['nullable', 'string', 'max:100'],
            "{$prefix}.email"                  => ['nullable', 'email', 'max:255'],
            "{$prefix}.phone"              => $this->configuredFieldRules($prefix, 'phone', [$requiredRule, 'string', 'max:30']),
            "{$prefix}.birth_date"             => $this->configuredFieldRules(
                $prefix,
                'birth_date',
                [$requiredRule, 'date', 'before_or_equal:today'],
            ),
            "{$prefix}.gender_id"              => ['nullable', 'integer', "exists:{$connection}.gen_genders,id"],
            "{$prefix}.marital_status_id"      => ['nullable', 'integer', "exists:{$connection}.gen_marital_statuses,id"],
            "{$prefix}.occupation_id"          => [
                'nullable',
                'integer',
                Rule::exists("{$connection}.gen_occupations", 'id')->where('status', true),
            ],
            "{$prefix}.income"                => ['nullable', 'numeric', 'min:0'],
            "{$prefix}.residence_phone"    => $this->configuredFieldRules($prefix, 'residence_phone', ['nullable', 'string', 'max:30']),
            "{$prefix}.residence_address"  => $this->configuredFieldRules($prefix, 'residence_address', [$requiredRule, 'string', 'max:255']),
            "{$prefix}.office_phone"       => $this->configuredFieldRules($prefix, 'office_phone', ['nullable', 'string', 'max:30']),
            "{$prefix}.office_address"     => $this->configuredFieldRules($prefix, 'office_address', ['nullable', 'string', 'max:255']),
            "{$prefix}.residence_province_id" => [$prefix === 'owner' ? 'required' : 'nullable', 'integer', "exists:{$connection}.gen_provinces,id"],
            "{$prefix}.residence_city_id"     => [$prefix === 'owner' ? 'required' : 'nullable', 'integer', "exists:{$connection}.gen_cities,id"],
            "{$prefix}.nationality"           => ['nullable', 'string', 'max:255'],
            "{$prefix}.birth_country_id"      => ['nullable', 'integer', "exists:{$connection}.gen_countries,id"],
            "{$prefix}.birth_province_id"     => [$birthProvinceRequired ? 'required' : 'nullable', 'integer', "exists:{$connection}.gen_provinces,id"],
            "{$prefix}.birth_city_id"         => [$birthCityRequired ? 'required' : 'nullable', 'integer', "exists:{$connection}.gen_cities,id"],
        ];
    }

    private function isRequiredForConfiguredCatalog(string $prefix, string $field, bool $hasOptions): bool
    {
        $configuration = (array) config("person_forms.{$prefix}.fields.{$field}", []);

        if (($configuration['required'] ?? false) !== true) {
            return false;
        }

        return ! (($configuration['allow_empty_when_no_options'] ?? false) === true && ! $hasOptions);
    }

    private function configuredFieldRules(string $prefix, string $field, array $rules): array
    {
        $validation = (array) config("person_forms.{$prefix}.fields.{$field}.validation", []);

        if (($validation['digits'] ?? false) === true) {
            $rules[] = 'regex:/^\d+$/';
        }

        if (isset($validation['max_length'])) {
            $rules[] = 'max:'.(int) $validation['max_length'];
        }

        if (isset($validation['min_length'])) {
            $rules[] = 'min:'.(int) $validation['min_length'];
        }

        if (isset($validation['max_age']) && $field === 'birth_date') {
            $maxAge = (int) $validation['max_age'];
            $message = $validation['message'] ?? "La edad máxima permitida es {$maxAge} años.";
            $rules[] = function (string $attribute, mixed $value, \Closure $fail) use ($maxAge, $message): void {
                try {
                    $birthDate = Carbon::parse($value)->startOfDay();
                } catch (\Throwable) {
                    return;
                }

                if ($birthDate->lt(now()->startOfDay()->subYears($maxAge))) {
                    $fail($message);
                }
            };
        }

        return $rules;
    }

    private function configuredFieldMessages(string $prefix): array
    {
        $messages = [];

        foreach ((array) config("person_forms.{$prefix}.fields", []) as $field => $configuration) {
            $validation = (array) ($configuration['validation'] ?? []);
            $message = $validation['message'] ?? null;

            if (! $message) {
                continue;
            }

            if (($validation['digits'] ?? false) === true) {
                $messages["{$prefix}.{$field}.regex"] = $message;
            }
            if (isset($validation['max_length'])) {
                $messages["{$prefix}.{$field}.max"] = $message;
            }
            if (isset($validation['min_length'])) {
                $messages["{$prefix}.{$field}.min"] = $message;
            }
        }

        return $messages;
    }

    private function validatePersonHierarchy(Validator $validator, string $prefix): void
    {
        $data = $this->input($prefix, []);

        $this->validateResidenceProvinceIsEcuador(
            $validator,
            "{$prefix}.residence_province_id",
            $data['residence_province_id'] ?? null,
        );

        $this->validateCityBelongsToProvince(
            $validator,
            "{$prefix}.residence_city_id",
            $data['residence_city_id'] ?? null,
            $data['residence_province_id'] ?? null,
        );

        $this->validateProvinceBelongsToCountry(
            $validator,
            "{$prefix}.birth_province_id",
            $data['birth_province_id'] ?? null,
            $data['birth_country_id'] ?? null,
        );

        $this->validateCityBelongsToProvince(
            $validator,
            "{$prefix}.birth_city_id",
            $data['birth_city_id'] ?? null,
            $data['birth_province_id'] ?? null,
        );
    }

    private function validateResidenceProvinceIsEcuador(
        Validator $validator,
        string $field,
        mixed $provinceId,
    ): void {
        if (! $provinceId) {
            return;
        }

        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);
        $isEcuadorianProvince = GenProvince::on($connection)
            ->whereKey($provinceId)
            ->whereHas('country', fn ($country) => $country->where('unidos_id', 1)->where('status', true))
            ->exists();

        if (! $isEcuadorianProvince) {
            $validator->errors()->add($field, 'La provincia de residencia debe pertenecer a Ecuador.');
        }
    }

    private function validateProvinceBelongsToCountry(
        Validator $validator,
        string $field,
        mixed $provinceId,
        mixed $countryId,
    ): void {
        if (! $provinceId || ! $countryId) {
            return;
        }

        $exists = GenProvince::on(app(CotizadorConnectionResolver::class)->fromRequest($this))
            ->whereKey($provinceId)
            ->where('country_id', $countryId)
            ->exists();

        if (! $exists) {
            $validator->errors()->add($field, 'La provincia seleccionada no pertenece al país indicado.');
        }
    }

    private function validateCityBelongsToProvince(
        Validator $validator,
        string $field,
        mixed $cityId,
        mixed $provinceId,
    ): void {
        if (! $cityId || ! $provinceId) {
            return;
        }

        $exists = GenCity::on(app(CotizadorConnectionResolver::class)->fromRequest($this))
            ->whereKey($cityId)
            ->where('province_id', $provinceId)
            ->exists();

        if (! $exists) {
            $validator->errors()->add($field, 'La ciudad seleccionada no pertenece a la provincia indicada.');
        }
    }

    private function hasConfiguredSection(string $section): bool
    {
        $product = $this->route('product');
        if (! $product instanceof Product) {
            return false;
        }

        $configuration = app(CotizadorProductService::class)->configuration($product);

        return collect($configuration['tabs'] ?? [])
            ->contains(fn (array $tab): bool => in_array($section, $tab['sections'] ?? [], true));
    }

    private function validateBeneficiarySet(Validator $validator): void
    {
        $beneficiaries = collect($this->input('beneficiaries', []));
        if ($beneficiaries->isEmpty()) {
            return;
        }

        $identifications = $beneficiaries
            ->map(fn (mixed $beneficiary): string => mb_strtoupper(trim((string) data_get($beneficiary, 'client.identification'))))
            ->filter();

        if ($identifications->duplicates()->isNotEmpty()) {
            $validator->errors()->add('beneficiaries', 'No puedes registrar dos veces la misma identificación.');
        }

        $total = round($beneficiaries->sum(
            fn (mixed $beneficiary): float => (float) data_get($beneficiary, 'participation_percentage', 0),
        ), 2);

        if ($total !== 100.0) {
            $validator->errors()->add('beneficiaries', 'La participación total de los beneficiarios debe sumar el 100%.');
        }
    }
}
