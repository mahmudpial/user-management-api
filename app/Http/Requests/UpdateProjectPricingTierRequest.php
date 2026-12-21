<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProjectPricingTierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tier_name' => ['sometimes', 'required', 'string', 'max:255'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:99999999.99'],
            'discount_price' => ['nullable', 'numeric', 'min:0'],
            'price_bdt' => ['sometimes', 'nullable', 'numeric', 'min:10', 'max:500000'],
            'discount_price_bdt' => ['sometimes', 'nullable', 'numeric', 'min:10', 'max:500000'],
            'billing_type' => ['sometimes', 'in:one_time'],
            'features' => ['sometimes', 'required', 'array'],
            'features.*' => ['required', 'string', 'max:1000'],
            'source_code_file' => ['nullable', 'file', 'mimes:zip', 'max:512000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $tier = $this->route('tier');

                if (
                    ! $validator->errors()->has('discount_price')
                    && $this->filled('discount_price')
                    && (float) $this->input('discount_price') >= (float) $this->input('price', $tier->price)
                ) {
                    $validator->errors()->add('discount_price', 'The discount price must be less than the price.');
                }

                if ($validator->errors()->has('price_bdt') || $validator->errors()->has('discount_price_bdt')) {
                    return;
                }

                $priceBdt = $this->input('price_bdt', $tier->price_bdt);
                $discountPriceBdt = $this->input('discount_price_bdt', $tier->discount_price_bdt);
                if (
                    $discountPriceBdt !== null
                    && ($priceBdt === null || (float) $discountPriceBdt >= (float) $priceBdt)
                ) {
                    $validator->errors()->add('discount_price_bdt', 'The BDT discount must be less than the BDT price.');
                }
            },
        ];
    }
}
