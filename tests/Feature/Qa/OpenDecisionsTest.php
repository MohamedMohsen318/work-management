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
    /**
     * OPEN (owner: tasks). Tickets have a transition map (TicketStatus::allowedTransitions) and the tests prove it;
     * TaskStatus has none, so tasks.update accepts any status from any status (a completed task can jump to
     * "to do", a cancelled one can come back, "blocked" skips review).
     *
     * When decided: for every pair (from, to) not in the map, PUT tasks.update with status=to and expect no change
     * plus an error flash; for every pair in the map expect the change, the history and completed_at / blocked_at.
     */
    public function test_task_status_follows_a_transition_map(): void
    {
        $this->markTestIncomplete('TaskStatus has no transition map yet (decision needed from the tasks owner).');
    }

    /**
     * OPEN (owner: reports). The view-reports gate returns true for every signed-in user, stakeholders included.
     * PermissionMatrixTest pins that as today's behaviour. If reports become role-restricted, change the roles in
     * PermissionActions (reports.*) and add a test that a stakeholder gets 403 on the CSV export as well.
     */
    public function test_reports_are_restricted_by_role(): void
    {
        $this->markTestIncomplete('view-reports is open to every signed-in user by decision; revisit with the reports owner.');
    }

    /**
     * KNOWN GAP (owner: reports, finding S-04). reports.tickets.export writes titles, team and category names with
     * fputcsv as they are, so a ticket titled `=HYPERLINK("https://evil.example","click")` becomes a live formula
     * when the CSV is opened in Excel. The XLSX exporter already keeps such text as text; the CSV does not.
     * The backlog says the CSV layout must not change, so the fix has to be limited to cells that start with
     * = + - @ (tab or carriage return too).
     *
     * When fixed: create a ticket titled `=1+1`, GET reports.tickets.export, parse the CSV and expect the cell NOT
     * to start with `=` (typically prefixed with a single quote), while normal titles stay byte for byte unchanged.
     */
    public function test_the_csv_export_does_not_turn_titles_into_formulas(): void
    {
        $this->markTestIncomplete('CSV export does not neutralise cells starting with = + - @ (security-review.md S-04).');
    }

    /**
     * OPEN (owner: project lead). Self-registration is open (/register) and every signed-in user can read every
     * ticket, task and attachment. If registration becomes invite-only or approval-based, add: a fresh account
     * cannot open tickets.show / attachments.download until approved.
     */
    public function test_a_self_registered_account_has_limited_reach(): void
    {
        $this->markTestIncomplete('Open registration plus universal read access is a product decision (see security-review.md S-01).');
    }
}
