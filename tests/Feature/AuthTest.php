<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\DemoGuest;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('overview'))->assertRedirect(route('login'));
        $this->get(route('tickets.index'))->assertRedirect(route('login'));
    }

    public function test_user_can_sign_in_and_is_sent_to_the_overview(): void
    {
        $user = User::factory()->create(['email' => 'a@example.test']);

        $this->post(route('login.store'), ['email' => 'a@example.test', 'password' => 'password'])->assertRedirect(route('overview'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_signing_in_as_the_demo_visitor_does_not_stamp_the_account(): void
    {
        $guest = User::factory()->stakeholder()->create(['email' => DemoGuest::email()]);
        $updatedAt = $guest->fresh()->updated_at;

        $this->travel(1)->minutes();
        $this->post(route('login.store'), ['email' => DemoGuest::email(), 'password' => 'password'])->assertRedirect(route('overview'));

        $this->assertAuthenticatedAs($guest);
        $this->assertNull($guest->fresh()->last_login_at);
        $this->assertEquals($updatedAt, $guest->fresh()->updated_at);
    }

    public function test_wrong_credentials_are_rejected_with_a_translated_message(): void
    {
        $user = User::factory()->create();

        $this->from(route('login'))->post(route('login.store'), ['email' => $user->email, 'password' => 'nope'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->withSession(['locale' => 'ar'])->post(route('login.store'), ['email' => $user->email, 'password' => 'nope'])
            ->assertSessionHasErrors(['email' => 'بيانات الدخول هذه لا تطابق سجلاتنا.']);
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $_) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'bad']);
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_users_are_logged_out(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)->get(route('overview'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_forgot_password_never_reveals_whether_an_account_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->post(route('password.email'), ['email' => $user->email]);
        $unknown = $this->post(route('password.email'), ['email' => 'ghost@example.test']);

        $known->assertSessionHas('status');
        $unknown->assertSessionHas('status', session('status'));
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_logout_ends_the_session(): void
    {
        $this->signIn();

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
