<?php
namespace App\Http\Requests\Endosos;
use Illuminate\Foundation\Http\FormRequest;
class OdooContractRequest extends FormRequest {
    public function authorize(): bool { return true; }
    public function rules(): array { return []; }
}
