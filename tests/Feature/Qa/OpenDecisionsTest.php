<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use Tests\TestCase;

/**
 * Tests that are written down but cannot be real yet, because the rule they would check is not decided or not
 * built. Each one names its owner. They report as "incomplete" (not as failures); when the rule exists, put the
 * body in and delete the markTestIncomplete line.
 */
class OpenDecisionsTest extends TestCase
{
    // CLOSED: the task transition map exists (TaskStatus::allowedTransitions, enforced in TaskService::applyStatus) and
    // is covered by tests/Unit/TaskStatusTransitionsTest.php and DraftTaskTest.

    // CLOSED: decision D-3 is taken. Role and team limits on reports are the matrix cells reports.* and the export
    // test in PermissionMatrixTest (waiting for T-05).

    // CLOSED: finding S-04 is fixed (App\Services\Reports\CsvRow) and covered by tests/Feature/Reports/CsvFormulaTest.php.

    /**
     * OPEN (owner: project lead). Self-registration is open (/register) and every signed-in user can read every
     * ticket, task and attachment. If registration becomes invite-only or approval-based, add: a fresh account
     * cannot open tickets.show / attachments.download until approved.
     */
    public function test_a_self_registered_account_has_limited_reach(): void
    {
        $this->markTestIncomplete('D-2 is decided (invitation only, clients created by the admin) but not built: /register is still open (security-review.md S-01).');
    }
}
