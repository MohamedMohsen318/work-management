<?php

declare(strict_types=1);

namespace Tests\Feature\Phase4;

use App\Enums\SprintActivityAction;
use App\Enums\TaskActivityAction;
use App\Enums\TicketActivityAction;
use App\Enums\UserEventAction;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every one of the 24 cases of the old App\Enums\ActivityEvent at f0d5600 is either present in a new table or
 * explicitly mapped to one (paper 2.6.2). The list below is that inventory, written once, and the test fails if a
 * case loses its home.
 */
class ActivityInventoryCoverageTest extends TestCase
{
    /** old event => [table, new action] */
    public const INVENTORY = [
        'created' => ['ticket|task|sprint', 'created'],
        'updated' => ['ticket|task|sprint', 'updated'],
        'deleted' => ['ticket|task|sprint', 'deleted'],
        'status_changed' => ['ticket|task', 'status_changed'],
        'priority_changed' => ['ticket|task', 'priority_changed'],
        'resolved' => ['ticket', 'resolved'],
        'reopened' => ['ticket', 'reopened'],
        'assignees_changed' => ['ticket|task', 'assignees_changed'],
        'follower_added' => ['ticket', 'follower_added'],
        'follower_removed' => ['ticket', 'follower_removed'],
        'comment_added' => ['ticket|task', 'comment_added'],
        'attachment_added' => ['ticket|task', 'attachment_added'],
        'attachment_removed' => ['ticket|task', 'attachment_removed'],
        'link_added' => ['ticket|task', 'link_added'],
        'link_removed' => ['ticket|task', 'link_removed'],
        'checklist_updated' => ['task', 'checklist_updated'],
        'reminder_created' => ['ticket|task', 'reminder_created'],
        'moved_to_sprint' => ['task', 'moved_to_sprint'],
        'moved_to_backlog' => ['task', 'moved_to_backlog'],
        'sprint_completed' => ['sprint', 'sprint_completed'],
        'sprint_activated' => ['sprint', 'sprint_activated'],
        'sprint_cancelled' => ['sprint', 'sprint_cancelled'],
        'task_completed' => ['task', 'completed'],
        'role_changed' => ['user', 'role_changed'],
    ];

    public function test_the_inventory_has_the_twenty_four_cases_the_old_enum_had(): void
    {
        $this->assertCount(24, self::INVENTORY);
    }

    #[DataProvider('inventory')]
    public function test_every_old_case_has_a_home(string $old, string $tables, string $action): void
    {
        foreach (explode('|', $tables) as $table) {
            $values = match ($table) {
                'ticket' => TicketActivityAction::values(),
                'task' => TaskActivityAction::values(),
                'sprint' => SprintActivityAction::values(),
                'user' => UserEventAction::values(),
            };

            $this->assertContains($action, $values, $old.' lands in '.$table.' as '.$action);
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function inventory(): iterable
    {
        foreach (self::INVENTORY as $old => [$tables, $action]) {
            yield $old => [$old, $tables, $action];
        }
    }

    public function test_the_only_renamed_case_is_task_completed(): void
    {
        $this->assertSame(['task_completed'], array_keys(array_filter(self::INVENTORY, fn (array $row, string $old): bool => $old !== $row[1], ARRAY_FILTER_USE_BOTH)));
    }
}
