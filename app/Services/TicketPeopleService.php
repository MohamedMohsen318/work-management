<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\ActivityRecorder;
use App\Enums\TicketActivityAction;
use App\Enums\UserRole;
use App\Events\UserAssigned;
use App\Exceptions\AssigneeTeamMismatchException;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TeamKinds;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Who is on a ticket: the team / assignee / follower rules, and the writes that follow them. */
class TicketPeopleService
{
    public function __construct(
        private readonly ActivityRecorder $activity,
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
                if (! $this->scope->mayAssign($actor, $candidate, $teamId, $ticket)) {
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

    /**
     * The assignee set, written through one rule: every assignee belongs to the team that holds the ticket (paper 4.6,
     * answer 2). The owner is the one exception, and only the owner may add someone from the other team.
     *
     * @param  list<int|string>  $ids
     *
     * @throws AssigneeTeamMismatchException
     */
    public function syncAssignees(Ticket $ticket, array $ids, User $actor): void
    {
        $this->assertAssigneesFitTheTeam($ticket, $ids, $actor);

        $changes = $ticket->assignees()->sync($ids);

        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return;
        }

        $this->activity->record($ticket, TicketActivityAction::AssigneesChanged, $actor, [
            'added' => $this->names($changes['attached']),
            'removed' => $this->names($changes['detached']),
        ]);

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
            $this->activity->record($ticket, TicketActivityAction::FollowerAdded, $actor, ['added' => $this->names($changes['attached']), 'removed' => []]);
        }

        if ($changes['detached'] !== []) {
            $this->activity->record($ticket, TicketActivityAction::FollowerRemoved, $actor, ['removed' => $this->names($changes['detached'])]);
        }
    }

    public function follow(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            if ($ticket->followers()->whereKey($user->getKey())->doesntExist()) {
                $ticket->followers()->attach($user->getKey());
                $this->activity->record($ticket, TicketActivityAction::FollowerAdded, $user, ['user' => $user->name]);
            }
        });
    }

    public function unfollow(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            if ($ticket->followers()->detach($user->getKey()) > 0) {
                $this->activity->record($ticket, TicketActivityAction::FollowerRemoved, $user, ['user' => $user->name, 'removed' => [$user->name]]);
            }
        });
    }

    /**
     * The primary technical assignee (paper 4.6, answer 5, and Q-20): the person recorded in the pickup row, or, when
     * nobody picked the ticket up yet, the earliest assignee. No column is added for it.
     */
    public function primary(Ticket $ticket): ?User
    {
        $pickedUpBy = $this->pickedUpBy($ticket);

        if ($pickedUpBy !== null) {
            $person = $ticket->assignees()->whereKey($pickedUpBy)->first();

            if ($person instanceof User) {
                return $person;
            }
        }

        return $ticket->assignees()->orderBy('users.id')->first();
    }

    /** The id recorded in meta.picked_up_by on the newest pickup row of this ticket, if any. */
    public function pickedUpBy(Ticket $ticket): ?int
    {
        $row = $ticket->activities()
            ->whereIn('action', [TicketActivityAction::StatusChanged->value, TicketActivityAction::Reopened->value])
            ->latest('id')
            ->limit(50)
            ->get()
            ->first(fn ($activity): bool => ($activity->meta['picked_up_by'] ?? null) !== null);

        $id = $row?->meta['picked_up_by'] ?? null;

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @param  list<int|string>  $ids
     *
     * @throws AssigneeTeamMismatchException
     */
    private function assertAssigneesFitTheTeam(Ticket $ticket, array $ids, User $actor): void
    {
        if ($actor->role === UserRole::Owner || $ids === []) {
            return;
        }

        // Read the team by id, never through the loaded relation: on a handoff the ticket's team has just changed and
        // a cached relation would still point at the team it left.
        $team = Team::query()->find((int) $ticket->team_id);
        $kind = TeamKinds::ofTeam($team);
        $teamName = $team === null ? '' : (string) $team->name;

        // Somebody already on the ticket stays, whatever team they are in now: a rule change or a handoff must not
        // make the ticket impossible to edit, and saving a form must never silently drop a person a manager put
        // there. The same keep-list rule TaskTeamGuard::foreignAssignees applies to tasks.
        $already = $ticket->assignees()->pluck('users.id')->map(static fn ($id): int => (int) $id)->all();

        foreach (User::query()->whereIn('id', array_map('intval', $ids))->get() as $candidate) {
            if ($candidate->role === UserRole::Owner || in_array((int) $candidate->getKey(), $already, true)) {
                continue;
            }

            if ($kind !== null && TeamKinds::ofUser($candidate) !== $kind) {
                throw new AssigneeTeamMismatchException((string) $candidate->name, $teamName);
            }
        }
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
