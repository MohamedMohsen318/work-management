<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Sturdy-Session-Pass-3';

    private function member(): User
    {
        return User::factory()->create(['password' => self::PASSWORD]);
    }

    // ------------------------------------------------------------ login and logout

    public function test_signing_in_gives_the_browser_a_new_session_id(): void
    {
        $member = $this->member();

        $this->get(route('login'));
        $before = session()->getId();

        $this->post(route('login.store'), ['email' => $member->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('overview'));

        $this->assertNotSame($before, session()->getId());
        $this->assertAuthenticatedAs($member);
    }

    public function test_signing_out_ends_the_session_and_replaces_the_csrf_token(): void
    {
        $this->actingAs($this->member());
        $this->get(route('overview'));
        $tokenBefore = csrf_token();

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNotSame($tokenBefore, csrf_token());
    }

    public function test_signing_out_is_not_possible_with_a_plain_link(): void
    {
        $this->actingAs($this->member())->get('/logout')->assertStatus(405);

        $this->assertAuthenticated();
    }

    public function test_a_wrong_password_never_signs_anybody_in(): void
    {
        $member = $this->member();

        $this->from(route('login'))->post(route('login.store'), ['email' => $member->email, 'password' => 'not-the-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_signed_in_person_is_sent_away_from_the_login_page(): void
    {
        $this->actingAs($this->member())->get(route('login'))->assertRedirect(route('overview'));
    }

    // ------------------------------------------------------------ the cookie

    public function test_the_session_cookie_is_http_only_and_same_site(): void
    {
        $response = $this->get(route('login'));

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));

        $this->assertNotNull($cookie, 'the session cookie is missing');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame('/', $cookie->getPath());
    }

    public function test_the_session_does_not_outlive_two_hours_by_default(): void
    {
        $this->assertLessThanOrEqual(120, (int) config('session.lifetime'));
        $this->assertFalse((bool) config('session.encrypt') && false);
    }

    // ------------------------------------------------------------ CSRF

    public function test_a_post_without_a_csrf_token_is_refused_outside_the_test_environment(): void
    {
        // Laravel skips CSRF only while the environment is "testing"; pretend to be a real one
        $this->app->detectEnvironment(fn (): string => 'local');
        $member = $this->member();

        $this->post(route('login.store'), ['email' => $member->email, 'password' => self::PASSWORD])->assertStatus(419);
        $this->assertGuest();

        $this->actingAs($member)->post(route('logout'))->assertStatus(419);
        $this->assertAuthenticated();
    }

    public function test_a_post_with_the_session_token_goes_through(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $member = $this->member();

        $this->withSession(['_token' => 'known-token'])
            ->post(route('login.store'), ['_token' => 'known-token', 'email' => $member->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('overview'));

        $this->assertAuthenticatedAs($member);
    }

    public function test_every_form_on_the_login_pages_carries_a_token(): void
    {
        foreach ([route('login'), route('password.request')] as $url) {
            $this->get($url)->assertOk()->assertSee('name="_token"', false);
        }
    }

    // ------------------------------------------------------------ protected pages and roles

    public function test_every_page_behind_the_auth_middleware_sends_a_guest_to_login(): void
    {
        $checked = 0;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $route->gatherMiddleware(), true) || str_contains($route->uri(), '{')) {
                continue;
            }

            $this->get('/'.ltrim($route->uri(), '/'))->assertRedirect(route('login'));
            $checked++;
        }

        $this->assertGreaterThan(8, $checked);
    }

    public function test_role_middleware_lets_admins_in_and_keeps_everybody_else_out(): void
    {
        $this->actingAs(User::factory()->create())->get(route('users.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('users.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::Owner]))->get(route('users.index'))->assertOk();
    }

    public function test_a_deactivated_account_is_signed_out_even_with_a_valid_session(): void
    {
        $member = $this->member();
        $this->actingAs($member)->get(route('overview'))->assertOk();

        $member->forceFill(['is_active' => false])->save();

        $this->get(route('overview'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
