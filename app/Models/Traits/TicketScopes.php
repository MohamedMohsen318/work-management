<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait TicketScopes
{
    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', TicketStatus::notOpenValues());
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeOverdue(Builder $query): Builder
    {
        $dateOnly = "time(due_date) = '00:00:00'";

        return $query->open()->whereNotNull('due_date')->whereRaw("(({$dateOnly} and due_date < ?) or (not ({$dateOnly}) and due_date < ?))", [now()->startOfDay(), now()]);
    }

    /**
     * The SQL half of isDraftOf(): only the rows this person created. A null viewer matches no draft, which is what a
     * console command or a job sees.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeDraftOf(Builder $query, ?User $viewer): Builder
    {
        return $query->where($this->qualifyColumn('created_by'), $viewer?->getKey() ?? 0);
    }

    /**
     * Apply the list filters coming from TicketFilterRequest.
     *
     * @param  Builder<Ticket>  $query
     * @param  array<string, mixed>  $filters
     * @param  ?User  $viewer  Who is asking: the result is limited to Ticket::visibleTo($viewer), and it is the only
     *                         way to see drafts (their own). Null applies no visibility and matches no draft.
     * @return Builder<Ticket>
     */
    public function scopeFilter(Builder $query, array $filters, ?User $viewer = null): Builder
    {
        return $query->when($viewer, fn (Builder $q, User $v) => $q->visibleTo($v))->when($filters['q'] ?? null, function (Builder $q, string $term): void {
            $q->where(function (Builder $inner) use ($term): void {
                $inner->where('reference', 'like', "%{$term}%")->orWhere('title', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%");
                $inner->orWhere('reporter_name', 'like', "%{$term}%")->orWhereHas('company', fn (Builder $company) => $company->matchingName($term));
            });
        })->when($filters['company'] ?? null, function (Builder $q, string $v): void {
            if ($v === self::NO_COMPANY_FILTER) {
                $q->where('kind', 'general');

                return;
            }
            $q->whereHas('company', fn (Builder $company) => $company->matchingName($v));
        })->when($filters['type'] ?? null, fn (Builder $q, string $v) => $q->where('needs_tech', TicketType::from($v)->needsTech()))->when($filters['team_id'] ?? null, fn (Builder $q, $v) => $q->where('team_id', $v))->when($filters['category'] ?? null, fn (Builder $q, $v) => $q->where('category', $v))->when($filters['priority'] ?? null, fn (Builder $q, $v) => $q->where('priority', $v))->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))->when(($filters['status'] ?? null) === TicketStatus::Draft->value, fn (Builder $q) => $q->draftOf($viewer))->when(blank($filters['status'] ?? null), fn (Builder $q) => $q->whereNotIn('status', [TicketStatus::Draft->value, TicketStatus::Archived->value]))->when($filters['assignee_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)));
    }

    /**
     * The one scope rule, used by EVERY list, counter and lookup: the owner sees everything; every
     * other role sees the tickets of their own team, the ones they are assigned to, the ones they follow, the ones
     * they created (which is what keeps a draft its creator's), and the tickets their team still holds an open task
     * on after a handoff. Visibility never depends on the action being attempted.
     *
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->role === UserRole::Owner) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('tickets.created_by', $user->getKey())->orWhereHas('assignees', fn (Builder $a) => $a->where('users.id', $user->getKey()))->orWhereHas('followers', fn (Builder $f) => $f->where('users.id', $user->getKey()));
            if ($user->team_id !== null) {
                $q->orWhere('tickets.team_id', $user->team_id)->orWhereHas('tasks', fn (Builder $t) => $t->where('tasks.team_id', $user->team_id)->whereIn('tasks.status', TaskStatus::valuesOf(TaskStatus::countsAsOpen())));
            }
        });
    }
}
