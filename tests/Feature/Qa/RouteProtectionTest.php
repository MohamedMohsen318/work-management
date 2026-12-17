<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Http\Controllers\TicketController;
use App\Http\Middleware\EnsureNotGuest;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use App\Support\DemoGuest;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Tests\Support\Routes;
use Tests\TestCase;

/**
 * Reads the real route table (through Tests\Support\Routes), so a route added tomorrow is checked without anyone
 * remembering to write a test. The PROOF is made of HTTP requests:
 *  1. every application route behind "auth" sends a guest to the login page;
 *  2. the routes open to guests are exactly the known ones;
 *  3. every route that CHANGES data refuses a client who has no relation to the item (403 or 404);
 *  4. a deactivated account is logged out before the read-only demo check can answer 403.
 * The scan of controller source for authorize()/can() calls is kept only as an auxiliary check (test names start
 * with test_aux_): it can be fooled by a refactor, so it never replaces the requests above.
 */
class RouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** Open to guests on purpose. A new entry needs a security review first. */
    private const PUBLIC_ROUTES = ['locale.update', 'public-ticket'];

    /** Change data, but only ever the signed-in user's own data, so there is nothing to authorise. */
    private const OWN_DATA_ROUTES = ['logout', 'profile.update', 'notifications.read-all'];

    // ------------------------------------------------------------------ 1

    public function test_every_route_behind_auth_sends_a_guest_to_the_login_page(): void
    {
        $failures = [];
        $unreachable = [];

        foreach (Routes::behindAuth() as $route) {
            $uri = Routes::urlFor($route);

            if ($uri === null) {
                $unreachable[] = Routes::label($route, implode('|', Routes::methods($route)));

                continue;
            }

            foreach (Routes::methods($route) as $method) {
                $response = $this->call($method, $uri);
                $location = (string) $response->headers->get('Location');

                if ($response->getStatusCode() !== 302 || ! str_ends_with($location, '/login')) {
                    $failures[] = Routes::label($route, $method).' answered '.$response->getStatusCode().($location !== '' ? ' to '.$location : '');
                }
            }
        }

        $this->assertSame([], $failures, "A guest got further than the login page:\n".implode("\n", $failures));
        $this->assertSame([], $unreachable, "No example URL satisfies these routes' parameter rules, so they were not checked:\n".implode("\n", $unreachable));
    }

    // ------------------------------------------------------------------ 2

    public function test_the_routes_open_to_guests_are_exactly_the_known_ones(): void
    {
        $unexpected = [];

        foreach (Routes::app() as $route) {
            if (Routes::isBehindAuth($route) || Routes::isGuestOnly($route)) {
                continue;
            }

            if (! in_array($route->getName(), self::PUBLIC_ROUTES, true)) {
                $unexpected[] = Routes::label($route, implode('|', Routes::methods($route)));
            }
        }

        $this->assertSame([], $unexpected, "New route open to everyone. Review it, then add it to PUBLIC_ROUTES:\n".implode("\n", $unexpected));
    }

    public function test_the_public_ticket_page_only_answers_to_get(): void
    {
        $route = Routes::named('public-ticket');

        $this->assertSame(['GET'], Routes::methods($route));
        $this->assertContains('throttle:30,1', Routes::middleware($route));
    }

    public function test_guest_pages_bounce_signed_in_users(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['login', 'password.request'] as $name) {
            $this->get(route($name))->assertRedirect(route('overview'));
        }

        // Registration is closed (D-2): there is no register route to bounce, the path does not exist.
        $this->get('/register')->assertNotFound();
    }

    // ------------------------------------------------------------------ 3

    public function test_every_writing_route_refuses_a_client_who_has_no_relation_to_the_item(): void
    {
        $world = $this->qaWorld();
        $failures = [];
        $unreachable = [];

        // Real records in the URL, so a 404 can only come from the scope, never from a missing row.
        foreach (Routes::writingBehindAuth() as $route) {
            if (in_array($route->getName(), self::OWN_DATA_ROUTES, true)) {
                continue;
            }

            // Opening a ticket is intake, and intake is the owner's and both operations roles' (paper 3.3). An
            // operations member of another team is allowed to file one, so this route is not a scope question.
            if ($route->getName() === 'tickets.store') {
                continue;
            }

            $uri = Routes::urlFor($route, $world);

            if ($uri === null) {
                $unreachable[] = Routes::label($route, implode('|', Routes::writes($route)));

                continue;
            }

            foreach (Routes::writes($route) as $method) {
                $this->actingAs($world->actor('outsider'));
                $status = $this->call($method, $uri)->getStatusCode();

                if (! in_array($status, [403, 404], true)) {
                    $failures[] = Routes::label($route, $method).' answered '.$status;
                }
            }
        }

        $this->assertSame([], $failures, "A client with no relation to the item got through:\n".implode("\n", $failures));
        $this->assertSame([], $unreachable, "No URL could be built for these routes, so they were not checked:\n".implode("\n", $unreachable));
    }

    // ------------------------------------------------------------------ 4

    public function test_the_inactive_check_runs_before_the_demo_guest_check(): void
    {
        // Resolving the HTTP kernel registers the configured web middleware with the router.
        $this->app->make(Kernel::class);

        $route = Routes::named('tickets.index');
        $stack = app('router')->gatherRouteMiddleware($route);

        $inactive = array_search(EnsureUserIsActive::class, $stack, true);
        $guest = array_search(EnsureNotGuest::class, $stack, true);

        $this->assertNotFalse($inactive, 'EnsureUserIsActive is not in the middleware of a normal page.');
        $this->assertNotFalse($guest, 'EnsureNotGuest is not in the middleware of a normal page.');
        $this->assertLessThan($guest, $inactive, 'A deactivated account must be logged out before the read-only demo check can answer 403.');
    }

    public function test_a_deactivated_demo_guest_is_logged_out_not_refused(): void
    {
        $world = $this->qaWorld();
        $guest = $this->makeUser(['outsider', 'inactive'], $world->team, ['email' => DemoGuest::email()]);

        // A write: if the demo check ran first this would be a bare 403 and the session would stay open.
        $this->actingAs($guest)->post(route('tickets.store'), [])->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($guest)->get(route('tickets.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // ------------------------------------------------------------- auxiliary source scan

    public function test_aux_every_writing_route_calls_a_policy_a_gate_or_a_role_middleware(): void
    {
        $undecided = [];

        foreach (Routes::writingBehindAuth() as $route) {
            if (in_array($route->getName(), self::OWN_DATA_ROUTES, true)) {
                continue;
            }

            if (! $this->decidesWhoMayUseIt($route)) {
                $undecided[] = Routes::label($route, implode('|', Routes::writes($route))).' -> '.$route->getActionName();
            }
        }

        $this->assertSame(
            [],
            $undecided,
            "These routes change data but their source never calls a policy, a gate or a role middleware:\n".implode("\n", $undecided),
        );
    }

    public function test_aux_the_source_scan_would_notice_a_missing_authorize(): void
    {
        // Guards the scan: a method with no authorisation at all must be reported.
        $this->assertFalse($this->sourceDecides(new \ReflectionMethod(self::class, 'decidesWhoMayUseIt')));
        $this->assertTrue($this->sourceDecides(new \ReflectionMethod(TicketController::class, 'destroy')));
    }

    private function decidesWhoMayUseIt(Route $route): bool
    {
        foreach (Routes::middleware($route) as $middleware) {
            if (str_starts_with($middleware, 'role:') || str_contains($middleware, 'EnsureRole') || str_starts_with($middleware, 'can:')) {
                return true;
            }
        }

        $action = $route->getActionName();

        if (! str_contains($action, '@')) {
            return false;
        }

        [$class, $method] = explode('@', $action);
        $controllerMethod = new \ReflectionMethod($class, $method);

        if ($this->sourceDecides($controllerMethod)) {
            return true;
        }

        foreach ($controllerMethod->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $requestClass = $type->getName();

            if (is_subclass_of($requestClass, FormRequest::class) && $this->sourceDecides(new \ReflectionMethod($requestClass, 'authorize'))) {
                return true;
            }
        }

        return false;
    }

    /** True when the body of the method asks a policy or a gate (authorize(, can(, Gate::). */
    private function sourceDecides(\ReflectionFunctionAbstract $function): bool
    {
        $file = $function->getFileName();
        $this->assertNotFalse($file);

        $lines = file($file) ?: [];
        $body = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

        // "authorize(): bool" is the method's own signature, so ask for a call with an argument.
        return (bool) preg_match('/(->authorize\(\s*[\'"$A-Za-z]|Gate::(authorize|allows|denies|check)\(|->can\(\s*[\'"$A-Za-z]|->cannot\(\s*[\'"$A-Za-z])/', $body);
    }
}
