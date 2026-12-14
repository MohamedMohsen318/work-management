<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Models\Ticket;
use App\Models\User;
use App\Services\TicketScope;
use Illuminate\Contracts\Validation\Validator;

/**
 * Team, assignee and follower limits shared by StoreTicketRequest and UpdateTicketRequest. It runs after the plain
 * rules, only for the fields that passed them, and always against the signed-in user (never a value from the form).
 */
trait ChecksTicketScope
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $actor = $this->user();

            if (! $actor instanceof User) {
                return;
            }

            $ticket = $this->scopedTicket();
            $scope = app(TicketScope::class);
            $errors = $v->errors();

            $teamId = $this->filled('team_id') && ! $errors->has('team_id') ? (int) $this->input('team_id') : ($ticket?->team_id !== null ? (int) $ticket->team_id : null);

            if ($teamId === null) {
                return;
            }

            if ($this->filled('team_id') && ! $errors->has('team_id') && ! $scope->mayUseTeam($actor, $teamId, $ticket)) {
                $v->errors()->add('team_id', (string) __('ticket_scope.team'));

                return;
            }

            $assigneeIds = $this->has('assignee_ids') && is_array($this->input('assignee_ids')) && ! $errors->has('assignee_ids') && ! $errors->has('assignee_ids.*')
                ? array_values(array_unique(array_map('intval', $this->input('assignee_ids'))))
                : null;

            if ($assigneeIds !== null) {
                $found = User::query()->whereIn('id', $assigneeIds)->get();

                foreach ($found as $candidate) {
                    if (! $scope->mayAssign($candidate, $teamId, $ticket)) {
                        $v->errors()->add('assignee_ids', (string) __('ticket_scope.assignee', ['name' => $candidate->name]));

                        break;
                    }
                }
            } elseif ($ticket !== null && $teamId !== (int) $ticket->team_id && ($misfit = $scope->misfits($ticket, $teamId))->isNotEmpty()) {
                $v->errors()->add('team_id', (string) __('ticket_scope.team_assignees', ['name' => $misfit->first()->name]));
            }

            if ($this->has('follower_ids') && is_array($this->input('follower_ids')) && ! $errors->has('follower_ids') && ! $errors->has('follower_ids.*')) {
                $candidates = User::query()->whereIn('id', array_map('intval', $this->input('follower_ids')))->get();

                foreach ($candidates as $candidate) {
                    if (! $scope->mayFollow($actor, $candidate, $teamId, $ticket)) {
                        $v->errors()->add('follower_ids', (string) __('ticket_scope.follower', ['name' => $candidate->name]));

                        break;
                    }
                }
            }
        });
    }

    /** The ticket being edited, or null while creating one. */
    protected function scopedTicket(): ?Ticket
    {
        $ticket = $this->route('ticket');

        return $ticket instanceof Ticket ? $ticket : null;
    }
}
