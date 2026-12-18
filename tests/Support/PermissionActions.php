<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The permission matrix, written down once (the role rules in docs/architecture.md).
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
        //                admin     pm        creator   assignee  teammate  follower  outsider
        'ticket_view' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::H, 'ops_pm' => self::H],
        'ticket_create' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::A, 'outsider' => self::A, 'ops_pm' => self::A],
        'ticket_status' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        'ticket_resolve' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        'task_create' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'ops_pm' => self::A],
        'company_write' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'ops_pm' => self::A],
        'ticket_edit' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::A, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        'ticket_manage' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        'ticket_share' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        'ticket_work' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::H, 'ops_pm' => self::H],
        'ticket_owner' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::A, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        'attachment_delete' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        // The words of a comment are the author's: an admin who did not write it may delete it, not rewrite it.
        'comment_author' => ['admin' => self::F, 'pm' => self::F, 'creator' => self::A, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::H, 'ops_pm' => self::H],
        'task_complete' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::A, 'teammate' => self::F, 'follower' => self::H, 'outsider' => self::H, 'ops_pm' => self::H],
        'ticket_file' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::H, 'ops_pm' => self::H],
        'task_view' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::H, 'outsider' => self::H, 'ops_pm' => self::H],
        'task_edit' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::H, 'outsider' => self::H, 'ops_pm' => self::H],
        'task_manage' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::H, 'outsider' => self::H, 'ops_pm' => self::H],
        'task_work' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::H, 'outsider' => self::H, 'ops_pm' => self::H],
        'sprint_view' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::H, 'outsider' => self::H, 'ops_pm' => self::H],
        'sprint_manage' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::H, 'outsider' => self::H, 'ops_pm' => self::H],
        'sprint_page' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'ops_pm' => self::A],
        'members_page' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'ops_pm' => self::A],
        'managers_only' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'ops_pm' => self::F],
        // The cluster screens group tickets across companies, so they are a management view (IssueClusterPolicy).
        'cluster_page' => ['admin' => self::A, 'pm' => self::A, 'ops_pm' => self::A, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F],
        'reports_page' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'ops_pm' => self::A],
        'admin_only' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'ops_pm' => self::F],
        'open' => ['admin' => self::A, 'pm' => self::A, 'creator' => self::A, 'assignee' => self::A, 'teammate' => self::A, 'follower' => self::A, 'outsider' => self::A, 'ops_pm' => self::A],
        // The URL points at the assignee's own data (employee work page, achievement report): the owner and admins only.
        'owner_or_admin' => ['admin' => self::A, 'pm' => self::F, 'creator' => self::F, 'assignee' => self::A, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'ops_pm' => self::F],
        // The notification belongs to the creator and to nobody else, not even an administrator.
        'notification_owner' => ['admin' => self::F, 'pm' => self::F, 'creator' => self::A, 'assignee' => self::F, 'teammate' => self::F, 'follower' => self::F, 'outsider' => self::F, 'ops_pm' => self::F],
    ];

    /**
     * Every ability of every policy, and the row of the table that decides it. This is the agreement check of paper
     * 11.5: a policy method that is not listed here fails PermissionMatrixTest, so an ability cannot exist without a
     * cell, and a cell cannot exist without an ability.
     *
     * @var array<string, string> "Policy::method" => kind
     */
    public const ABILITIES = [
        'TicketPolicy::viewAny' => 'open',
        'TicketPolicy::view' => 'ticket_view',
        'TicketPolicy::viewInternal' => 'ticket_view',
        'TicketPolicy::viewStranded' => 'ticket_view',
        'TicketPolicy::create' => 'ticket_create',
        'TicketPolicy::update' => 'ticket_edit',
        'TicketPolicy::changeStatus' => 'ticket_status',
        'TicketPolicy::updateStatus' => 'ticket_status',
        'TicketPolicy::resolve' => 'ticket_resolve',
        'TicketPolicy::close' => 'ticket_resolve',
        'TicketPolicy::comment' => 'ticket_work',
        'TicketPolicy::follow' => 'ticket_work',
        'TicketPolicy::remind' => 'ticket_work',
        'TicketPolicy::attach' => 'ticket_edit',
        'TicketPolicy::delete' => 'ticket_manage',
        'TicketPolicy::share' => 'ticket_share',
        'TicketPolicy::unshare' => 'ticket_share',
        'TicketPolicy::manageShare' => 'ticket_share',
        'TicketPolicy::shareWithoutExpiry' => 'ticket_share',
        'TicketPolicy::publish' => 'ticket_edit',
        'TicketPolicy::archive' => 'ticket_manage',
        'TicketPolicy::unarchive' => 'ticket_manage',
        'TicketPolicy::assign' => 'ticket_edit',
        'TicketPolicy::chooseTeam' => 'ticket_status',
        'TicketPolicy::linkTask' => 'ticket_edit',
        'TicketPolicy::linkCluster' => 'ticket_edit',
        'TaskPolicy::viewAny' => 'members_page',
        'TaskPolicy::view' => 'task_view',
        'TaskPolicy::create' => 'task_create',
        'TaskPolicy::update' => 'task_edit',
        'TaskPolicy::plan' => 'task_manage',
        'TaskPolicy::complete' => 'task_complete',
        'TaskPolicy::moveStalled' => 'task_manage',
        'TaskPolicy::assign' => 'task_edit',
        'TaskPolicy::comment' => 'task_work',
        'TaskPolicy::remind' => 'task_work',
        'TaskPolicy::attach' => 'task_edit',
        'TaskPolicy::delete' => 'task_manage',
        'SprintPolicy::viewAny' => 'sprint_page',
        'SprintPolicy::view' => 'sprint_view',
        'SprintPolicy::create' => 'managers_only',
        'SprintPolicy::update' => 'sprint_manage',
        'SprintPolicy::complete' => 'sprint_manage',
        'SprintPolicy::cancel' => 'sprint_manage',
        'SprintPolicy::activate' => 'sprint_manage',
        'SprintPolicy::delete' => 'admin_only',
        'CompanyPolicy::viewAny' => 'reports_page',
        'CompanyPolicy::view' => 'reports_page',
        'CompanyPolicy::create' => 'company_write',
        'CompanyPolicy::update' => 'company_write',
        'CompanyPolicy::changeStatus' => 'company_write',
        'CompanyPolicy::delete' => 'company_write',
        'CompanyPolicy::merge' => 'company_write',
        'UserPolicy::viewAny' => 'admin_only',
        'UserPolicy::update' => 'admin_only',
        'UserPolicy::viewActivityLog' => 'open',
        'UserPolicy::viewReports' => 'reports_page',
        'UserPolicy::exportReports' => 'reports_page',
        'UserPolicy::viewAchievement' => 'owner_or_admin',
        'AttachmentPolicy::view' => 'ticket_file',
        'AttachmentPolicy::download' => 'ticket_file',
        'AttachmentPolicy::delete' => 'attachment_delete',
        'TicketCommentPolicy::delete' => 'ticket_owner',
        'TicketCommentPolicy::create' => 'ticket_work',
        'TicketCommentPolicy::update' => 'comment_author',
        'TicketCommentPolicy::changeVisibility' => 'ticket_manage',
        'TaskCommentPolicy::create' => 'task_work',
        'TaskCommentPolicy::update' => 'comment_author',
        'TaskCommentPolicy::delete' => 'task_manage',
        'UserNotificationPolicy::view' => 'notification_owner',
        'UserNotificationPolicy::update' => 'notification_owner',
    ];

    /** @return array<string, string> */
    public static function abilities(): array
    {
        return self::ABILITIES;
    }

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
        // Export is not its own privilege: it mirrors the report's own scope, so every role exports its own rows.
        return 'reports_page';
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
            'companies.store' => self::action('POST', fn (QaWorld $w) => route('companies.store'), null, 'company_write'),
            'companies.update' => self::action('PATCH', fn (QaWorld $w) => route('companies.update', $w->company), null, 'company_write'),
            'companies.status' => self::action('PATCH', fn (QaWorld $w) => route('companies.status', $w->company), null, 'company_write'),
            'companies.destroy' => self::action('DELETE', fn (QaWorld $w) => route('companies.destroy', $w->company), null, 'company_write'),
            'companies.merge' => self::action('POST', fn (QaWorld $w) => route('companies.merge', $w->company), null, 'company_write'),
            'tickets.index' => self::action('GET', fn (QaWorld $w) => route('tickets.index'), null, 'open'),
            'tickets.show' => self::action('GET', fn (QaWorld $w) => route('tickets.show', $w->ticket), null, 'ticket_view'),
            'tickets.create' => self::action('GET', fn (QaWorld $w) => route('tickets.create'), null, 'ticket_create'),
            'tickets.store' => self::action('POST', fn (QaWorld $w) => route('tickets.store'), $none, 'ticket_create'),
            'tickets.update' => self::action('PUT', fn (QaWorld $w) => route('tickets.update', $w->ticket), $none, 'ticket_edit'),
            'tickets.destroy' => self::action('DELETE', fn (QaWorld $w) => route('tickets.destroy', $w->ticket), null, 'ticket_manage'),
            'tickets.status' => self::action('PATCH', fn (QaWorld $w) => route('tickets.status', $w->ticket), fn (QaWorld $w) => ['status' => 'in_progress'], 'ticket_status'),
            'tickets.resolve' => self::action('POST', fn (QaWorld $w) => route('tickets.resolve', $w->ticket), $none, 'ticket_resolve'),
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
            'tasks.create' => self::action('GET', fn (QaWorld $w) => route('tasks.create'), null, 'task_create'),
            'tasks.store' => self::action('POST', fn (QaWorld $w) => route('tasks.store'), $none, 'task_create'),
            'tasks.update' => self::action('PUT', fn (QaWorld $w) => route('tasks.update', $w->task), $none, 'task_edit'),
            'tasks.destroy' => self::action('DELETE', fn (QaWorld $w) => route('tasks.destroy', $w->task), null, 'task_manage'),
            // T-06: moving a task between sprints is for managers only, like the backlog.
            'tasks.update.sprint' => self::action('PUT', fn (QaWorld $w) => route('tasks.update', $w->task), fn (QaWorld $w) => ['title' => $w->task->title, 'sprint_id' => $w->sprint->id], 'task_manage'),
            'tasks.complete' => self::action('POST', fn (QaWorld $w) => route('tasks.complete', $w->task), null, 'task_complete'),
            'tasks.comments.store' => self::action('POST', fn (QaWorld $w) => route('tasks.comments.store', $w->task), fn (QaWorld $w) => ['body' => 'On it.'], 'task_work'),
            'tasks.reminders.store' => self::action('POST', fn (QaWorld $w) => route('tasks.reminders.store', $w->task), $none, 'task_work'),
            'tasks.checklist.store' => self::action('POST', fn (QaWorld $w) => route('tasks.checklist.store', $w->task), fn (QaWorld $w) => ['title' => 'Check the logs'], 'task_edit'),
            'tasks.attachments.store' => self::action('POST', fn (QaWorld $w) => route('tasks.attachments.store', $w->task), $none, 'task_edit'),
            'tasks.links.store' => self::action('POST', fn (QaWorld $w) => route('tasks.links.store', $w->task), $none, 'task_edit'),
            'checklist.update' => self::action('PATCH', fn (QaWorld $w) => route('checklist.update', $w->item), fn (QaWorld $w) => ['is_done' => '1'], 'task_edit'),
            'checklist.destroy' => self::action('DELETE', fn (QaWorld $w) => route('checklist.destroy', $w->item), null, 'task_edit'),

            // ------------------------------------------- shared sub-resources
            'comments.update' => self::action('PATCH', fn (QaWorld $w) => route('comments.update', $w->comment), fn (QaWorld $w) => ['body' => 'Edited words.'], 'comment_author'),
            'comments.visibility' => self::action('PATCH', fn (QaWorld $w) => route('comments.visibility', $w->comment), fn (QaWorld $w) => ['visibility' => 'customer'], 'ticket_manage'),
            'comments.destroy' => self::action('DELETE', fn (QaWorld $w) => route('comments.destroy', $w->comment), null, 'ticket_owner'),
            'attachments.download' => self::action('GET', fn (QaWorld $w) => route('attachments.download', $w->attachment), null, 'ticket_file'),
            'attachments.destroy' => self::action('DELETE', fn (QaWorld $w) => route('attachments.destroy', $w->attachment), null, 'attachment_delete'),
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
            'reports.companies' => self::action('GET', fn (QaWorld $w) => route('reports.companies'), null, 'reports_page'),
            'reports.recurrences' => self::action('GET', fn (QaWorld $w) => route('reports.recurrences'), null, 'reports_page'),
            'reports.systems' => self::action('GET', fn (QaWorld $w) => route('reports.systems'), null, 'reports_page'),
            'reports.handoffs' => self::action('GET', fn (QaWorld $w) => route('reports.handoffs'), null, 'reports_page'),
            'users.index' => self::action('GET', fn (QaWorld $w) => route('users.index'), null, 'admin_only'),
            'users.update' => self::action('PATCH', fn (QaWorld $w) => route('users.update', $w->teammate), fn (QaWorld $w) => ['role' => 'operations_team_member'], 'admin_only'),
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
            // Every role reads the change log; the page narrows the rows (paper 3.3).
            'activity.index' => self::action('GET', fn (QaWorld $w) => route('activity.index'), null, 'open'),
            'components.index' => self::action('GET', fn (QaWorld $w) => route('components.index'), null, 'admin_only'),
            'companies.index' => self::action('GET', fn (QaWorld $w) => route('companies.index'), null, 'reports_page'),
            'companies.edit' => self::action('GET', fn (QaWorld $w) => route('companies.edit', $w->company), null, 'reports_page'),
            'companies.create' => self::action('GET', fn (QaWorld $w) => route('companies.create'), null, 'company_write'),
            'clusters.index' => self::action('GET', fn (QaWorld $w) => route('clusters.index'), null, 'cluster_page'),
            'clusters.create' => self::action('GET', fn (QaWorld $w) => route('clusters.create'), null, 'cluster_page'),
            'clusters.show' => self::action('GET', fn (QaWorld $w) => route('clusters.show', $w->cluster), null, 'cluster_page'),
            'clusters.edit' => self::action('GET', fn (QaWorld $w) => route('clusters.edit', $w->cluster), null, 'cluster_page'),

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
