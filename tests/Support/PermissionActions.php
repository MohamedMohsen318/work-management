<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The permission matrix, written down once, in the TARGET form agreed in docs/qa/permission-target.md.
 *
 * Every action has:
 *   - the request to send,
 *   - a "kind" = the target rule (see outcome()): who gets allow / 403 (visible but not allowed) / 404 (out of scope),
 *   - the "legacy" list = the roles that get through TODAY (role + involvement, no team scope, always 403).
 *
 * PermissionMatrixTest compares the real answer with both: equal to the target = pass, equal to the legacy answer
 * where the target differs = "incomplete, waiting for T-xx" (the owner has not delivered yet), anything else = fail.
 * So the suite is green on today's code and each owner's delivery flips cells to real passes by itself.
 *
 * Roles: admin, pm, creator, assignee, teammate (same team), follower (other team, follows the ticket),
 * outsider (other team), client (stakeholder, no relation), client_follower (stakeholder who follows the ticket).
 */
final class PermissionActions
{
    public const ALLOW = 'allow';

    public const FORBIDDEN = '403';

    public const HIDDEN = '404';

    /** T-ids that explain a difference between today and the target, per kind. */
    private const IDS = [
        'ticket_view' => 'T-01, T-02',
        'ticket_edit' => 'T-01, T-02',
        'ticket_manage' => 'T-01, T-02',
        'ticket_share' => 'T-01, T-02, T-03',
        'ticket_work' => 'T-01, T-02, T-04',
        'ticket_owner' => 'T-01, T-02',
        'ticket_file' => 'T-01, T-02',
        'task_view' => 'T-01, T-02',
        'task_edit' => 'T-01, T-02',
        'task_manage' => 'T-01, T-02, T-06',
        'task_work' => 'T-01, T-02',
        'sprint_view' => 'T-01, T-02',
        'sprint_manage' => 'T-01, T-02',
        'sprint_page' => 'T-02',
        'members_page' => 'T-02',
        'managers_only' => 'T-02, T-06',
        'reports_page' => 'T-02, T-05',
        'admin_only' => 'T-02',
        'open' => 'T-02',
    ];

    /**
     * The target answer for one kind of action and one role.
     *
     * @return 'allow'|'403'|'404'
     */
    public static function outcome(string $kind, string $role): string
    {
        $a = self::ALLOW;
        $f = self::FORBIDDEN;
        $h = self::HIDDEN;

        $rows = [
            //                    admin pm  creator assignee teammate follower outsider client client_follower
            'ticket_view' => [$a, $a, $a, $a, $a, $a, $h, $h, $a],
            'ticket_edit' => [$a, $a, $a, $a, $f, $f, $h, $h, $f],
            'ticket_manage' => [$a, $a, $f, $f, $f, $f, $h, $h, $f],
            'ticket_share' => [$a, $a, $f, $a, $f, $f, $h, $h, $f],
            'ticket_work' => [$a, $a, $a, $a, $a, $a, $h, $h, $f],
            'ticket_owner' => [$a, $a, $a, $f, $f, $f, $h, $h, $f],
            'ticket_file' => [$a, $a, $a, $a, $a, $a, $h, $h, $h],
            'task_view' => [$a, $a, $a, $a, $a, $h, $h, $h, $h],
            'task_edit' => [$a, $a, $a, $a, $f, $h, $h, $h, $h],
            'task_manage' => [$a, $a, $f, $f, $f, $h, $h, $h, $h],
            'task_work' => [$a, $a, $a, $a, $a, $h, $h, $h, $h],
            'sprint_view' => [$a, $a, $a, $a, $a, $h, $h, $h, $h],
            'sprint_manage' => [$a, $a, $f, $f, $f, $h, $h, $h, $h],
            'sprint_page' => [$a, $a, $a, $a, $a, $a, $a, $f, $f],
            'members_page' => [$a, $a, $a, $a, $a, $a, $a, $f, $f],
            'managers_only' => [$a, $a, $f, $f, $f, $f, $f, $f, $f],
            'reports_page' => [$a, $a, $a, $a, $a, $a, $a, $f, $f],
            'admin_only' => [$a, $f, $f, $f, $f, $f, $f, $f, $f],
            'open' => [$a, $a, $a, $a, $a, $a, $a, $a, $a],
        ];

        $index = array_search($role, QaWorld::ROLES, true);

        return $rows[$kind][$index] ?? throw new \InvalidArgumentException("Unknown kind [{$kind}] or role [{$role}]");
    }

    /** What today's code answers for a role: legacy lists use the old seven roles, so the new ones are mapped. */
    public static function legacyOutcome(string $role, array $legacyRoles): string
    {
        $old = match ($role) {
            'follower' => 'outsider',
            'client', 'client_follower' => 'stakeholder',
            default => $role,
        };

        return in_array($old, $legacyRoles, true) ? self::ALLOW : self::FORBIDDEN;
    }

