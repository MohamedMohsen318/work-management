<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Services\TicketClosureGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A status move, with the two fields a handoff and a return need (paper 4.3, 4.6): the receiving team and the note.
 * Whether the move is legal, whether the role may make it and whether the note is required are the workflow service's
 * questions, not this form's: the form only says the fields exist and are well formed.
 */
class ChangeTicketStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $ticket = $this->route('ticket');

        if ($user === null) {
            return false;
        }

        // Publishing a draft is the creator's move (and the owner's), not a manager's: the publish ability answers it.
        // Every other move is the holding team's manager (TicketPolicy::changeStatus).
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
            // The owner's written reason for closing a ticket that still has open tasks (paper 4.8.6).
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
