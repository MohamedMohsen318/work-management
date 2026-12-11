<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\CompleteSprintMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('complete', $this->route('sprint')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(CompleteSprintMode::class)],
            'destination_sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.complete_sprint');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
