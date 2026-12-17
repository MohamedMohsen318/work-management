<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\CommentVisibility;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ticket = $this->route('ticket');

        return $ticket instanceof Ticket && ($this->user()?->can('comment', $ticket) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            // A comment is an internal note unless the person says otherwise; the customer thread is the exception.
            'visibility' => ['nullable', Rule::enum(CommentVisibility::class)],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:51200', 'mimes:'.StoreTicketRequest::ALLOWED_FILES],
        ];
    }

    public function visibility(): CommentVisibility
    {
        $value = $this->validated('visibility');

        return is_string($value) ? (CommentVisibility::tryFrom($value) ?? CommentVisibility::Internal) : CommentVisibility::Internal;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.comment');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
