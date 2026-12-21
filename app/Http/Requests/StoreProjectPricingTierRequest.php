<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProjectPricingTierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tier_name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'discount_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'price_bdt' => ['nullable', 'numeric', 'min:10', 'max:500000'],
            'discount_price_bdt' => ['nullable', 'numeric', 'min:10', 'max:500000'],
            'billing_type' => ['sometimes', 'in:one_time'],
            'features' => ['required', 'array'],
            'features.*' => ['required', 'string', 'max:1000'],
            'source_code_file' => ['nullable', 'file', 'mimes:zip', 'max:512000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('discount_price_bdt')) {
                    return;
                }

                if (
                    ! $this->filled('price_bdt')
                    || (float) $this->input('discount_price_bdt') >= (float) $this->input('price_bdt')
                ) {
                    $validator->errors()->add('discount_price_bdt', 'The BDT discount must be less than the BDT price.');
                }
            },
        ];
    }
}
