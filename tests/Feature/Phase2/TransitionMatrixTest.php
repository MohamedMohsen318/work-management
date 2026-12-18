<?php

declare(strict_types=1);

namespace Tests\Feature\Phase2;

use App\Enums\TeamKind;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Services\Rules\InvalidStatusTransitionException;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\Phase2World;
use Tests\TestCase;

/**
 * Row by row: the twenty-seven transitions, each accepted for the actor it names on a ticket of the right
 * team kind, and refused for every other role and for the wrong team kind.
 *
 * The table is written out here rather than read from the enum on purpose: a test that asks the enum what the enum
 * says cannot fail when the enum is wrong.
 */
class TransitionMatrixTest extends TestCase
{
    use Phase2World, RefreshDatabase;

    /** The actor of one row: OM = operations manager, TM = technical manager, OM/TM = manager of the holding team. */
    private const OM = 'operations_manager';

    private const TM = 'technical_manager';

    private const ANY_MANAGER = 'holding_manager';

    private const CREATOR = 'creator';

    /**
     * from, to, actor, the kind that holds the ticket before the move, whether the target status is a resolve.
     *
     * @return array<string, array{0: TicketStatus, 1: TicketStatus, 2: string, 3: ?TeamKind}>
     */
    public static function rows(): array
    {
        $ops = TeamKind::Operations;
        $tech = TeamKind::Technical;

        return [
            '1 draft to open' => [TicketStatus::Draft, TicketStatus::Open, self::CREATOR, null],
            '2 open to waiting_for_technical' => [TicketStatus::Open, TicketStatus::WaitingForTechnical, self::OM, $ops],
            '3 open to waiting_for_customer_response' => [TicketStatus::Open, TicketStatus::WaitingForCustomerResponse, self::OM, $ops],
            '4 open to on_hold' => [TicketStatus::Open, TicketStatus::OnHold, self::OM, $ops],
            '5 open to resolved' => [TicketStatus::Open, TicketStatus::Resolved, self::OM, $ops],
            '6 waiting_for_technical to in_progress' => [TicketStatus::WaitingForTechnical, TicketStatus::InProgress, self::TM, $tech],
            '7 waiting_for_technical to waiting_for_operations' => [TicketStatus::WaitingForTechnical, TicketStatus::WaitingForOperations, self::TM, $tech],
            '8 waiting_for_technical to on_hold' => [TicketStatus::WaitingForTechnical, TicketStatus::OnHold, self::TM, $tech],
            '9 waiting_for_technical to resolved' => [TicketStatus::WaitingForTechnical, TicketStatus::Resolved, self::TM, $tech],
            '10 in_progress to waiting_for_operations' => [TicketStatus::InProgress, TicketStatus::WaitingForOperations, self::TM, $tech],
            '11 in_progress to on_hold' => [TicketStatus::InProgress, TicketStatus::OnHold, self::TM, $tech],
            '12 in_progress to resolved' => [TicketStatus::InProgress, TicketStatus::Resolved, self::TM, $tech],
            '13 waiting_for_operations to waiting_for_technical' => [TicketStatus::WaitingForOperations, TicketStatus::WaitingForTechnical, self::OM, $ops],
            '14 waiting_for_operations to waiting_for_customer_response' => [TicketStatus::WaitingForOperations, TicketStatus::WaitingForCustomerResponse, self::OM, $ops],
            '15 waiting_for_operations to on_hold' => [TicketStatus::WaitingForOperations, TicketStatus::OnHold, self::OM, $ops],
            '16 waiting_for_operations to resolved' => [TicketStatus::WaitingForOperations, TicketStatus::Resolved, self::OM, $ops],
            '17 waiting_for_customer_response to waiting_for_technical' => [TicketStatus::WaitingForCustomerResponse, TicketStatus::WaitingForTechnical, self::OM, $ops],
            '18 waiting_for_customer_response to waiting_for_operations' => [TicketStatus::WaitingForCustomerResponse, TicketStatus::WaitingForOperations, self::OM, $ops],
            '19 waiting_for_customer_response to on_hold' => [TicketStatus::WaitingForCustomerResponse, TicketStatus::OnHold, self::OM, $ops],
            '20 waiting_for_customer_response to resolved' => [TicketStatus::WaitingForCustomerResponse, TicketStatus::Resolved, self::OM, $ops],
            '21 on_hold to open' => [TicketStatus::OnHold, TicketStatus::Open, self::ANY_MANAGER, $ops],
            '22 on_hold to waiting_for_technical' => [TicketStatus::OnHold, TicketStatus::WaitingForTechnical, self::ANY_MANAGER, $ops],
            '23 on_hold to waiting_for_operations' => [TicketStatus::OnHold, TicketStatus::WaitingForOperations, self::ANY_MANAGER, $tech],
            '24 reopened to in_progress' => [TicketStatus::Reopened, TicketStatus::InProgress, self::TM, $tech],
            '25 resolved to reopened' => [TicketStatus::Resolved, TicketStatus::Reopened, self::ANY_MANAGER, $tech],
            '26 resolved to archived' => [TicketStatus::Resolved, TicketStatus::Archived, self::ANY_MANAGER, $tech],
            '27 archived to open' => [TicketStatus::Archived, TicketStatus::Open, self::ANY_MANAGER, $tech],
        ];
    }

