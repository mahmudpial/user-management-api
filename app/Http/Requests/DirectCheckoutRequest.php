<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DirectCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'projectId' => ['nullable'],
            'project_id' => ['nullable'],
            'pricingTierId' => ['nullable', 'integer'],
            'pricing_tier_id' => ['nullable', 'integer'],
            'customerEmail' => ['nullable', 'email'],
            'customer_email' => ['nullable', 'email'],
            'customerName' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $hasProject = $this->filled('projectId')
                || $this->filled('project_id')
                || $this->filled('pricingTierId')
                || $this->filled('pricing_tier_id');

            if (! $hasProject) {
                $validator->errors()->add('projectId', 'A projectId or pricing_tier_id is required.');
            }

            $user = $this->user();
            $hasEmail = $this->filled('customerEmail')
                || $this->filled('customer_email')
                || ($user && $user->email);

            if (! $hasEmail) {
                $validator->errors()->add('customerEmail', 'A valid customerEmail is required.');
            }
        });
    }

    public function resolvedEmail(): string
    {
        return (string) ($this->input('customerEmail') ?? $this->input('customer_email') ?? $this->user()?->email);
    }

    public function resolvedName(): string
    {
        $email = $this->resolvedEmail();
        $defaultName = $this->user()?->name ?? (explode('@', $email)[0] ?: 'Customer');

        return (string) ($this->input('customerName') ?? $this->input('customer_name') ?? $defaultName);
    }

    public function resolvedTierId(): ?int
    {
        $tierId = $this->input('pricingTierId') ?? $this->input('pricing_tier_id');

        return $tierId ? (int) $tierId : null;
    }

    public function resolvedProjectId(): mixed
    {
        return $this->input('projectId') ?? $this->input('project_id');
    }
}
