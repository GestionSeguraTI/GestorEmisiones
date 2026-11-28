<?php

namespace App\Http\Requests\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\Product\Product;
use App\Services\Cotizador\CotizadorConnectionResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateQuotationPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation
            && ($this->user()?->can('update', $quotation) ?? false);
    }

    public function rules(): array
    {
        $connection = app(CotizadorConnectionResolver::class)->fromRequest($this);
        $product = $this->route('product');

        abort_unless($product instanceof Product, 404);

        return [
            'plan_id' => [
                'required',
                'integer',
                Rule::exists('core.pro_plans', 'id')
                    ->where('pro_product_id', $product->id)
                    ->where('status', true),
            ],
        ];
    }
}
