<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\UserRole;
use App\Policies\AttachmentPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\SprintPolicy;
use App\Policies\TaskCommentPolicy;
use App\Policies\TaskPolicy;
use App\Policies\TicketCommentPolicy;
use App\Policies\TicketPolicy;
use App\Policies\UserNotificationPolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\PermissionActions;
use Tests\Support\QaWorld;
use Tests\Support\Routes;
use Tests\TestCase;

/**
 * Every route that reads or changes data, tried by every kind of person (see PermissionActions for the table).
 *
 * Three possible answers: allow (2xx, 3xx or 422: the request got past authorisation), 403 (the item is visible but
 * the action is not allowed) and 404 (the item is out of the person's scope). A cell passes when the route answers
 * what the table says. Anything else is a FAILURE that names the role, the action and both answers: there is no
 * "incomplete" any more. 405, 419 and 429 are not answers and fail with a message saying what they mean.
 */
class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<class-string> every policy the agreement check walks */
    private const POLICIES = [
        TicketPolicy::class, TaskPolicy::class, SprintPolicy::class, CompanyPolicy::class,
        UserPolicy::class, AttachmentPolicy::class, TicketCommentPolicy::class, TaskCommentPolicy::class,
        UserNotificationPolicy::class,
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function matrix(): array
    {
        return self::cells(array_keys(PermissionActions::all()));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function getMatrix(): array
    {
        return self::cells(array_keys(PermissionActions::restrictedGets()));
    }

    /** @return array<string, array{0: string}> */
    public static function exportMatrix(): array
    {
        $cases = [];

        foreach (QaWorld::ROLES as $role) {
            $cases["export as {$role}"] = [$role];
        }

        return $cases;
    }

    /**
     * @param  list<string>  $actions
     * @return array<string, array{0: string, 1: string}>
     */
    private static function cells(array $actions): array
    {
        $cases = [];

        foreach ($actions as $action) {
            foreach (QaWorld::ROLES as $role) {
                $cases["{$action} as {$role}"] = [$action, $role];
            }
        }

        return $cases;
    }

    // ------------------------------------------------------------------ the matrix

    #[Group('matrix')]
    #[DataProvider('matrix')]
    public function test_the_route_answers_each_role_as_the_table_says(string $action, string $role): void
    {
        $this->probe(PermissionActions::all()[$action], $action, $role);
    }

    #[Group('matrix')]
    #[DataProvider('getMatrix')]
    public function test_the_restricted_get_pages_answer_each_role_as_the_table_says(string $action, string $role): void
    {
        $this->probe(PermissionActions::restrictedGets()[$action], $action, $role);
    }

    /** @param  array{method: string, url: \Closure(QaWorld): string, payload: ?\Closure(QaWorld): array<string, mixed>, kind: string}  $spec */
    private function probe(array $spec, string $action, string $role): void
    {
        $world = $this->qaWorld();
        $this->actingAs($world->actor($role));

        $response = $this->call($spec['method'], ($spec['url'])($world), $spec['payload'] === null ? [] : ($spec['payload'])($world));

        $this->assertAnswer($response, $action, $role, PermissionActions::expected($spec['kind'], $role), $spec['method'] === 'GET');
    }

    /**
     * Exports (D-3): managers and admin only; the achievement report is personal (owner and admin). Names come from
     * the route table, so a new export route is covered the moment it exists. Every route is tried before the test
     * fails, so one bad route cannot hide the others.
     */
    #[Group('matrix')]
    #[DataProvider('exportMatrix')]
    public function test_report_exports_answer_each_role_as_the_table_says(string $role): void
    {
        $names = Routes::exportNames();
        $this->assertNotEmpty($names, 'No reports.*export* route found in the route table.');

        $world = $this->qaWorld();
        $this->actingAs($world->actor($role));

        $problems = [];

        foreach ($names as $name) {
            $url = Routes::urlFor(Routes::named($name), $world);

            if ($url === null) {
                $this->fail("Cannot build a URL for the export route [{$name}]; add its parameter to Routes::parameterValue().");
            }

            $kind = str_contains($name, 'achievement') ? 'owner_or_admin' : PermissionActions::exportKind();
            $problem = $this->judge($this->call('GET', $url), $name, $role, PermissionActions::expected($kind, $role), false);

            if ($problem !== null) {
                $problems[] = $problem;
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /** Every GET route behind "auth" is in one of the tables, so a new page cannot slip in unclassified. */
    public function test_every_get_route_behind_auth_is_in_a_permission_table(): void
    {
        $known = [...array_keys(PermissionActions::all()), ...array_keys(PermissionActions::restrictedGets()), ...Routes::exportNames()];
        $missing = [];

        foreach (Routes::readingBehindAuth() as $route) {
            if (! in_array((string) $route->getName(), $known, true)) {
                $missing[] = Routes::label($route, 'GET');
            }
        }

        $this->assertSame([], $missing, "These GET routes are in no permission table. Add them to PermissionActions:\n".implode("\n", $missing));
    }

    // ------------------------------------------------------------------ the judge

    private function assertAnswer(TestResponse $response, string $action, string $role, string $expected, bool $mustRender): void
    {
        $problem = $this->judge($response, $action, $role, $expected, $mustRender);

        if ($problem !== null) {
            $this->fail($problem);
        }
    }

    /** @return string|null what is wrong with the answer, or null when it is the expected one */
    private function judge(TestResponse $response, string $action, string $role, string $expected, bool $mustRender): ?string
    {
        $status = $response->getStatusCode();
        $actual = PermissionActions::answerOf($status);
        $who = "Role [{$role}] on [{$action}]";

        if ($actual === null) {
            return "{$who}: the table expects ".PermissionActions::describe($expected).', but '.PermissionActions::whyNotAnAnswer($status).'.';
        }

        if ($actual !== $expected) {
            return "{$who}: the table expects ".PermissionActions::describe($expected).', the route answered '.PermissionActions::describe($actual)." (HTTP {$status}).";
        }

        if ($actual === PermissionActions::ALLOW) {
            if ($status >= 300 && $status < 400 && str_contains((string) $response->headers->get('Location'), '/login')) {
                return "{$who}: allowed in the table, but the request was sent to the login page (HTTP {$status}).";
            }

            if ($mustRender && $status !== 200) {
                return "{$who}: a page this role may open must render, but the answer was HTTP {$status}.";
            }
        }

        $this->addToAssertionCount(1);

        return null;
    }

    // ------------------------------------------------- the table itself, and the judge

    /** @return array<string, array{0: int, 1: ?string}> */
    public static function statuses(): array
    {
        return [
            '200' => [200, PermissionActions::ALLOW], '201' => [201, PermissionActions::ALLOW], '204' => [204, PermissionActions::ALLOW],
            '301' => [301, PermissionActions::ALLOW], '302' => [302, PermissionActions::ALLOW], '303' => [303, PermissionActions::ALLOW],
            '307' => [307, PermissionActions::ALLOW], '308' => [308, PermissionActions::ALLOW], '422' => [422, PermissionActions::ALLOW],
            '403' => [403, PermissionActions::FORBIDDEN], '404' => [404, PermissionActions::HIDDEN],
            '400' => [400, null], '401' => [401, null], '405' => [405, null], '409' => [409, null], '419' => [419, null],
            '429' => [429, null], '500' => [500, null], '503' => [503, null],
        ];
    }

    #[DataProvider('statuses')]
    public function test_allow_is_2xx_3xx_or_422_only(int $status, ?string $answer): void
    {
        $this->assertSame($answer, PermissionActions::answerOf($status));
    }

    public function test_405_419_and_429_fail_with_a_message_that_says_what_they_mean(): void
    {
        $this->assertStringContainsString('does not accept this method', PermissionActions::whyNotAnAnswer(405));
        $this->assertStringContainsString('CSRF', PermissionActions::whyNotAnAnswer(419));
        $this->assertStringContainsString('throttled', PermissionActions::whyNotAnAnswer(429));

        foreach ([405, 419, 429] as $status) {
            $failure = $this->failureOf(fn () => $this->assertAnswer(
                new TestResponse(response('', $status)),
                'tickets.index',
                'admin',
                PermissionActions::ALLOW,
                false,
            ));

            $this->assertNotNull($failure, "HTTP {$status} must not count as an answer.");
            $this->assertStringContainsString("HTTP {$status}", $failure->getMessage());
            $this->assertStringContainsString('admin', $failure->getMessage());
            $this->assertStringContainsString('tickets.index', $failure->getMessage());
        }
    }

    public function test_a_wrong_expected_answer_fails_and_does_not_mark_the_test_incomplete(): void
    {
        $world = $this->qaWorld();
        $this->actingAs($world->actor('outsider'));

        $response = $this->put(route('tickets.update', $world->ticket), []); // a client is out of scope: 404

        $failure = $this->failureOf(fn () => $this->assertAnswer($response, 'tickets.update', 'outsider', PermissionActions::ALLOW, false));

        $this->assertNotNull($failure, 'A wrong expectation must fail.');
        $this->assertSame(AssertionFailedError::class, $failure::class, 'A failure, not an incomplete or skipped test.');
        $this->assertStringContainsString('outsider', $failure->getMessage());
        $this->assertStringContainsString('tickets.update', $failure->getMessage());
        $this->assertStringContainsString('allow', $failure->getMessage());
        $this->assertStringContainsString('404', $failure->getMessage());

        // The right expectation passes.
        $this->assertAnswer($response, 'tickets.update', 'outsider', PermissionActions::HIDDEN, false);
    }

    private function failureOf(\Closure $run): ?AssertionFailedError
    {
        try {
            $run();
        } catch (AssertionFailedError $e) {
            return $e;
        }

        return null;
    }

    // -------------------------------------------------- the agreement between policy and table

    /**
     * Paper 11.5: a hand-written table can only fail where it has a row, so the rows are checked against the policies
     * themselves. Every public ability of every policy must name a kind that exists, and every kind must be claimed by
     * at least one ability or route. An ability added without a cell fails here, which is what an orphan check is for.
     */
    public function test_every_policy_ability_has_a_matrix_row(): void
    {
        $abilities = PermissionActions::abilities();
        $missing = [];
        $badKind = [];

        foreach (self::POLICIES as $policy) {
            $reflection = new \ReflectionClass($policy);

            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $policy || $method->isConstructor()) {
                    continue;
                }

                $key = class_basename($policy).'::'.$method->getName();

                if (! array_key_exists($key, $abilities)) {
                    $missing[] = $key;

                    continue;
                }

                if (! in_array($abilities[$key], PermissionActions::kinds(), true)) {
                    $badKind[] = "{$key} uses the kind [{$abilities[$key]}], which has no row";
                }
            }
        }

        $this->assertSame([], $missing, "These policy abilities have no matrix row. Add them to PermissionActions::ABILITIES:\n".implode("\n", $missing));
        $this->assertSame([], $badKind, implode("\n", $badKind));

        // The other direction: a kind nobody claims is a row that can never fail.
        $claimed = array_values(array_unique([...array_values($abilities), ...array_map(static fn (array $spec): string => $spec['kind'], [...PermissionActions::all(), ...PermissionActions::restrictedGets()])]));

        foreach (PermissionActions::kinds() as $kind) {
            $this->assertContains($kind, $claimed, "The row [{$kind}] is claimed by no ability and no route");
        }
    }

    // ------------------------------------------------------------ role coverage

    public function test_every_user_role_has_a_persona_in_the_matrix(): void
    {
        $covered = array_map(fn (UserRole $role): string => $role->value, array_values(QaWorld::PERSONAS));

        foreach (UserRole::cases() as $role) {
            $this->assertContains(
                $role->value,
                $covered,
                "UserRole::{$role->name} has no person in the permission matrix. Add one to QaWorld::PERSONAS and ROLES, then an answer for it in every row of PermissionActions::MATRIX.",
            );
        }
    }

    public function test_every_matrix_row_answers_exactly_the_people_of_the_world(): void
    {
        $this->assertEqualsCanonicalizing(QaWorld::ROLES, array_keys(QaWorld::PERSONAS), 'QaWorld::ROLES and QaWorld::PERSONAS must list the same people.');

        foreach (PermissionActions::kinds() as $kind) {
            $row = PermissionActions::outcome($kind);

            $this->assertSame([], array_values(array_diff(QaWorld::ROLES, array_keys($row))), "Row [{$kind}] has no answer for these roles");
            $this->assertSame([], array_values(array_diff(array_keys($row), QaWorld::ROLES)), "Row [{$kind}] answers roles that do not exist");

            foreach ($row as $role => $answer) {
                $this->assertContains($answer, [PermissionActions::ALLOW, PermissionActions::FORBIDDEN, PermissionActions::HIDDEN], "Row [{$kind}], role [{$role}]");
            }
        }

        foreach ([...PermissionActions::all(), ...PermissionActions::restrictedGets()] as $action => $spec) {
            $this->assertContains($spec['kind'], PermissionActions::kinds(), "Action [{$action}] uses a kind that has no row");
        }
    }

    public function test_every_person_of_the_world_really_has_the_role_the_table_says(): void
    {
        $world = $this->qaWorld();

        foreach (QaWorld::PERSONAS as $person => $role) {
            $this->assertSame($role, $world->actor($person)->role, "{$person} must be a {$role->value}");
        }
    }

    // ------------------------------------------------------------------ data stays put

    public function test_a_denied_change_leaves_the_data_untouched(): void
    {
        $world = $this->qaWorld();
        $columns = ['title', 'status', 'priority', 'team_id', 'share_token_hash'];
        $before = $world->ticket->only($columns);
        $comment = $world->comment;
        $attachment = $world->attachment;

        // Each change as the table sends it, with a payload that WOULD change data if it got through.
        $changes = [
            'tickets.update' => fn (string $role): array => ['title' => 'Taken over by '.$role],
            'tickets.status' => fn (string $role): array => ['status' => 'in_progress'],
            'tickets.destroy' => fn (string $role): array => [],
            'attachments.destroy' => fn (string $role): array => [],
            'comments.destroy' => fn (string $role): array => [],
        ];

        $tried = [];

        // Every role the table denies, not a hand-picked few: the follower of the other team included.
        foreach (QaWorld::ROLES as $role) {
            $this->actingAs($world->actor($role));

            foreach ($changes as $action => $payload) {
                $spec = PermissionActions::all()[$action];
                $expected = PermissionActions::expected($spec['kind'], $role);

                if ($expected === PermissionActions::ALLOW) {
                    continue; // this role may do it; the matrix proves that
                }

                $response = $this->call($spec['method'], ($spec['url'])($world), $payload($role));

                $this->assertContains($response->getStatusCode(), [403, 404], "{$role} must not get through on {$action}");
                $this->assertSame($expected, PermissionActions::answerOf($response->getStatusCode()), "{$role} on {$action}");
                $tried[$role][] = $action;
            }
        }

        foreach (['teammate', 'follower', 'outsider'] as $role) {
            $this->assertSame(array_keys($changes), $tried[$role] ?? [], "{$role} is denied every change and must have tried all of them");
        }

        $this->assertSame($before, $world->ticket->fresh()->only($columns));
        $this->assertDatabaseHas('attachments', ['id' => $attachment->id]);
        $this->assertDatabaseHas('ticket_comments', ['id' => $comment->id]);
        $this->assertNull($world->ticket->fresh()->deleted_at);
    }

    public function test_belonging_to_the_same_team_grants_no_right_to_change_anything(): void
    {
        $world = $this->qaWorld();

        // The team decides what a member SEES (T-01), never what they may CHANGE: only role and involvement do.
        foreach (['teammate', 'outsider'] as $role) {
            $this->actingAs($world->actor($role));
            $this->assertContains($this->put(route('tickets.update', $world->ticket), ['title' => 'x'])->getStatusCode(), [403, 404]);
            $this->assertContains($this->put(route('tasks.update', $world->task), ['title' => 'x'])->getStatusCode(), [403, 404]);
        }

        $this->assertNotSame('x', $world->ticket->fresh()->title);
        $this->assertNotSame('x', $world->task->fresh()->title);
    }

    public function test_only_the_involved_member_gains_access_when_assigned(): void
    {
        $world = $this->qaWorld();

        $this->actingAs($world->teammate);
        $this->put(route('tickets.update', $world->ticket), ['title' => 'Mine now'])->assertForbidden();

        $world->ticket->assignees()->attach($world->teammate->id);

        $this->put(route('tickets.update', $world->ticket), ['title' => 'Mine now'])->assertRedirect();
        $this->assertSame('Mine now', $world->ticket->fresh()->title);

        $world->ticket->assignees()->detach($world->teammate->id);
        $this->put(route('tickets.update', $world->ticket), ['title' => 'Again'])->assertForbidden();
    }

    public function test_a_deactivated_user_is_sent_to_login_on_every_kind_of_request(): void
    {
        $world = $this->qaWorld();
        $inactive = $this->makeUser(['projectManager', 'inactive'], $world->team);

        foreach (['GET' => route('tickets.index'), 'POST' => route('tickets.follow', $world->ticket), 'DELETE' => route('tickets.destroy', $world->ticket)] as $method => $url) {
            $this->actingAs($inactive->fresh());

            $this->call($method, $url)->assertRedirect(route('login'));
        }

        $this->assertNull($world->ticket->fresh()->deleted_at);
    }

    public function test_notifications_stay_private_even_from_administrators(): void
    {
        $world = $this->qaWorld();
        $notification = $world->notification;

        foreach (array_diff(QaWorld::ROLES, ['creator']) as $role) {
            $this->actingAs($world->actor($role));
            $this->get(route('notifications.show', $notification))->assertForbidden();
            $this->post(route('notifications.read', $notification))->assertForbidden();
        }

        $this->assertNull($notification->fresh()->read_at);
    }
}
