<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ResolutionResult;
use App\Services\Tech\Tickets\TicketClosureGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('resolve', $this->route('ticket')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'result' => ['required', Rule::enum(ResolutionResult::class)],
            'summary' => ['required', 'string', 'min:10', 'max:2000'],
            // Only an owner closing a ticket that still has open tasks needs it, and only then is it required.
            'closure_reason' => ['nullable', 'string', 'min:'.TicketClosureGuard::MINIMUM_REASON, 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.resolve');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
