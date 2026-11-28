<?php

namespace App\Support;

use App\Enums\PersonKind;
use App\Models\General\GenCity;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ClientProfileRules
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(string $prefix = ''): array
    {
        $field = static fn (string $name): string => $prefix === '' ? $name : "{$prefix}{$name}";

        return [
            $field('person_kind')           => ['required', Rule::enum(PersonKind::class)],
            $field('first_name')            => ['nullable', 'string', 'max:100'],
            $field('middle_name')           => ['nullable', 'string', 'max:100'],
            $field('first_surname')         => ['nullable', 'string', 'max:100'],
            $field('second_surname')        => ['nullable', 'string', 'max:100'],
            $field('name')                  => ['nullable', 'string', 'max:255'],
            $field('birth_date')            => ['nullable', 'date', 'before_or_equal:today'],
            $field('birth_city_id')         => ['nullable', 'integer', 'exists:gen_cities,id'],
            $field('residence_province_id') => ['nullable', 'integer', 'exists:gen_provinces,id'],
            $field('residence_city_id')     => ['nullable', 'integer', 'exists:gen_cities,id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function after(Validator $validator, array $input, string $prefix = ''): void
    {
        $value = static fn (string $name) => data_get($input, $prefix === '' ? $name : "{$prefix}{$name}");
        $field = static fn (string $name): string => $prefix === '' ? $name : "{$prefix}{$name}";
        $kind = (string) ($value('person_kind') ?: PersonKind::Natural->value);

        if ($kind === PersonKind::Juridica->value && blank($value('name'))) {
            $validator->errors()->add($field('name'), 'La razón social es obligatoria para una persona jurídica.');
        }

        if ($kind === PersonKind::Natural->value) {
            $hasSplitName = filled($value('first_name'))
                || filled($value('middle_name'))
                || filled($value('first_surname'))
                || filled($value('second_surname'));

            if (! $hasSplitName && blank($value('name'))) {
                $validator->errors()->add(
                    $field('first_name'),
                    'Registra el nombre del cliente o regulariza nombres y apellidos por separado.'
                );
            }
        }

        $provinceId = $value('residence_province_id');
        $cityId = $value('residence_city_id');

        if ($cityId && ! $provinceId) {
            $validator->errors()->add(
                $field('residence_city_id'),
                'Selecciona una provincia antes de la ciudad de residencia.'
            );

            return;
        }

        if (! $cityId || ! $provinceId) {
            return;
        }

        $belongs = GenCity::query()
            ->whereKey($cityId)
            ->where('province_id', $provinceId)
            ->exists();

        if (! $belongs) {
            $validator->errors()->add(
                $field('residence_city_id'),
                'La ciudad de residencia no pertenece a la provincia seleccionada.'
            );
        }
    }
}
