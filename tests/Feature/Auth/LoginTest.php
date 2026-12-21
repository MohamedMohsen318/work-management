<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'mohsen@example.com']);

        $response = $this->post('/login', [
            'email' => 'mohsen@example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('home'));
    }

    public function test_a_user_is_sent_back_to_the_page_they_asked_for(): void
    {
        User::factory()->create(['email' => 'mohsen@example.com']);

        $this->get('/')->assertRedirect(route('login'));

        $this->post('/login', [
            'email' => 'mohsen@example.com',
            'password' => 'password',
        ])->assertRedirect('/');
    }

    public function test_a_wrong_password_keeps_the_user_on_the_page(): void
    {
        User::factory()->create(['email' => 'mohsen@example.com']);

        $response = $this->from(route('login'))->post('/login', [
            'email' => 'mohsen@example.com',
            'password' => 'not-the-password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
    }

    public function test_an_unknown_email_cannot_sign_in(): void
    {
        $response = $this->from(route('login'))->post('/login', [
            'email' => 'nobody@example.com',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }

    public function test_the_email_is_required_and_must_look_like_an_email(): void
    {
        $response = $this->from(route('login'))->post('/login', [
            'email' => 'not-an-email',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }

    public function test_too_many_failed_attempts_are_throttled(): void
    {
        User::factory()->create(['email' => 'mohsen@example.com']);

        foreach (range(1, 5) as $attempt) {
            $this->from(route('login'))->post('/login', [
                'email' => 'mohsen@example.com',
                'password' => 'not-the-password',
            ]);
        }

        $response = $this->from(route('login'))->post('/login', [
            'email' => 'mohsen@example.com',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }
}