    public static function ids(string $kind): string
    {
        return self::IDS[$kind] ?? '';
    }

    /**
     * @return array<string, array{0: string, 1: \Closure(QaWorld): string, 2: ?\Closure(QaWorld): array<string, mixed>, 3: string, 4: list<string>}>
     *                                                                                                                                                  action => [method, url, payload, kind, legacy roles allowed today]
     */
    public static function all(): array
    {
        $managers = ['admin', 'pm'];
        $updaters = ['admin', 'pm', 'creator', 'assignee'];
        $workers = ['admin', 'pm', 'creator', 'assignee', 'teammate', 'outsider'];
        $everyone = ['admin', 'pm', 'creator', 'assignee', 'teammate', 'outsider', 'stakeholder'];
        $sharers = ['admin', 'assignee'];
        $owners = ['admin', 'pm', 'creator'];
        $adminOnly = ['admin'];

        return [
            // ------------------------------------------------------------ tickets
            'tickets.index' => ['GET', fn (QaWorld $w) => route('tickets.index'), null, 'open', $everyone],
            'tickets.show' => ['GET', fn (QaWorld $w) => route('tickets.show', $w->ticket), null, 'ticket_view', $everyone],
            'tickets.create' => ['GET', fn (QaWorld $w) => route('tickets.create'), null, 'members_page', $workers],
            'tickets.store' => ['POST', fn (QaWorld $w) => route('tickets.store'), fn (QaWorld $w) => [], 'members_page', $workers],
            'tickets.update' => ['PUT', fn (QaWorld $w) => route('tickets.update', $w->ticket), fn (QaWorld $w) => [], 'ticket_edit', $updaters],
            'tickets.destroy' => ['DELETE', fn (QaWorld $w) => route('tickets.destroy', $w->ticket), null, 'ticket_manage', $managers],
            'tickets.status' => ['PATCH', fn (QaWorld $w) => route('tickets.status', $w->ticket), fn (QaWorld $w) => ['status' => 'in_progress'], 'ticket_edit', $updaters],
            'tickets.resolve' => ['POST', fn (QaWorld $w) => route('tickets.resolve', $w->ticket), fn (QaWorld $w) => [], 'ticket_edit', $updaters],
            'tickets.share' => ['POST', fn (QaWorld $w) => route('tickets.share', $w->ticket), fn (QaWorld $w) => [], 'ticket_share', $sharers],
            'tickets.unshare' => ['DELETE', fn (QaWorld $w) => route('tickets.unshare', $w->ticket), null, 'ticket_share', $sharers],
            'tickets.follow' => ['POST', fn (QaWorld $w) => route('tickets.follow', $w->ticket), null, 'ticket_work', $everyone],
            'tickets.unfollow' => ['DELETE', fn (QaWorld $w) => route('tickets.unfollow', $w->ticket), null, 'ticket_work', $everyone],
            'tickets.comments.store' => ['POST', fn (QaWorld $w) => route('tickets.comments.store', $w->ticket), fn (QaWorld $w) => ['body' => 'Looking into it.'], 'ticket_work', $workers],
            'tickets.reminders.store' => ['POST', fn (QaWorld $w) => route('tickets.reminders.store', $w->ticket), fn (QaWorld $w) => [], 'ticket_work', $workers],
            'tickets.attachments.store' => ['POST', fn (QaWorld $w) => route('tickets.attachments.store', $w->ticket), fn (QaWorld $w) => [], 'ticket_edit', $updaters],
            'tickets.links.store' => ['POST', fn (QaWorld $w) => route('tickets.links.store', $w->ticket), fn (QaWorld $w) => [], 'ticket_edit', $updaters],

            // -------------------------------------------------------------- tasks
            'tasks.index' => ['GET', fn (QaWorld $w) => route('tasks.index'), null, 'members_page', $everyone],
            'tasks.show' => ['GET', fn (QaWorld $w) => route('tasks.show', $w->task), null, 'task_view', $everyone],
            'tasks.create' => ['GET', fn (QaWorld $w) => route('tasks.create'), null, 'members_page', $workers],
            'tasks.store' => ['POST', fn (QaWorld $w) => route('tasks.store'), fn (QaWorld $w) => [], 'members_page', $workers],
            'tasks.update' => ['PUT', fn (QaWorld $w) => route('tasks.update', $w->task), fn (QaWorld $w) => [], 'task_edit', $updaters],
            'tasks.destroy' => ['DELETE', fn (QaWorld $w) => route('tasks.destroy', $w->task), null, 'task_manage', $managers],
            // T-06: moving a task between sprints is for managers only, like the backlog.
            'tasks.update.sprint' => ['PUT', fn (QaWorld $w) => route('tasks.update', $w->task), fn (QaWorld $w) => ['title' => $w->task->title, 'sprint_id' => $w->sprint->id], 'task_manage', $updaters],
            'tasks.complete' => ['POST', fn (QaWorld $w) => route('tasks.complete', $w->task), null, 'task_edit', $updaters],
            'tasks.comments.store' => ['POST', fn (QaWorld $w) => route('tasks.comments.store', $w->task), fn (QaWorld $w) => ['body' => 'On it.'], 'task_work', $workers],
            'tasks.reminders.store' => ['POST', fn (QaWorld $w) => route('tasks.reminders.store', $w->task), fn (QaWorld $w) => [], 'task_work', $workers],
            'tasks.checklist.store' => ['POST', fn (QaWorld $w) => route('tasks.checklist.store', $w->task), fn (QaWorld $w) => ['title' => 'Check the logs'], 'task_edit', $updaters],
            'tasks.attachments.store' => ['POST', fn (QaWorld $w) => route('tasks.attachments.store', $w->task), fn (QaWorld $w) => [], 'task_edit', $updaters],
            'tasks.links.store' => ['POST', fn (QaWorld $w) => route('tasks.links.store', $w->task), fn (QaWorld $w) => [], 'task_edit', $updaters],
            'checklist.update' => ['PATCH', fn (QaWorld $w) => route('checklist.update', $w->item), fn (QaWorld $w) => ['is_done' => '1'], 'task_edit', $updaters],
            'checklist.destroy' => ['DELETE', fn (QaWorld $w) => route('checklist.destroy', $w->item), null, 'task_edit', $updaters],

            // ------------------------------------------- shared sub-resources
            'comments.destroy' => ['DELETE', fn (QaWorld $w) => route('comments.destroy', $w->comment), null, 'ticket_owner', $owners],
            'attachments.download' => ['GET', fn (QaWorld $w) => route('attachments.download', $w->attachment), null, 'ticket_file', $everyone],
            'attachments.destroy' => ['DELETE', fn (QaWorld $w) => route('attachments.destroy', $w->attachment), null, 'ticket_owner', $owners],
            'links.destroy' => ['DELETE', fn (QaWorld $w) => route('links.destroy', $w->link), null, 'ticket_edit', $updaters],

            // ------------------------------------------------------------ backlog
            'backlog.index' => ['GET', fn (QaWorld $w) => route('backlog.index'), null, 'members_page', $everyone],
            'backlog.move' => ['POST', fn (QaWorld $w) => route('backlog.move'), fn (QaWorld $w) => [], 'managers_only', $managers],

            // ----------------------------------------------------------- sprints
            'sprints.index' => ['GET', fn (QaWorld $w) => route('sprints.index'), null, 'sprint_page', $everyone],
            'sprints.show' => ['GET', fn (QaWorld $w) => route('sprints.show', $w->sprint), null, 'sprint_view', $everyone],
            'sprints.create' => ['GET', fn (QaWorld $w) => route('sprints.create'), null, 'managers_only', $managers],
            'sprints.store' => ['POST', fn (QaWorld $w) => route('sprints.store'), fn (QaWorld $w) => [], 'managers_only', $managers],
            'sprints.edit' => ['GET', fn (QaWorld $w) => route('sprints.edit', $w->sprint), null, 'sprint_manage', $managers],
            'sprints.update' => ['PUT', fn (QaWorld $w) => route('sprints.update', $w->sprint), fn (QaWorld $w) => [], 'sprint_manage', $managers],
            'sprints.activate' => ['POST', fn (QaWorld $w) => route('sprints.activate', $w->sprint), null, 'sprint_manage', $managers],
            'sprints.complete' => ['POST', fn (QaWorld $w) => route('sprints.complete', $w->sprint), fn (QaWorld $w) => ['mode' => 'backlog'], 'sprint_manage', $managers],
            'sprints.cancel' => ['POST', fn (QaWorld $w) => route('sprints.cancel', $w->sprint), null, 'sprint_manage', $managers],

            // ------------------------------------------------ reports and users
            // Target: members open the report pages (scoped to their team, T-05); clients get 403. Export routes: see exportRoutes().
            'reports.tickets' => ['GET', fn (QaWorld $w) => route('reports.tickets'), null, 'reports_page', $everyone],
            'reports.tasks' => ['GET', fn (QaWorld $w) => route('reports.tasks'), null, 'reports_page', $everyone],
            'reports.sprints' => ['GET', fn (QaWorld $w) => route('reports.sprints'), null, 'reports_page', $everyone],
            'users.index' => ['GET', fn (QaWorld $w) => route('users.index'), null, 'admin_only', $adminOnly],
            'users.update' => ['PATCH', fn (QaWorld $w) => route('users.update', $w->teammate), fn (QaWorld $w) => ['role' => 'team_member'], 'admin_only', $adminOnly],
        ];
    }

    /**
     * Target for the report export routes (any route named reports.*export*): managers and admin only (D-3).
     * Today every signed-in user gets through, so the legacy list is everybody.
     */
    public static function exportKind(): string
    {
        return 'managers_only';
    }
}
