<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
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
        if ($viewer->canManageProjects()) {
            return Team::query()->orderBy('name')->get();
        }

        if (! $viewer->role->canWork()) {
            return new Collection;
        }

        return Team::query()->whereIn('id', $this->teamIds($viewer, $ticket))->orderBy('name')->get();
    }

    /** People who can be assigned. A manager sees every working account; a member the team of the ticket. @return Collection<int, User> */
    public function assignees(User $viewer, ?Ticket $ticket = null): Collection
    {
        if (! $viewer->role->canWork()) {
            return new Collection;
        }

        $workers = fn (): Builder => User::query()->where('role', '!=', UserRole::Stakeholder->value);

        if ($viewer->canManageProjects()) {
            return $workers()->active()->orderBy('name')->get();
        }

        $teamIds = $ticket !== null ? [(int) $ticket->team_id] : $this->teamIds($viewer, null);
        $current = $ticket?->assignees()->pluck('users.id')->all() ?? [];

        return $workers()
            ->where(fn (Builder $q) => $q->where(fn (Builder $a) => $a->where('is_active', true)->whereIn('team_id', $teamIds))->orWhereIn('id', $current))
            ->orderBy('name')->get();
    }

    /** People (staff and clients) who can be added as followers or reminded. @return Collection<int, User> */
    public function followers(User $viewer, ?Ticket $ticket = null): Collection
    {
        if (! $viewer->role->canWork()) {
            return new Collection;
        }

        if ($viewer->canManageProjects()) {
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
        if ($viewer->canManageProjects()) {
            return Team::query()->orderBy('name')->get();
        }

        $ids = Ticket::query()->visibleTo($viewer)->distinct()->pluck('tickets.team_id')->all();

        return Team::query()->whereIn('id', array_filter([...$ids, $viewer->role->canWork() ? $viewer->team_id : null]))->orderBy('name')->get();
    }

    /** People for the assignee filter: the viewer's own team plus the assignees of the tickets the viewer may see. @return Collection<int, User> */
    public function filterUsers(User $viewer): Collection
    {
        if ($viewer->canManageProjects()) {
            return User::query()->active()->orderBy('name')->get();
        }

        $onVisible = DB::table('ticket_assignee')
            ->whereIn('ticket_id', Ticket::query()->visibleTo($viewer)->select('tickets.id'))
            ->pluck('user_id')->all();

        return User::query()->active()
            ->where(function (Builder $q) use ($viewer, $onVisible): void {
                $q->whereIn('id', $onVisible);

                if ($viewer->role->canWork() && $viewer->team_id !== null) {
                    $q->orWhere('team_id', $viewer->team_id);
                }
            })
            ->orderBy('name')->get();
    }

    /** @return list<int> */
    private function teamIds(User $viewer, ?Ticket $ticket): array
    {
        return array_values(array_unique(array_map('intval', array_filter([$viewer->team_id, $ticket?->team_id]))));
    }
}
