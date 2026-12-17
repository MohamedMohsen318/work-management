<?php

declare(strict_types=1);

namespace Tests\Feature\Phase2;

use App\Enums\TeamKind;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Enums\WorkflowOwner;
use App\Models\TicketActivity;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Phase2World;
use Tests\TestCase;

/**
 * Paper 4.1 and 4.4: every status has one owner and one holding team kind, every status with no owner has a way out
 * for both team kinds, and the recorded pair lives in ticket_status_histories.owner until phase 4 re-points it at
 * the activity table. This test reads the history table on purpose and is the one test whose home moves in phase 4.
 */
class StatusOwnershipTest extends TestCase
{
    use Phase2World, RefreshDatabase;

    public function test_every_status_has_exactly_the_owner_and_the_holding_kind_the_paper_gives_it(): void
    {
        $expected = [
            'draft' => [null, null],
            'open' => [WorkflowOwner::Operations, TeamKind::Operations],
            'waiting_for_technical' => [WorkflowOwner::Tech, TeamKind::Technical],
            'in_progress' => [WorkflowOwner::Tech, TeamKind::Technical],
            'waiting_for_operations' => [WorkflowOwner::Operations, TeamKind::Operations],
            'waiting_for_customer_response' => [WorkflowOwner::Customer, TeamKind::Operations],
            'on_hold' => [null, null],
            'reopened' => [WorkflowOwner::Tech, TeamKind::Technical],
            'resolved' => [null, null],
            'archived' => [null, null],
        ];

        $actual = array_map(static fn (TicketStatus $s): string => $s->value, TicketStatus::cases());
        sort($actual);
        $wanted = array_keys($expected);
        sort($wanted);

        $this->assertSame($wanted, $actual, 'ten statuses: the nine at f0d5600 plus waiting_for_technical');

        foreach ($expected as $value => [$owner, $kind]) {
            $status = TicketStatus::from($value);

            $this->assertSame($owner, $status->owner(), "owner of {$value}");
            $this->assertSame($owner, $status->workflowOwner(), "workflowOwner() is the same answer as owner() for {$value}");
            $this->assertSame($kind, $status->holdingKind(), "holding kind of {$value}");
        }
    }

    /** 4.4: a status with no owner must have at least one way out, and both team kinds must be able to use it. */
    public function test_every_status_with_no_owner_has_a_way_out_for_both_team_kinds(): void
    {
        foreach (TicketStatus::cases() as $status) {
            if ($status->owner() !== null) {
                continue;
            }

            // A draft is the exception: it is left by its creator, not by a manager (paper 4.2 row 1, 4.3 step 6).
            if ($status->isDraft()) {
                $this->assertSame([TicketStatus::Open], $status->allowedTransitions());

                continue;
            }

            $this->assertNotEmpty($status->allowedTransitions(), "{$status->value} has no outgoing row at all");

            foreach ([TeamKind::Technical, TeamKind::Operations] as $kind) {
                $manager = $kind === TeamKind::Technical ? UserRole::TechnicalTeamManager : UserRole::OperationsTeamManager;

                $reachable = array_filter(
                    $status->allowedTransitions(),
                    static fn (TicketStatus $to): bool => TicketStatus::canTransition($manager, $status, $to, $kind),
                );

                $this->assertNotEmpty($reachable, "{$status->value} cannot be left by the {$kind->value} manager");
            }
        }
    }

    /** The recorded pair lives in the history table until phase 4 (paper 11.3). */
    public function test_a_move_records_the_owner_pair_in_the_history_table(): void
    {
        $operations = $this->operationsTeam();
        $technical = $this->technicalTeam();
        $ticket = $this->ticketIn($operations);

        app(TicketService::class)->changeStatus(
            $ticket,
            TicketStatus::WaitingForTechnical,
            $this->operationsManager($operations),
            $technical->id,
            'Access is ready, please investigate',
        );

        $history = TicketActivity::query()->where('ticket_id', $ticket->id)->whereNotNull('to_status')->latest('id')->firstOrFail();

        $this->assertSame(TicketStatus::Open, $history->from_status);
        $this->assertSame(TicketStatus::WaitingForTechnical, $history->to_status);
        $this->assertSame(WorkflowOwner::Tech, $history->to_workflow_owner, 'the history row records who holds the clock after the move');
        $this->assertSame((int) $technical->id, (int) $ticket->fresh()->team_id, 'the team follows the status');
    }
}
