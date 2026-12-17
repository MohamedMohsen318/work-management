<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The permission matrix, written down once (docs/qa/permission-target.md).
 *
 * Two tables live here:
 *   - MATRIX: for every KIND of action, the answer of each role. A row is role => answer, so a row never depends
 *     on the order of the roles, and a role that is added to QaWorld::PERSONAS without an answer in a row makes
 *     expected() throw and the role-coverage test fail (it does not default to anything).
 *   - all() and restrictedGets(): every action the matrix sends (method, URL, payload) and the kind it belongs to.
 *
 * There is no "legacy" answer any more: the code is at the target, so a cell either answers what the table says or
 * it fails, naming the role, the action and both answers.
 *
 * Three answers exist. ALLOW is a 2xx, a 3xx or a 422 (the request got past authorisation; validation is not our
 * business here). 403 = the item is visible but the action is not allowed. 404 = the item is out of the person's
 * scope. Any other status (405, 419, 429, 401, 5xx...) is not a permission answer at all and fails with a message
 * that says what it means (see answerOf() and whyNotAnAnswer()).
 */
final class PermissionActions
{
    public const ALLOW = 'allow';

    public const FORBIDDEN = '403';

    public const HIDDEN = '404';

    private const A = self::ALLOW;

    private const F = self::FORBIDDEN;

    private const H = self::HIDDEN;

