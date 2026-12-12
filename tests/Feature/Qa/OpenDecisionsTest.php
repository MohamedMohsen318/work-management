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
     * CLOSED: decision D-2 is built. Registration is invite-only and a client account is created by an admin.
     * /register answers 404 and creates nobody; the admin screen is covered by
     * tests/Feature/Auth/InviteOnlyRegistrationTest.php.
     */
    public function test_self_registration_is_refused_and_creates_no_account(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Mallory', 'username' => 'mallory', 'email' => 'mallory@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertGuest();
    }
}
