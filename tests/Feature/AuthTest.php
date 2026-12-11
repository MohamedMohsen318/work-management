<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\WelcomeMail;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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

    public function test_registration_creates_a_team_member_and_queues_a_welcome_mail(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'name' => 'Nora Test', 'username' => 'nora.test', 'email' => 'Nora@Example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('overview'));

        $user = User::query()->where('username', 'nora.test')->firstOrFail();
        $this->assertSame(UserRole::TeamMember, $user->role);
        $this->assertSame('nora@example.test', $user->email);
        $this->assertAuthenticatedAs($user);
        Mail::assertQueued(WelcomeMail::class, fn (WelcomeMail $m) => $m->user->is($user));
    }

    public function test_registration_validates_with_arabic_messages(): void
    {
        $this->withSession(['locale' => 'ar'])->post(route('register.store'), [])
            ->assertSessionHasErrors(['name' => 'الاسم مطلوب.', 'email' => 'البريد الإلكتروني مطلوب.']);
    }

    public function test_user_cannot_register_a_taken_username_or_email(): void
    {
        User::factory()->create(['username' => 'taken', 'email' => 'taken@example.test']);

        $this->post(route('register.store'), ['name' => 'X', 'username' => 'taken', 'email' => 'taken@example.test', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertSessionHasErrors(['username', 'email']);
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
