<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Events\UserAssigned;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Who is on a ticket: the team / assignee / follower rules, and the writes that follow them. */
class TicketPeopleService
{
    public function __construct(
        private readonly ActivityLogService $activity,
        private readonly TicketScope $scope,
    ) {}

    /**
     * Team, assignee and follower limits for a create ($ticket = null) or an edit. Errors are reported on the form
     * field. Applies to requests made by a signed-in person; console work (seeders, jobs) is not limited, the same
     * convention as route binding in TicketVisibility.
     *
     * @param  array<string, mixed>  $data  already validated values
     *
     * @throws ValidationException
     */
    public function assertAllowed(array $data, User $actor, ?Ticket $ticket = null): void
    {
        if (! Auth::check()) {
            return;
        }

        $newTeam = filled($data['team_id'] ?? null) ? (int) $data['team_id'] : null;
        $teamId = $newTeam ?? ($ticket?->team_id !== null ? (int) $ticket->team_id : null);

        if ($teamId === null) {
            return;
        }

        if ($newTeam !== null && ! $this->scope->mayUseTeam($actor, $newTeam, $ticket)) {
            throw ValidationException::withMessages(['team_id' => (string) __('ticket_scope.team')]);
        }

        $errors = [];

        if (is_array($data['assignee_ids'] ?? null)) {
            foreach (User::query()->whereIn('id', array_map('intval', $data['assignee_ids']))->get() as $candidate) {
                if (! $this->scope->mayAssign($candidate, $teamId, $ticket)) {
                    $errors['assignee_ids'] = (string) __('ticket_scope.assignee', ['name' => $candidate->name]);

                    break;
                }
            }
        } elseif ($ticket !== null && $teamId !== (int) $ticket->team_id && ($misfit = $this->scope->misfits($ticket, $teamId))->isNotEmpty()) {
            $errors['team_id'] = (string) __('ticket_scope.team_assignees', ['name' => $misfit->first()->name]);
        }

        if (is_array($data['follower_ids'] ?? null)) {
            foreach (User::query()->whereIn('id', array_map('intval', $data['follower_ids']))->get() as $candidate) {
                if (! $this->scope->mayFollow($actor, $candidate, $teamId, $ticket)) {
                    $errors['follower_ids'] = (string) __('ticket_scope.follower', ['name' => $candidate->name]);

                    break;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param list<int|string> $ids */
    public function syncAssignees(Ticket $ticket, array $ids, User $actor): void
    {
        $changes = $ticket->assignees()->sync($ids);

        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return;
        }

        $this->activity->log($ticket, ActivityEvent::AssigneesChanged, [
            'added' => $this->names($changes['attached']),
            'removed' => $this->names($changes['detached']),
        ], causer: $actor);

        if (! $ticket->status->isDraft()) {
            User::query()->whereIn('id', $changes['attached'])->get()
                ->each(fn (User $assignee) => UserAssigned::dispatch($ticket, $assignee, $actor));
        }
    }

    /** @param list<int|string> $ids */
    public function syncFollowers(Ticket $ticket, array $ids, User $actor, bool $log = true): void
    {
        $changes = $ticket->followers()->sync(array_unique($ids));

        if (! $log) {
            return;
        }

        if ($changes['attached'] !== []) {
            $this->activity->log($ticket, ActivityEvent::FollowerAdded, ['added' => $this->names($changes['attached']), 'removed' => []], causer: $actor);
        }

        if ($changes['detached'] !== []) {
            $this->activity->log($ticket, ActivityEvent::FollowerRemoved, ['removed' => $this->names($changes['detached'])], causer: $actor);
        }
    }

    public function follow(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            if ($ticket->followers()->whereKey($user->getKey())->doesntExist()) {
                $ticket->followers()->attach($user->getKey());
                $this->activity->log($ticket, ActivityEvent::FollowerAdded, ['user' => $user->name], causer: $user);
            }
        });
    }

    public function unfollow(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            if ($ticket->followers()->detach($user->getKey()) > 0) {
                $this->activity->log($ticket, ActivityEvent::FollowerRemoved, ['user' => $user->name, 'removed' => [$user->name]], causer: $user);
            }
        });
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return list<string>
     */
    private function names(array $ids): array
    {
        return User::query()->withTrashed()->whereIn('id', $ids)->pluck('name')->all();
    }
}
