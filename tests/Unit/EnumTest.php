<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\CompleteSprintMode;
use App\Enums\NotificationType;
use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketActivityAction;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Enums\WorkflowOwner;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnumTest extends TestCase
{
    /** @return array<string, array{0: class-string}> */
    public static function enums(): array
    {
        return [
            'role' => [UserRole::class], 'priority' => [Priority::class], 'workflow owner' => [WorkflowOwner::class],
            'ticket category' => [TicketCategory::class], 'ticket status' => [TicketStatus::class], 'task status' => [TaskStatus::class], 'sprint status' => [SprintStatus::class],
            'resolution' => [ResolutionResult::class], 'complete mode' => [CompleteSprintMode::class],
            'notification type' => [NotificationType::class], 'activity event' => [TicketActivityAction::class],
        ];
    }

    #[DataProvider('enums')]
    public function test_every_case_has_a_real_translation_in_both_languages(string $enum): void
    {
        foreach (['en', 'ar'] as $locale) {
            App::setLocale($locale);

            foreach ($enum::cases() as $case) {
                $key = 'enums.'.$enum::langKey().'.'.$case->value;
                $this->assertNotSame($key, $case->label(), "missing [$locale] translation for $key");
                $this->assertNotSame('', trim($case->label()));
            }
        }
    }

    #[DataProvider('enums')]
    public function test_options_are_value_to_label_pairs(string $enum): void
    {
        $this->assertSame($enum::values(), array_keys($enum::options()));
    }

    public function test_ticket_status_machine(): void
    {
        // Paper 4.2: open is the operations queue, so a ticket goes to waiting_for_technical before any work starts,
        // and every row that leaves a status may resolve except on_hold and reopened.
        $this->assertTrue(TicketStatus::Open->canTransitionTo(TicketStatus::WaitingForTechnical));
        $this->assertFalse(TicketStatus::Open->canTransitionTo(TicketStatus::InProgress));
        $this->assertTrue(TicketStatus::WaitingForTechnical->canTransitionTo(TicketStatus::InProgress));
        $this->assertTrue(TicketStatus::WaitingForCustomerResponse->canTransitionTo(TicketStatus::WaitingForOperations));
        $this->assertTrue(TicketStatus::InProgress->canBeResolved());
        $this->assertSame([TicketStatus::Reopened, TicketStatus::Archived], TicketStatus::Resolved->allowedTransitions());
        $this->assertTrue(TicketStatus::Open->canTransitionTo(TicketStatus::Resolved));
        $this->assertFalse(TicketStatus::Open->canTransitionTo(TicketStatus::Reopened));
        $this->assertFalse(TicketStatus::Reopened->canTransitionTo(TicketStatus::Resolved), 'a reopened ticket goes back into progress first');
        $this->assertFalse(TicketStatus::InProgress->canTransitionTo(TicketStatus::InProgress), 'a status never lists itself');

        foreach (TicketStatus::cases() as $status) {
            $this->assertNotContains($status, $status->allowedTransitions());
            $this->assertNotEmpty($status->allowedTransitions());
        }
    }

    public function test_every_status_has_a_defined_workflow_owner_rule(): void
    {
        $this->assertSame(WorkflowOwner::Operations, TicketStatus::Open->workflowOwner());
        $this->assertSame(WorkflowOwner::Tech, TicketStatus::InProgress->workflowOwner());
        $this->assertSame(WorkflowOwner::Tech, TicketStatus::Reopened->workflowOwner());
        $this->assertSame(WorkflowOwner::Customer, TicketStatus::WaitingForCustomerResponse->workflowOwner());
        $this->assertNull(TicketStatus::Resolved->workflowOwner(), 'the clock stops when resolved');
        $this->assertNull(TicketStatus::OnHold->workflowOwner(), 'the clock stops on hold');
    }

    public function test_priority_weights_are_strictly_ordered(): void
    {
        $this->assertGreaterThan(Priority::High->weight(), Priority::Critical->weight());
        $this->assertGreaterThan(Priority::Medium->weight(), Priority::High->weight());
        $this->assertGreaterThan(Priority::Low->weight(), Priority::Medium->weight());
        $this->assertTrue(Priority::High->isUrgent());
        $this->assertFalse(Priority::Medium->isUrgent());
    }

    public function test_task_and_sprint_state_helpers(): void
    {
        $this->assertTrue(TaskStatus::Completed->isFinished());
        $this->assertTrue(TaskStatus::Cancelled->isFinished());
        $this->assertTrue(TaskStatus::Blocked->isOpen());
        $this->assertTrue(SprintStatus::Planned->acceptsTasks());
        $this->assertTrue(SprintStatus::Active->acceptsTasks());
        $this->assertFalse(SprintStatus::Completed->acceptsTasks());
        $this->assertTrue(SprintStatus::Cancelled->isClosed());
    }

    /** @return array<string, array{0: UserRole, 1: bool, 2: bool, 3: bool}> role, isAdmin, canManageProjects, canWork */
    public static function roleCapabilities(): array
    {
        return [
            'owner' => [UserRole::Owner, true, true, true],
            'technical manager' => [UserRole::TechnicalTeamManager, false, true, true],
            'operations manager' => [UserRole::OperationsTeamManager, false, true, true],
            'technical member' => [UserRole::TechnicalTeamMember, false, false, true],
            'operations member' => [UserRole::OperationsTeamMember, false, false, true],
        ];
    }

    #[DataProvider('roleCapabilities')]
    public function test_role_capabilities(UserRole $role, bool $isAdmin, bool $manages, bool $works): void
    {
        $this->assertSame($isAdmin, $role->isAdmin());
        $this->assertSame($manages, $role->canManageProjects());
        $this->assertSame($works, $role->canWork());
    }

    public function test_every_role_has_a_row_in_the_capability_table(): void
    {
        $listed = array_map(fn (array $row): UserRole => $row[0], array_values(self::roleCapabilities()));

        foreach (UserRole::cases() as $role) {
            $this->assertContains($role, $listed, "UserRole::{$role->name} has no row in EnumTest::roleCapabilities(): state what it may do.");
        }
    }
}
