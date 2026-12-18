<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Http\Controllers\Tech\Tickets\TicketController;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Tests\Support\Routes;
use Tests\TestCase;

class RouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_ROUTES = ['locale.update', 'public-ticket'];

    private const OWN_DATA_ROUTES = ['logout', 'profile.update', 'notifications.read-all'];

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

        $this->get('/register')->assertNotFound();
    }

    public function test_every_writing_route_refuses_a_client_who_has_no_relation_to_the_item(): void
    {
        $world = $this->qaWorld();
        $failures = [];
        $unreachable = [];

        foreach (Routes::writingBehindAuth() as $route) {
            if (in_array($route->getName(), self::OWN_DATA_ROUTES, true)) {
                continue;
            }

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

    public function test_a_deactivated_account_is_logged_out_not_served_a_page(): void
    {
        $inactive = $this->makeUser(['technicalMember', 'inactive']);

        $this->actingAs($inactive)->post(route('tickets.store'), [])->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($inactive)->get(route('tickets.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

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

    private function sourceDecides(\ReflectionFunctionAbstract $function): bool
    {
        $file = $function->getFileName();
        $this->assertNotFalse($file);

        $lines = file($file) ?: [];
        $body = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

        return (bool) preg_match('/(->authorize\(\s*[\'"$A-Za-z]|Gate::(authorize|allows|denies|check)\(|->can\(\s*[\'"$A-Za-z]|->cannot\(\s*[\'"$A-Za-z])/', $body);
    }
}