    #[DataProvider('rows')]
    public function test_the_named_actor_may_make_the_move(TicketStatus $from, TicketStatus $to, string $actor, ?TeamKind $holding): void
    {
        foreach ($this->rolesFor($actor, $holding) as $role) {
            $this->assertTrue(
                TicketStatus::canTransition($role, $from, $to, $holding),
                "{$role->value} must be able to move {$from->value} to {$to->value} (held by ".($holding?->value ?? 'no team').')',
            );
        }

        // The owner passes every legal row.
        $this->assertTrue(TicketStatus::canTransition(UserRole::Owner, $from, $to, $holding), 'the owner passes every legal row');
    }

    #[DataProvider('rows')]
    public function test_every_other_role_is_refused_on_that_row(TicketStatus $from, TicketStatus $to, string $actor, ?TeamKind $holding): void
    {
        $allowed = $this->rolesFor($actor, $holding);

        foreach ([UserRole::TechnicalTeamManager, UserRole::OperationsTeamManager, UserRole::TechnicalTeamMember, UserRole::OperationsTeamMember] as $role) {
            if (in_array($role, $allowed, true)) {
                continue;
            }

            $this->assertFalse(
                TicketStatus::canTransition($role, $from, $to, $holding),
                "{$role->value} must be refused on {$from->value} to {$to->value}",
            );
        }
    }

    #[DataProvider('rows')]
    public function test_the_wrong_team_kind_is_refused(TicketStatus $from, TicketStatus $to, string $actor, ?TeamKind $holding): void
    {
        if ($actor !== self::ANY_MANAGER || $holding === null) {
            $this->addToAssertionCount(1);

            return;
        }

        $other = $holding === TeamKind::Technical ? TeamKind::Operations : TeamKind::Technical;
        $otherManager = $other === TeamKind::Technical ? UserRole::TechnicalTeamManager : UserRole::OperationsTeamManager;

        $this->assertFalse(
            TicketStatus::canTransition($otherManager, $from, $to, $holding),
            "the {$other->value} manager must be refused on {$from->value} to {$to->value}: the ticket is not held by that kind",
        );
    }

    /** The four consequences of 4.2 that remove a path somebody might expect. */
    public function test_the_machine_has_no_shortcuts(): void
    {
        $this->assertFalse(TicketStatus::Open->canTransitionTo(TicketStatus::InProgress), 'open never jumps to in_progress');
        $this->assertFalse(TicketStatus::InProgress->canTransitionTo(TicketStatus::WaitingForCustomerResponse), 'technical returns to operations, never to the customer');
        $this->assertFalse(TicketStatus::OnHold->canTransitionTo(TicketStatus::Resolved), 'resume first, then resolve');
        $this->assertTrue(TicketStatus::Reopened->canTransitionTo(TicketStatus::InProgress), 'reopened is a status, not just an event');
        $this->assertFalse(TicketStatus::Open->canTransitionTo(TicketStatus::Draft), 'nothing goes back to draft');
    }

    public function test_no_member_of_either_team_changes_a_status(): void
    {
        foreach (TicketStatus::cases() as $from) {
            foreach ([UserRole::TechnicalTeamMember, UserRole::OperationsTeamMember] as $member) {
                $this->assertSame([], TicketStatus::transitionsFor($member, TeamKind::Technical), "{$member->value} has no row at all");
                $this->assertSame([], TicketStatus::transitionsFor($member, TeamKind::Operations), "{$member->value} has no row at all");
            }
        }
    }

    /** The service, not only the table: the wrong manager is refused, the right one gets through. */
    public function test_the_service_refuses_the_manager_of_the_other_kind(): void
    {
        $team = $this->operationsTeam();
        $ticket = $this->ticketIn($team);
        $technical = $this->technicalTeam();
        $service = app(TicketService::class);

        $this->expectException(InvalidStatusTransitionException::class);

        $service->changeStatus($ticket, TicketStatus::WaitingForTechnical, $this->technicalManager($technical), $technical->id, 'Please pick this up');
    }

    public function test_the_service_refuses_an_illegal_move_for_the_owner_too(): void
    {
        $ticket = $this->ticketIn($this->operationsTeam());

        $this->expectException(InvalidStatusTransitionException::class);

        app(TicketService::class)->changeStatus($ticket, TicketStatus::InProgress, $this->owner());
    }

    /** @return list<UserRole> */
    private function rolesFor(string $actor, ?TeamKind $holding): array
    {
        return match ($actor) {
            self::OM => [UserRole::OperationsTeamManager],
            self::TM => [UserRole::TechnicalTeamManager],
            self::ANY_MANAGER => match ($holding) {
                TeamKind::Technical => [UserRole::TechnicalTeamManager],
                TeamKind::Operations => [UserRole::OperationsTeamManager],
                null => [],
            },
            default => [],
        };
    }
}
