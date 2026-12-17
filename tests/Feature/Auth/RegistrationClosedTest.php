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

    /**
     * The old test collected the routes that create an account and asserted each sat behind auth and role:admin. There
     * are none: the five-role world seeds accounts (UserSeeder) and the users screen only lists and updates, so the
     * collection was empty and the assertion could never pass. The replacement checks the same ground positively.
     */
    public function test_no_route_creates_an_account_and_the_users_screen_is_the_owners(): void
    {
        $names = array_filter(array_map(fn (LaravelRoute $route): ?string => $route->getName(), $this->routes()));

        $this->assertNotContains('users.store', $names, 'accounts are seeded, not created through a form');
        $this->assertNotContains('users.create', $names);

        foreach ($this->routes() as $route) {
            if (str_starts_with((string) $route->getName(), 'users.')) {
                $this->assertContains('auth', $route->gatherMiddleware());
                $this->assertContains('role:owner', $route->gatherMiddleware());
            }
        }
    }

    public function test_the_login_page_offers_no_way_to_sign_up(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('register', false)->assertDontSee('sign up', false);
    }
}
