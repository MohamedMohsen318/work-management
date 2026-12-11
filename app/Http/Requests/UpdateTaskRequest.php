<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Support\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('task')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['sprint_id' => $this->input('sprint_id') ?: null]);

        if ($this->has('description')) {
            $this->merge(['description' => RichText::sanitizeInput($this->input('description'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'priority' => ['sometimes', Rule::enum(Priority::class)],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'blocked_reason' => ['required_if:status,'.TaskStatus::Blocked->value, 'nullable', 'string', 'max:500'],
            'team_id' => ['sometimes', 'integer', 'exists:teams,id'],
            'sprint_id' => ['sometimes', 'nullable', 'integer', 'exists:sprints,id'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'points' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'assignee_ids' => ['sometimes', 'array'],
            'assignee_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'checklist' => ['sometimes', 'array', 'max:30'],
            'checklist.*.id' => ['nullable', 'integer'],
            'checklist.*.title' => ['nullable', 'string', 'max:255'],
            'checklist.*.is_done' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.task');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
