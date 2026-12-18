<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketClosureGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeTicketStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $ticket = $this->route('ticket');

        if ($user === null) {
            return false;
        }

        if ($ticket instanceof Ticket && $ticket->status->isDraft() && $this->input('status') === TicketStatus::Open->value) {
            return $user->can('publish', $ticket);
        }

        return $user->can('changeStatus', $ticket);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'handoff_team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'note' => ['nullable', 'string', 'max:2000'],

            'closure_reason' => ['nullable', 'string', 'min:'.TicketClosureGuard::MINIMUM_REASON, 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.status');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
