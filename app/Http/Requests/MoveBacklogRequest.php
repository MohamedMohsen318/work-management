<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveBacklogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-backlog') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'task_ids' => ['required', 'array', 'min:1', 'max:200'],
            'task_ids.*' => ['integer', 'exists:tasks,id'],
            'destination' => ['required', Rule::in(['sprint', 'backlog'])],
            'sprint_id' => ['required_if:destination,sprint', 'nullable', 'integer', 'exists:sprints,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.backlog');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
