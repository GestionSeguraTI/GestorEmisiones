<?php

namespace App\Http\Requests\Concerns;

use App\Support\ClientProfileRules;
use Illuminate\Validation\Validator;

trait ValidatesClientProfile
{
    /**
     * @return array<string, mixed>
     */
    protected function clientProfileRules(string $prefix = ''): array
    {
        return ClientProfileRules::rules($prefix);
    }

    protected function validateClientProfile(Validator $validator, string $prefix = ''): void
    {
        ClientProfileRules::after($validator, $this->all(), $prefix);
    }
}
