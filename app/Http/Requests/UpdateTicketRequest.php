<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Http\Requests\Concerns\ChecksTicketScope;
use App\Support\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends FormRequest
{
    use ChecksTicketScope;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('ticket')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('needs_tech')) {
            $this->merge(['needs_tech' => $this->boolean('needs_tech')]);
        }

        if ($this->has('description')) {
            $this->merge(['description' => RichText::sanitizeInput($this->input('description'))]);
        }

        if ($this->has('context')) {
            $context = array_filter(
                (array) $this->input('context', []),
                static fn ($value): bool => is_string($value) && trim($value) !== '',
            );

            $this->merge(['context' => $context === [] ? null : $context]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'max:20000'],
            'team_id' => ['sometimes', 'integer', 'exists:teams,id'],
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'priority' => ['sometimes', Rule::enum(Priority::class)],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'needs_tech' => ['sometimes', 'boolean'],
            'customer' => ['sometimes', 'nullable', 'string', 'max:150'],
            'assignee_ids' => ['sometimes', 'array', 'min:1'],
            'assignee_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'follower_ids' => ['sometimes', 'nullable', 'array'],
            'follower_ids.*' => ['integer', 'exists:users,id'],
            'context' => ['sometimes', 'nullable', 'array'],
            'context.source' => ['nullable', 'string', 'max:255'],
            'context.impact' => ['nullable', 'string', 'max:2000'],
            'context.affected_parties' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.ticket');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
