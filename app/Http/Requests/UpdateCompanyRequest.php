<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('company')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'slug', 'contact_name', 'contact_email', 'contact_phone'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim((string) $this->input($field))]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Company $company */
        $company = $this->route('company');

        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:150',
                Rule::unique('companies', 'name')->whereNull('deleted_at')->ignore($company->getKey()),
            ],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:160',
                Rule::unique('companies', 'slug')->whereNull('deleted_at')->ignore($company->getKey()),
            ],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'status' => ['sometimes', Rule::enum(CompanyStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
