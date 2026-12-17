<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\TeamKind;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;

/**
 * The fixtures the Phase 2 rules need: two teams of different kinds, a person per role, and the ticket and task that
 * carry them. Written with explicit roles and explicit kinds, so a test says what it means and no factory state has
 * to exist for it.
 */
trait Phase2World
{
    protected function teamOf(string $kind): Team
    {
        $team = Team::factory()->create();
        $team->forceFill(['kind' => $kind])->save();

        return $team->refresh();
    }

    protected function technicalTeam(): Team
    {
        return $this->teamOf(TeamKind::Technical->value);
    }

    protected function operationsTeam(): Team
    {
        return $this->teamOf(TeamKind::Operations->value);
    }

    protected function person(UserRole $role, ?Team $team = null): User
    {
        return User::factory()->create([
            'role' => $role,
            'team_id' => $role === UserRole::Owner ? null : ($team?->id ?? $this->technicalTeam()->id),
            'is_active' => true,
        ]);
    }

    protected function owner(): User
    {
        return $this->person(UserRole::Owner);
    }

    protected function technicalManager(?Team $team = null): User
    {
        return $this->person(UserRole::TechnicalTeamManager, $team ?? $this->technicalTeam());
    }

    protected function operationsManager(?Team $team = null): User
    {
        return $this->person(UserRole::OperationsTeamManager, $team ?? $this->operationsTeam());
    }

    protected function technicalMember(?Team $team = null): User
    {
        return $this->person(UserRole::TechnicalTeamMember, $team ?? $this->technicalTeam());
    }

    protected function operationsMember(?Team $team = null): User
    {
        return $this->person(UserRole::OperationsTeamMember, $team ?? $this->operationsTeam());
    }

    protected function ticketIn(Team $team, TicketStatus $status = TicketStatus::Open, ?User $creator = null): Ticket
    {
        return Ticket::factory()->create([
            'team_id' => $team->id,
            'status' => $status,
            'created_by' => ($creator ?? $this->operationsMember($team))->id,
        ]);
    }

    protected function taskOn(Ticket $ticket, Team $team, ?string $status = null, ?User $creator = null): Task
    {
        $task = Task::factory()->create([
            'ticket_id' => $ticket->id,
            'team_id' => $team->id,
            'created_by' => ($creator ?? $this->technicalManager($team))->id,
        ]);

        if ($status !== null) {
            $task->forceFill(['status' => $status])->save();
        }

        return $task->refresh();
    }
}
