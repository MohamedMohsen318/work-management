<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TeamKind;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TeamKinds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The teams and people the ticket screens may LIST for one viewer. The shared LookupService returns everybody; the
 * ticket forms and filters use this instead, with the same rule TicketScope enforces when the form is submitted.
 */
class TicketLookupService
{
    /**
     * The companies a ticket form or filter may offer, A to Z. Every role may read a company (document 3.3), so this
     * is not narrowed per viewer; the form offers "no company" as its own choice, which is the general ticket.
     *
     * @return Collection<int, Company>
     */
    public function companies(?Ticket $ticket = null): Collection
    {
        return Company::withTrashed()->where(fn (Builder $query) => $query->whereNull('deleted_at')
            ->when($ticket?->company_id, fn (Builder $selected, int $id) => $selected->orWhere('id', $id)))
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'status', 'deleted_at']);
    }

    /** Teams the viewer may pick for a ticket (create form, edit form). @return Collection<int, Team> */
    public function teams(User $viewer, ?Ticket $ticket = null): Collection
    {
        if ($viewer->role === UserRole::Owner) {
            return Team::query()->orderBy('name')->get();
        }

        return Team::query()->whereIn('id', $this->teamIds($viewer, $ticket))->orderBy('name')->get();
    }

    /**
     * Every team, for the handoff form: the receiving team may be a team the actor does not belong to, and the kind
     * rule is re-validated by the workflow service (paper 4.6, answer 4).
     *
     * @return Collection<int, Team>
     */
    public function allTeams(): Collection
    {
        return Team::query()->orderBy('kind')->orderBy('name')->get();
    }

    /**
     * The teams that may receive a ticket in a status held by $kind: the handoff form offers only teams of that kind,
     * and the service re-validates it (paper 4.6, answer 4).
     *
     * @return Collection<int, Team>
     */
    public function teamsOfKind(?TeamKind $kind): Collection
    {
        if ($kind === null) {
            return new Collection;
        }

        return Team::query()->where('kind', $kind->value)->orderBy('name')->get();
    }

    /**
     * People who can be assigned. Only the team that holds the ticket, plus whoever already holds it, and the owner
     * (paper 4.6, answer 2). A manager is not offered the other team's people, and an operations manager is not
     * offered a technical member.
     *
     * @return Collection<int, User>
     */
    public function assignees(User $viewer, ?Ticket $ticket = null): Collection
    {
        $teamIds = $ticket !== null ? [(int) $ticket->team_id] : $this->teamIds($viewer, null);
        $current = $ticket?->assignees()->pluck('users.id')->all() ?? [];

        $query = User::query()
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $a) => $a->where('is_active', true)->whereIn('team_id', $teamIds))
                ->orWhereIn('id', $current)
                ->orWhere('role', UserRole::Owner->value));

        $kind = $ticket !== null ? TeamKinds::ofTicket($ticket) : null;

        if ($kind !== null) {
            $query->where(fn (Builder $q) => $q
                ->whereIn('role', $this->rolesOfKind($kind))
                ->orWhereIn('id', $current)
                ->orWhere('role', UserRole::Owner->value));
        }

        return $query->orderBy('name')->get();
    }

    /** People who can be added as followers or reminded. @return Collection<int, User> */
    public function followers(User $viewer, ?Ticket $ticket = null): Collection
    {
        if ($viewer->role === UserRole::Owner) {
            return User::query()->active()->orderBy('name')->get();
        }

        $current = $ticket?->followers()->pluck('users.id')->all() ?? [];

        return User::query()
            ->where(fn (Builder $q) => $q->where(fn (Builder $a) => $a->where('is_active', true)->whereIn('team_id', $this->teamIds($viewer, $ticket)))->orWhereIn('id', $current))
            ->orderBy('name')->get();
    }

    /** Teams for the list filter: own team plus the teams of the tickets the viewer may see. @return Collection<int, Team> */
    public function filterTeams(User $viewer): Collection
    {
        if ($viewer->role === UserRole::Owner) {
            return Team::query()->orderBy('name')->get();
        }

        $ids = Ticket::query()->visibleTo($viewer)->distinct()->pluck('tickets.team_id')->all();

        return Team::query()->whereIn('id', array_filter([...$ids, $viewer->team_id]))->orderBy('name')->get();
    }

    /** People for the assignee filter: the viewer's own team plus the assignees of the tickets the viewer may see. @return Collection<int, User> */
    public function filterUsers(User $viewer): Collection
    {
        if ($viewer->role === UserRole::Owner) {
            return User::query()->active()->orderBy('name')->get();
        }

        $onVisible = DB::table('ticket_assignee')
            ->whereIn('ticket_id', Ticket::query()->visibleTo($viewer)->select('tickets.id'))
            ->pluck('user_id')->all();

        return User::query()->active()
            ->where(function (Builder $q) use ($viewer, $onVisible): void {
                $q->whereIn('id', $onVisible);

                if ($viewer->team_id !== null) {
                    $q->orWhere('team_id', $viewer->team_id);
                }
            })
            ->orderBy('name')->get();
    }

    /** @return list<string> the two roles that belong to one kind of team */
    private function rolesOfKind(TeamKind $kind): array
    {
        return $kind === TeamKind::Technical
            ? [UserRole::TechnicalTeamManager->value, UserRole::TechnicalTeamMember->value]
            : [UserRole::OperationsTeamManager->value, UserRole::OperationsTeamMember->value];
    }

    /** @return list<int> */
    private function teamIds(User $viewer, ?Ticket $ticket): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$viewer->team_id, $ticket?->team_id]))));
    }
}
