<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Models\Ticket;
use App\Services\Content\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public const ALLOWED_FILES = 'pdf,png,jpg,jpeg,gif,docx,doc,xlsx,csv,txt,zip,log';

    /** "Save as draft": only the title, team, category and priority are required, the rest is checked when it is published. */
    private function isDraft(): bool
    {
        return $this->boolean('draft');
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', Ticket::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $context = array_filter(
            (array) $this->input('context', []),
            static fn ($value): bool => is_string($value) && trim($value) !== '',
        );

        $this->merge([
            'needs_tech' => $this->boolean('needs_tech'),
            'draft' => $this->boolean('draft'),
            'description' => RichText::sanitizeInput($this->input('description')),
            'links' => array_values(array_filter((array) $this->input('links', []), fn ($l): bool => is_string($l) && trim($l) !== '')),
            'context' => $context === [] ? null : $context,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => [$this->isDraft() ? 'nullable' : 'required', 'string', 'max:20000'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'priority' => ['required', Rule::enum(Priority::class)],
            'due_date' => [$this->isDraft() ? 'nullable' : 'required', 'date', 'after_or_equal:today'],
            'needs_tech' => ['boolean'],
            'draft' => ['boolean'],
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'reporter_name' => ['nullable', 'string', 'max:150'],
            'assignee_ids' => [$this->isDraft() ? 'nullable' : 'required', 'array', $this->isDraft() ? 'min:0' : 'min:1'],
            'assignee_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'follower_ids' => ['nullable', 'array'],
            'follower_ids.*' => ['integer', 'exists:users,id'],
            'context' => ['nullable', 'array'],
            'context.source' => ['nullable', 'string', 'max:255'],
            'context.impact' => ['nullable', 'string', 'max:2000'],
            'context.affected_parties' => ['nullable', 'string', 'max:2000'],
            'links' => ['nullable', 'array', 'max:10'],
            'links.*' => ['url:http,https', 'max:2048'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:51200', 'mimes:'.self::ALLOWED_FILES],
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