    /**
     * kind => role => answer. Roles are named, never counted: see QaWorld::PERSONAS for who each one is.
     *
     * @var array<string, array<string, 'allow'|'403'|'404'>>
     */
    private const MATRIX = [
        //                admin     pm        creator   assignee  teammate  follower  outsider  client    client_follower
        'ticket_view' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::A],
        'ticket_edit' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::F],
        'ticket_manage' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::F],
        'ticket_share' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::A, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::F],
        'ticket_work' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::F],
        'ticket_owner' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::F],
        'ticket_file' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::H],
        'task_view' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::H, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::H],
        'task_edit' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::F, 'follower' => self::H, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::H],
        'task_manage' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::H, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::H],
        'task_work' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::H, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::H],
        'sprint_view' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::H, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::H],
        'sprint_manage' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::H, 'outsider' => self::H, 'client' => self::H, 'client_follower' => self::H],
        'sprint_page' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'client' => self::F, 'client_follower' => self::F],
        'members_page' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'client' => self::F, 'client_follower' => self::F],
        'managers_only' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'client' => self::F, 'client_follower' => self::F],
        'reports_page' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'client' => self::F, 'client_follower' => self::F],
        'admin_only' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'client' => self::F, 'client_follower' => self::F],
        'open' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'client' => self::A, 'client_follower' => self::A],
        // The URL points at the assignee's own data (employee work page, achievement report): the owner and admins only.
        'owner_or_admin' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::A, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'client' => self::F, 'client_follower' => self::F],
        // The notification belongs to the creator and to nobody else, not even an administrator.
        'notification_owner' => ['admin' => self::F, 'pm' => self::F, 'creator' => self::A, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'client' => self::F, 'client_follower' => self::F],
    ];

    /** @return list<string> every kind of action in the table */
    public static function kinds(): array
    {
        return array_keys(self::MATRIX);
    }

    /**
     * The answer of every role for one kind of action.
     *
     * @return array<string, 'allow'|'403'|'404'>
     */
    public static function outcome(string $kind): array
    {
        return self::MATRIX[$kind] ?? throw new \InvalidArgumentException("The permission table has no row called [{$kind}].");
    }

    /** @return 'allow'|'403'|'404' */
    public static function expected(string $kind, string $role): string
    {
        return self::outcome($kind)[$role]
            ?? throw new \InvalidArgumentException("The permission table has no answer for role [{$role}] in row [{$kind}]: add it to PermissionActions::MATRIX.");
    }

    /**
     * The permission answer behind an HTTP status, or null when the status is not a permission answer at all.
     *
     * @return 'allow'|'403'|'404'|null
     */
    public static function answerOf(int $status): ?string
    {
        return match (true) {
            $status === 403 => self::FORBIDDEN,
            $status === 404 => self::HIDDEN,
            $status >= 200 && $status < 400, $status === 422 => self::ALLOW,
            default => null,
        };
    }

    /** What a status that is not a permission answer means, in words, so the failure says what to fix. */
    public static function whyNotAnAnswer(int $status): string
    {
        return match (true) {
            $status === 405 => 'HTTP 405 means the route does not accept this method: the request never reached the permission check (wrong method in the table, or the route changed)',
            $status === 419 => 'HTTP 419 means the CSRF token or the session expired: the request was refused before any permission check (the test did not send a valid session)',
            $status === 429 => 'HTTP 429 means the request was throttled: the answer says nothing about permissions',
            $status === 401 => 'HTTP 401 means nobody is signed in: the request never reached the permission check',
            $status >= 500 => "HTTP {$status} is a server error: the route crashed instead of answering",
            default => "HTTP {$status} is neither allow (2xx, 3xx, 422), 403 nor 404",
        };
    }

    /** @return 'allow (2xx, 3xx or 422)'|'403 (forbidden)'|'404 (hidden)' */
    public static function describe(string $answer): string
    {
        return match ($answer) {
            self::ALLOW => 'allow (2xx, 3xx or 422)',
            self::FORBIDDEN => '403 (forbidden)',
            self::HIDDEN => '404 (hidden)',
            default => throw new \InvalidArgumentException("Unknown answer [{$answer}]."),
        };
    }

    /**
     * Target for the report export routes (any route named reports.*export*): managers and admin only (D-3).
     * The achievement report is personal and uses the kind 'owner_or_admin' instead.
     */
    public static function exportKind(): string
    {
        return 'managers_only';
    }

    /**
     * @return array{method: string, url: \Closure(QaWorld): string, payload: ?\Closure(QaWorld): array<string, mixed>, kind: string}
     */
    private static function action(string $method, \Closure $url, ?\Closure $payload, string $kind): array
    {
        return ['method' => $method, 'url' => $url, 'payload' => $payload, 'kind' => $kind];
    }

    /**
     * Every route that reads or changes data, as the matrix sends it. The key is the route name (or, for a second
     * way of calling the same route, the route name plus a suffix).
     *
     * @return array<string, array{method: string, url: \Closure(QaWorld): string, payload: ?\Closure(QaWorld): array<string, mixed>, kind: string}>
     */
    public static function all(): array
    {
        $none = fn (QaWorld $w): array => [];

        return [
            // ------------------------------------------------------------ tickets
            'companies.store' => self::action('POST', fn (QaWorld $w) => route('companies.store'), null, 'managers_only'),
            'companies.update' => self::action('PATCH', fn (QaWorld $w) => route('companies.update', $w->company), null, 'managers_only'),
            'companies.status' => self::action('PATCH', fn (QaWorld $w) => route('companies.status', $w->company), null, 'managers_only'),
            'companies.destroy' => self::action('DELETE', fn (QaWorld $w) => route('companies.destroy', $w->company), null, 'managers_only'),
            'companies.merge' => self::action('POST', fn (QaWorld $w) => route('companies.merge', $w->company), null, 'managers_only'),
            'tickets.index' => self::action('GET', fn (QaWorld $w) => route('tickets.index'), null, 'open'),
            'tickets.show' => self::action('GET', fn (QaWorld $w) => route('tickets.show', $w->ticket), null, 'ticket_view'),
            'tickets.create' => self::action('GET', fn (QaWorld $w) => route('tickets.create'), null, 'members_page'),
            'tickets.store' => self::action('POST', fn (QaWorld $w) => route('tickets.store'), $none, 'members_page'),
            'tickets.update' => self::action('PUT', fn (QaWorld $w) => route('tickets.update', $w->ticket), $none, 'ticket_edit'),
            'tickets.destroy' => self::action('DELETE', fn (QaWorld $w) => route('tickets.destroy', $w->ticket), null, 'ticket_manage'),
            'tickets.status' => self::action('PATCH', fn (QaWorld $w) => route('tickets.status', $w->ticket), fn (QaWorld $w) => ['status' => 'in_progress'], 'ticket_edit'),
            'tickets.resolve' => self::action('POST', fn (QaWorld $w) => route('tickets.resolve', $w->ticket), $none, 'ticket_edit'),
            'tickets.share' => self::action('POST', fn (QaWorld $w) => route('tickets.share', $w->ticket), $none, 'ticket_share'),
            'tickets.unshare' => self::action('DELETE', fn (QaWorld $w) => route('tickets.unshare', $w->ticket), null, 'ticket_share'),
            'tickets.follow' => self::action('POST', fn (QaWorld $w) => route('tickets.follow', $w->ticket), null, 'ticket_work'),
            'tickets.unfollow' => self::action('DELETE', fn (QaWorld $w) => route('tickets.unfollow', $w->ticket), null, 'ticket_work'),
            'tickets.comments.store' => self::action('POST', fn (QaWorld $w) => route('tickets.comments.store', $w->ticket), fn (QaWorld $w) => ['body' => 'Looking into it.'], 'ticket_work'),
            'tickets.reminders.store' => self::action('POST', fn (QaWorld $w) => route('tickets.reminders.store', $w->ticket), $none, 'ticket_work'),
            'tickets.attachments.store' => self::action('POST', fn (QaWorld $w) => route('tickets.attachments.store', $w->ticket), $none, 'ticket_edit'),
            'tickets.links.store' => self::action('POST', fn (QaWorld $w) => route('tickets.links.store', $w->ticket), $none, 'ticket_edit'),

            // -------------------------------------------------------------- tasks
            'tasks.index' => self::action('GET', fn (QaWorld $w) => route('tasks.index'), null, 'members_page'),
            'tasks.show' => self::action('GET', fn (QaWorld $w) => route('tasks.show', $w->task), null, 'task_view'),
            'tasks.create' => self::action('GET', fn (QaWorld $w) => route('tasks.create'), null, 'members_page'),
            'tasks.store' => self::action('POST', fn (QaWorld $w) => route('tasks.store'), $none, 'members_page'),
            'tasks.update' => self::action('PUT', fn (QaWorld $w) => route('tasks.update', $w->task), $none, 'task_edit'),
            'tasks.destroy' => self::action('DELETE', fn (QaWorld $w) => route('tasks.destroy', $w->task), null, 'task_manage'),
            // T-06: moving a task between sprints is for managers only, like the backlog.
            'tasks.update.sprint' => self::action('PUT', fn (QaWorld $w) => route('tasks.update', $w->task), fn (QaWorld $w) => ['title' => $w->task->title, 'sprint_id' => $w->sprint->id], 'task_manage'),
            'tasks.complete' => self::action('POST', fn (QaWorld $w) => route('tasks.complete', $w->task), null, 'task_edit'),
            'tasks.comments.store' => self::action('POST', fn (QaWorld $w) => route('tasks.comments.store', $w->task), fn (QaWorld $w) => ['body' => 'On it.'], 'task_work'),
            'tasks.reminders.store' => self::action('POST', fn (QaWorld $w) => route('tasks.reminders.store', $w->task), $none, 'task_work'),
            'tasks.checklist.store' => self::action('POST', fn (QaWorld $w) => route('tasks.checklist.store', $w->task), fn (QaWorld $w) => ['title' => 'Check the logs'], 'task_edit'),
            'tasks.attachments.store' => self::action('POST', fn (QaWorld $w) => route('tasks.attachments.store', $w->task), $none, 'task_edit'),
            'tasks.links.store' => self::action('POST', fn (QaWorld $w) => route('tasks.links.store', $w->task), $none, 'task_edit'),
            'checklist.update' => self::action('PATCH', fn (QaWorld $w) => route('checklist.update', $w->item), fn (QaWorld $w) => ['is_done' => '1'], 'task_edit'),
            'checklist.destroy' => self::action('DELETE', fn (QaWorld $w) => route('checklist.destroy', $w->item), null, 'task_edit'),

            // ------------------------------------------- shared sub-resources
            'comments.destroy' => self::action('DELETE', fn (QaWorld $w) => route('comments.destroy', $w->comment), null, 'ticket_owner'),
            'attachments.download' => self::action('GET', fn (QaWorld $w) => route('attachments.download', $w->attachment), null, 'ticket_file'),
            'attachments.destroy' => self::action('DELETE', fn (QaWorld $w) => route('attachments.destroy', $w->attachment), null, 'ticket_owner'),
            'links.destroy' => self::action('DELETE', fn (QaWorld $w) => route('links.destroy', $w->link), null, 'ticket_edit'),

            // ------------------------------------------------------------ backlog
            'backlog.index' => self::action('GET', fn (QaWorld $w) => route('backlog.index'), null, 'members_page'),
            'backlog.move' => self::action('POST', fn (QaWorld $w) => route('backlog.move'), $none, 'managers_only'),

            // ----------------------------------------------------------- sprints
            'sprints.index' => self::action('GET', fn (QaWorld $w) => route('sprints.index'), null, 'sprint_page'),
            'sprints.show' => self::action('GET', fn (QaWorld $w) => route('sprints.show', $w->sprint), null, 'sprint_view'),
            'sprints.create' => self::action('GET', fn (QaWorld $w) => route('sprints.create'), null, 'managers_only'),
            'sprints.store' => self::action('POST', fn (QaWorld $w) => route('sprints.store'), $none, 'managers_only'),
            'sprints.edit' => self::action('GET', fn (QaWorld $w) => route('sprints.edit', $w->sprint), null, 'sprint_manage'),
            'sprints.update' => self::action('PUT', fn (QaWorld $w) => route('sprints.update', $w->sprint), $none, 'sprint_manage'),
            'sprints.activate' => self::action('POST', fn (QaWorld $w) => route('sprints.activate', $w->sprint), null, 'sprint_manage'),
            'sprints.complete' => self::action('POST', fn (QaWorld $w) => route('sprints.complete', $w->sprint), fn (QaWorld $w) => ['mode' => 'backlog'], 'sprint_manage'),
            'sprints.cancel' => self::action('POST', fn (QaWorld $w) => route('sprints.cancel', $w->sprint), null, 'sprint_manage'),

            // ------------------------------------------------ reports and users
            // Members open the report pages (scoped to their team, T-05); clients get 403. Export routes: see exportKind().
            'reports.tickets' => self::action('GET', fn (QaWorld $w) => route('reports.tickets'), null, 'reports_page'),
            'reports.tasks' => self::action('GET', fn (QaWorld $w) => route('reports.tasks'), null, 'reports_page'),
            'reports.sprints' => self::action('GET', fn (QaWorld $w) => route('reports.sprints'), null, 'reports_page'),
            'users.index' => self::action('GET', fn (QaWorld $w) => route('users.index'), null, 'admin_only'),
            'users.update' => self::action('PATCH', fn (QaWorld $w) => route('users.update', $w->teammate), fn (QaWorld $w) => ['role' => 'team_member'], 'admin_only'),
        ];
    }

    /**
     * The GET pages that are restricted by role or by owner, or that belong to a person alone, and that all() does not
     * already send. Together with all() and the report export routes, every GET route behind "auth" must be here:
     * RouteProtectionTest-style coverage lives in PermissionMatrixTest::test_every_get_route_behind_auth_is_in_a_table.
     *
     * @return array<string, array{method: string, url: \Closure(QaWorld): string, payload: ?\Closure(QaWorld): array<string, mixed>, kind: string}>
     */
    public static function restrictedGets(): array
    {
        return [
            // Pages for the people who work: a client has none (T-02).
            'tasks.workload' => self::action('GET', fn (QaWorld $w) => route('tasks.workload'), null, 'members_page'),
            'tasks.stalled.index' => self::action('GET', fn (QaWorld $w) => route('tasks.stalled.index'), null, 'members_page'),

            // Admin only.
            'activity.index' => self::action('GET', fn (QaWorld $w) => route('activity.index'), null, 'admin_only'),
            'components.index' => self::action('GET', fn (QaWorld $w) => route('components.index'), null, 'admin_only'),
            'companies.index' => self::action('GET', fn (QaWorld $w) => route('companies.index'), null, 'reports_page'),
            'companies.edit' => self::action('GET', fn (QaWorld $w) => route('companies.edit', $w->company), null, 'reports_page'),
            'companies.create' => self::action('GET', fn (QaWorld $w) => route('companies.create'), null, 'managers_only'),
            'admin.clients.create' => self::action('GET', fn (QaWorld $w) => route('admin.clients.create'), null, 'admin_only'),

            // One person's data: the assignee and admins (UserPolicy::viewAchievement), or the notification's own recipient.
            'employees.work' => self::action('GET', fn (QaWorld $w) => route('employees.work', $w->assignee), null, 'owner_or_admin'),
            'notifications.show' => self::action('GET', fn (QaWorld $w) => route('notifications.show', $w->notification), null, 'notification_owner'),

            // Open to every signed-in role, clients included (their own page, or a page scoped by what they may see).
            'tickets.workload' => self::action('GET', fn (QaWorld $w) => route('tickets.workload'), null, 'open'),
            'overview' => self::action('GET', fn (QaWorld $w) => route('overview'), null, 'open'),
            'profile.edit' => self::action('GET', fn (QaWorld $w) => route('profile.edit'), null, 'open'),
            'notifications.index' => self::action('GET', fn (QaWorld $w) => route('notifications.index'), null, 'open'),
            'search' => self::action('GET', fn (QaWorld $w) => route('search', ['q' => 'nothing-matches-this']), null, 'open'),
        ];
    }
}
