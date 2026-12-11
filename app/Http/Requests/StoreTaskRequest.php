<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Models\Task;
use App\Support\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Task::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'checklist' => array_values(array_filter((array) $this->input('checklist', []), fn ($i): bool => is_string($i) && trim($i) !== '')),
            'links' => array_values(array_filter((array) $this->input('links', []), fn ($l): bool => is_string($l) && trim($l) !== '')),
            'sprint_id' => $this->input('sprint_id') ?: null,
            'description' => RichText::sanitizeInput($this->input('description')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'priority' => ['required', Rule::enum(Priority::class)],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
            'points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_draft' => ['nullable', 'boolean'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'checklist' => ['nullable', 'array', 'max:30'],
            'checklist.*' => ['string', 'max:255'],
            'links' => ['nullable', 'array', 'max:10'],
            'links.*' => ['url:http,https', 'max:2048'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:51200', 'mimes:'.StoreTicketRequest::ALLOWED_FILES],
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
