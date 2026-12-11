<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\PermissionActions;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * Every route that reads or changes data, tried by every kind of person (see PermissionActions for the table).
 *
 * Three possible answers: allow (the policy lets the request in; validation errors are not our business here),
 * 403 (the item is visible but the action is not allowed) and 404 (the item is out of the person's scope).
 *
 * A cell passes when the answer is the TARGET answer (docs/qa/permission-target.md). When the target differs from
 * today's behavior and the answer is still today's, the cell is marked incomplete with the T-id it waits for;
 * any other answer is a failure (a regression, or a new behavior nobody agreed on).
 */
class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> */
    public static function matrix(): array
    {
        $cases = [];

        foreach (array_keys(PermissionActions::all()) as $action) {
            foreach (QaWorld::ROLES as $role) {
                $cases["{$action} as {$role}"] = [$action, $role];
            }
        }

        return $cases;
    }

    #[Group('matrix')]
    #[DataProvider('matrix')]
    public function test_the_route_answers_each_role_as_the_target_says(string $action, string $role): void
    {
        [$method, $url, $payload, $kind, $legacyRoles] = PermissionActions::all()[$action];

        $world = QaWorld::build();
        $this->actingAs($world->actor($role));

        $response = $this->call($method, $url($world), $payload === null ? [] : $payload($world));

        $pending = $this->assertAnswer(
            $response,
            "{$method} {$action} as {$role}",
            PermissionActions::outcome($kind, $role),
            PermissionActions::legacyOutcome($role, $legacyRoles),
            PermissionActions::ids($kind),
            $method === 'GET',
        );

        if ($pending !== null) {
            $this->markTestIncomplete($pending);
        }
    }

    /** @return list<string> names of the report export routes in the route table */
    private function exportRouteNames(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with((string) $r->getName(), 'reports.') && str_contains((string) $r->getName(), 'export'))
            ->map(fn ($r) => (string) $r->getName())
            ->values()
            ->all();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function exportMatrix(): array
    {
        $cases = [];

        foreach (['admin', 'pm', 'creator', 'assignee', 'teammate', 'follower', 'outsider', 'client', 'client_follower'] as $role) {
            $cases["export as {$role}"] = ['', $role];
        }

        return $cases;
    }

    /**
     * Exports (D-3): managers and admin only. Names are read from the route table so a new export route is covered
     * the moment it exists. Today every signed-in user gets through, so the other roles are "incomplete (T-05)".
     */
    #[Group('matrix')]
    #[DataProvider('exportMatrix')]
    public function test_report_exports_are_for_managers_and_admin_only(string $unused, string $role): void
    {
        $names = $this->exportRouteNames();
        $this->assertNotEmpty($names, 'No reports.*export* route found in the route table.');

        $world = QaWorld::build();
        $this->actingAs($world->actor($role));

        // One incomplete must not hide the routes after it: collect, and report at the end (a failure still stops at once).
        $pending = [];

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);
            $uri = $route->uri();
            $skip = false;

            foreach ($route->parameterNames() as $param) {
                $constraint = $route->wheres[$param] ?? null;
                $value = $constraint !== null ? explode('|', trim($constraint, '()'))[0] : ($param === 'user' ? (string) $world->assignee->id : null);

                if ($value === null || $value === '' || preg_match('/[^A-Za-z0-9_-]/', $value) === 1) {
                    $skip = true;
                    break;
                }

                $uri = str_replace(['{'.$param.'}', '{'.$param.'?}'], $value, $uri);
            }

            if ($skip) {
                $this->fail("Cannot build a URL for the export route [{$name}]; add its parameter values to this test.");
            }

            $response = $this->call('GET', '/'.ltrim($uri, '/'));

            // The achievement report is personal (UserPolicy::viewAchievement): its owner or an admin, nobody else, and
            // the URL above is the assignee's. Today and in the target alike, so it is never "incomplete".
            $personal = str_contains($name, 'achievement');
            $personalAnswer = in_array($role, ['admin', 'assignee'], true) ? PermissionActions::ALLOW : PermissionActions::FORBIDDEN;

            $message = $this->assertAnswer(
                $response,
                "GET {$name} as {$role}",
                $personal ? $personalAnswer : PermissionActions::outcome(PermissionActions::exportKind(), $role),
                $personal ? $personalAnswer : PermissionActions::legacyOutcome($role, ['admin', 'pm', 'creator', 'assignee', 'teammate', 'outsider', 'stakeholder']),
                'T-05',
                false,
            );

            if ($message !== null) {
                $pending[] = $message;
            }
        }

        if ($pending !== []) {
            $this->markTestIncomplete(implode(' | ', $pending));
        }
    }

    private function assertAnswer(TestResponse $response, string $what, string $target, string $legacy, string $ids, bool $mustRender): ?string
    {
        $status = $response->getStatusCode();
        $actual = match (true) {
            $status === 403 => PermissionActions::FORBIDDEN,
            $status === 404 => PermissionActions::HIDDEN,
            default => PermissionActions::ALLOW,
        };
        $what .= " answered HTTP {$status}";

        if ($actual === $target) {
            if ($target === PermissionActions::ALLOW) {
                $this->assertLessThan(500, $status, "Server error. {$what}");

                if ($status >= 300 && $status < 400) {
                    $this->assertStringNotContainsString('/login', (string) $response->headers->get('Location'), "Sent to the login page. {$what}");
                }

                if ($mustRender) {
                    $this->assertSame(200, $status, "A page the role may open must render. {$what}");
                }
            }

            $this->assertTrue(true);

            return null;
        }

        if ($actual === $legacy && $legacy !== $target) {
            return "Waiting for {$ids}: target is {$target}, today's code still answers {$actual}. {$what}";
        }

        $this->fail("Target is {$target} but the answer is {$actual}. {$what}");
    }

    public function test_a_denied_change_leaves_the_data_untouched(): void
    {
        $world = QaWorld::build();
        $before = $world->ticket->only(['title', 'status', 'priority', 'team_id', 'share_token']);

        // Either 403 (visible, not allowed) or 404 (out of scope): what matters here is that nothing changes.
        foreach (['teammate', 'outsider', 'stakeholder'] as $role) {
            $this->actingAs($world->actor($role));

            foreach ([
                $this->put(route('tickets.update', $world->ticket), ['title' => 'Taken over by '.$role]),
                $this->patch(route('tickets.status', $world->ticket), ['status' => 'in_progress']),
                $this->delete(route('tickets.destroy', $world->ticket)),
                $this->delete(route('attachments.destroy', $world->attachment)),
                $this->delete(route('comments.destroy', $world->comment)),
            ] as $response) {
                $this->assertContains($response->getStatusCode(), [403, 404], "{$role} must not get through");
            }
        }

        $this->assertSame($before, $world->ticket->fresh()->only(['title', 'status', 'priority', 'team_id', 'share_token']));
        $this->assertDatabaseHas('attachments', ['id' => $world->attachment->id]);
        $this->assertDatabaseHas('comments', ['id' => $world->comment->id]);
        $this->assertNull($world->ticket->fresh()->deleted_at);
    }

    public function test_belonging_to_the_same_team_grants_no_right_to_change_anything(): void
    {
        $world = QaWorld::build();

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
        $world = QaWorld::build();

        $this->actingAs($world->teammate);
        $this->put(route('tickets.update', $world->ticket), ['title' => 'Mine now'])->assertForbidden();

        $world->ticket->assignees()->attach($world->teammate->id);

        $this->put(route('tickets.update', $world->ticket), ['title' => 'Mine now'])->assertRedirect();
        $this->assertSame('Mine now', $world->ticket->fresh()->title);

        $world->ticket->assignees()->detach($world->teammate->id);
        $this->put(route('tickets.update', $world->ticket), ['title' => 'Again'])->assertForbidden();
    }

    public function test_a_stakeholder_who_is_the_creator_or_assignee_is_still_read_only(): void
    {
        $world = QaWorld::build();
        $world->ticket->forceFill(['created_by' => $world->stakeholder->id])->saveQuietly();
        $world->ticket->assignees()->attach($world->stakeholder->id);
        $world->task->assignees()->attach($world->stakeholder->id);

        $this->actingAs($world->stakeholder);

        // 403 today; 404 once the client is scoped out of items they do not follow (T-01/T-02). Never a success.
        foreach ([
            $this->put(route('tickets.update', $world->ticket), ['title' => 'x']),
            $this->patch(route('tickets.status', $world->ticket), ['status' => 'in_progress']),
            $this->put(route('tasks.update', $world->task), ['title' => 'x']),
            $this->post(route('tasks.complete', $world->task)),
        ] as $response) {
            $this->assertContains($response->getStatusCode(), [403, 404]);
        }

        $this->assertNotSame('x', $world->ticket->fresh()->title);
    }

    public function test_a_deactivated_user_is_sent_to_login_on_every_kind_of_request(): void
    {
        $world = QaWorld::build();
        $world->pm->forceFill(['is_active' => false])->save();

        foreach (['GET' => route('tickets.index'), 'POST' => route('tickets.follow', $world->ticket), 'DELETE' => route('tickets.destroy', $world->ticket)] as $method => $url) {
            $this->actingAs($world->pm->fresh());

            $this->call($method, $url)->assertRedirect(route('login'));
        }

        $this->assertNull($world->ticket->fresh()->deleted_at);
    }

    public function test_notifications_stay_private_even_from_administrators(): void
    {
        $world = QaWorld::build();
        $notification = \App\Models\UserNotification::query()->forceCreate([
            'user_id' => $world->creator->id,
            'type' => \App\Enums\NotificationType::cases()[0]->value,
            'title' => 'Assigned to you',
            'data' => ['subject_type' => 'ticket', 'subject_id' => $world->ticket->id],
        ]);

        foreach (['admin', 'pm', 'teammate', 'stakeholder'] as $role) {
            $this->actingAs($world->actor($role));
            $this->get(route('notifications.show', $notification))->assertForbidden();
            $this->post(route('notifications.read', $notification))->assertForbidden();
        }

        $this->assertNull($notification->fresh()->read_at);
    }
}
