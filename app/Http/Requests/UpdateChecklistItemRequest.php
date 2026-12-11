<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateChecklistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('item')->task) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_done' => $this->boolean('is_done')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['is_done' => ['required', 'boolean']];
    }
}
