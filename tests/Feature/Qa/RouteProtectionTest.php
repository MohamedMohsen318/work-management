<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Reads the real route table, so a route added tomorrow is checked without anyone remembering to write a test:
 *  1. every application route behind "auth" sends a guest to the login page;
 *  2. the routes open to guests are exactly the known ones;
 *  3. every route that CHANGES data decides who may do it (a policy, a gate or a role middleware).
 */
class RouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** Open to guests on purpose. A new entry needs a security review first. */
    private const PUBLIC_ROUTES = ['locale.update', 'public-ticket'];

    /** Change data, but only ever the signed-in user's own data, so there is nothing to authorise. */
    private const OWN_DATA_ROUTES = ['logout', 'profile.update', 'notifications.read-all'];

    /** @return list<Route> the routes that belong to the application (framework routes are left out) */
    private function appRoutes(): array
    {
        $routes = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->getActionName(), 'App\\')) {
                $routes[] = $route;
            }
        }

        $this->assertNotEmpty($routes, 'No application routes were found: the route table was not loaded.');

        return $routes;
    }

    /** @return list<string> */
    private function middlewareOf(Route $route): array
    {
        return array_values(array_filter($route->gatherMiddleware(), 'is_string')); // closures are not named middleware
    }

    private function isBehindAuth(Route $route): bool
    {
        return in_array('auth', $this->middlewareOf($route), true);
    }

    private function isGuestOnly(Route $route): bool
    {
        return in_array('guest', $this->middlewareOf($route), true);
    }

    /** @return list<string> */
    private function methodsOf(Route $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD']));
    }

    /**
     * A URL that satisfies the route's own parameter rules (e.g. {format} limited to pdf|xlsx), so the request
     * reaches the middleware instead of dying as a 404 in the router. Null when no value could be found.
     */
    private function exampleUri(Route $route): ?string
    {
        $uri = (string) preg_replace_callback('/\{([^}?]+)\??\}/', function (array $m) use ($route): string {
            $value = $this->exampleValue($route->wheres[$m[1]] ?? null);

            return $value ?? "\0";
        }, $route->uri());

        return str_contains($uri, "\0") ? null : '/'.ltrim($uri, '/');
    }

    private function exampleValue(?string $rule): ?string
    {
        if ($rule === null) {
            return '1';
        }

        // Plain alternatives such as "pdf|xlsx": take the first one.
        if (preg_match('/^[A-Za-z0-9_-]+(\|[A-Za-z0-9_-]+)*$/', $rule) === 1) {
            return explode('|', $rule)[0];
        }

        foreach (['1', 'pdf', 'xlsx', 'a', 'en', 'ar', '2026-01-01'] as $candidate) {
            if (preg_match('/^(?:'.$rule.')$/', $candidate) === 1) {
                return $candidate;
            }
        }

        return null;
    }

    private function label(Route $route, string $method): string
    {
        return $method.' /'.ltrim($route->uri(), '/').' ('.($route->getName() ?? 'unnamed').')';
    }

    // ------------------------------------------------------------------ 1

    public function test_every_route_behind_auth_sends_a_guest_to_the_login_page(): void
    {
        $failures = [];
        $unreachable = [];

        foreach ($this->appRoutes() as $route) {
            if (! $this->isBehindAuth($route)) {
                continue;
            }

            $uri = $this->exampleUri($route);

            if ($uri === null) {
                $unreachable[] = $this->label($route, implode('|', $this->methodsOf($route)));

                continue;
            }

            foreach ($this->methodsOf($route) as $method) {
                $response = $this->call($method, $uri);
                $location = (string) $response->headers->get('Location');

                if ($response->getStatusCode() !== 302 || ! str_ends_with($location, '/login')) {
                    $failures[] = $this->label($route, $method).' answered '.$response->getStatusCode().($location !== '' ? ' to '.$location : '');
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

        foreach ($this->appRoutes() as $route) {
            if ($this->isBehindAuth($route) || $this->isGuestOnly($route)) {
                continue;
            }

            if (! in_array($route->getName(), self::PUBLIC_ROUTES, true)) {
                $unexpected[] = $this->label($route, implode('|', $this->methodsOf($route)));
            }
        }

        $this->assertSame([], $unexpected, "New route open to everyone. Review it, then add it to PUBLIC_ROUTES:\n".implode("\n", $unexpected));
    }

    public function test_the_public_ticket_page_only_answers_to_get(): void
    {
        $route = app('router')->getRoutes()->getByName('public-ticket');

        $this->assertNotNull($route);
        $this->assertSame(['GET'], $this->methodsOf($route));
        $this->assertContains('throttle:30,1', $this->middlewareOf($route));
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

    public function test_every_route_that_changes_data_decides_who_may_use_it(): void
    {
        $undecided = [];

        foreach ($this->appRoutes() as $route) {
            $writes = array_diff($this->methodsOf($route), ['GET']);

            if ($writes === [] || ! $this->isBehindAuth($route) || in_array($route->getName(), self::OWN_DATA_ROUTES, true)) {
                continue;
            }

            if (! $this->decidesWhoMayUseIt($route)) {
                $undecided[] = $this->label($route, implode('|', $writes)).' -> '.$route->getActionName();
            }
        }

        $this->assertSame(
            [],
            $undecided,
            "These routes change data but never call a policy, a gate or a role middleware:\n".implode("\n", $undecided),
        );
    }

    public function test_the_authorisation_check_itself_would_notice_a_missing_authorize(): void
    {
        // Guards the guard: a controller method with no authorisation at all must be reported.
        $this->assertFalse($this->sourceDecides($this->reflectionOf(self::class, 'appRoutes')));
        $this->assertTrue($this->sourceDecides(new ReflectionMethod(\App\Http\Controllers\TicketController::class, 'destroy')));
    }

    private function decidesWhoMayUseIt(Route $route): bool
    {
        foreach ($this->middlewareOf($route) as $middleware) {
            if (str_starts_with($middleware, 'role:') || str_contains($middleware, 'EnsureRole') || str_starts_with($middleware, 'can:')) {
                return true;
            }
        }

        $action = $route->getActionName();

        if (! str_contains($action, '@')) {
            return false;
        }

        [$class, $method] = explode('@', $action);
        $controllerMethod = new ReflectionMethod($class, $method);

        if ($this->sourceDecides($controllerMethod)) {
            return true;
        }

        foreach ($controllerMethod->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $requestClass = $type->getName();

            if (is_subclass_of($requestClass, FormRequest::class) && $this->sourceDecides(new ReflectionMethod($requestClass, 'authorize'))) {
                return true;
            }
        }

        return false;
    }

    /** True when the body of the method asks a policy or a gate (authorize(, can(, Gate::). */
    private function sourceDecides(ReflectionFunctionAbstract $function): bool
    {
        $file = $function->getFileName();
        $this->assertNotFalse($file);

        $lines = file($file) ?: [];
        $body = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

        // "authorize(): bool" is the method's own signature, so ask for a call with an argument.
        return (bool) preg_match('/(->authorize\(\s*[\'"$A-Za-z]|Gate::(authorize|allows|denies|check)\(|->can\(\s*[\'"$A-Za-z]|->cannot\(\s*[\'"$A-Za-z])/', $body);
    }

    private function reflectionOf(string $class, string $method): ReflectionMethod
    {
        return new ReflectionMethod($class, $method);
    }
}
