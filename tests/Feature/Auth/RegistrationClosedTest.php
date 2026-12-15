<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RegistrationClosedTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<LaravelRoute> */
    private function routes(): array
    {
        return array_values(Route::getRoutes()->getRoutes());
    }

    public function test_no_route_looks_like_a_sign_up(): void
    {
        foreach ($this->routes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/register|sign-?up|join/i', $route->uri(), 'a sign-up looking route exists: '.$route->uri());
        }

        foreach (['/register', '/signup', '/sign-up'] as $uri) {
            $this->get($uri)->assertNotFound();
            $this->post($uri, ['name' => 'X', 'email' => 'x@example.test', 'password' => 'Str0ng-Passw0rd!'])->assertNotFound();
        }
    }

    public function test_the_only_open_writing_routes_are_login_password_reset_and_the_language_switch(): void
    {
        $open = [];

        foreach ($this->routes() as $route) {
            $unsafe = array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']);

            if ($unsafe !== [] && ! in_array('auth', $route->gatherMiddleware(), true)) {
                $open[] = $route->getName() ?? $route->uri();
            }
        }

        sort($open);

        $this->assertSame(['locale.update', 'login.store', 'password.email', 'password.update'], $open);
    }

    public function test_the_only_way_to_create_an_account_is_behind_the_admin_role(): void
    {
        $creators = [];

        foreach ($this->routes() as $route) {
            if (in_array('POST', $route->methods(), true) && str_starts_with((string) $route->getName(), 'admin.clients.')) {
                $creators[] = $route;
            }
        }

        $this->assertNotEmpty($creators);

        foreach ($creators as $route) {
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:admin', $route->gatherMiddleware());
        }
    }

    public function test_the_login_page_offers_no_way_to_sign_up(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('register', false)->assertDontSee('sign up', false);
    }
}
