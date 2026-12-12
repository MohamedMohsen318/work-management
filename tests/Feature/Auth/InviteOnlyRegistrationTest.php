<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Jobs\SendWelcomeEmail;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\LoadsClientAccountRoutes;
use Tests\TestCase;

class InviteOnlyRegistrationTest extends TestCase
{
    use LoadsClientAccountRoutes, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadClientAccountRoutes();
    }

    /** @return array<string, string|int|null> */
    private function payload(array $override = []): array
    {
        return $override + [
            'name' => 'Client One',
            'username' => 'client.one',
            'email' => 'client.one@example.test',
            'password' => 'Str0ng-Passw0rd!',
            'password_confirmation' => 'Str0ng-Passw0rd!',
        ];
    }

    public function test_the_register_page_is_gone_for_a_guest(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_a_guest_cannot_create_an_account_through_the_register_endpoint(): void
    {
        $this->post('/register', $this->payload())->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'client.one@example.test']);
    }

    public function test_a_signed_in_user_is_bounced_from_the_register_endpoint_and_creates_nothing(): void
    {
        $this->actingAs($this->makeUser('admin'))->post('/register', $this->payload())->assertRedirect(route('overview'));

        $this->assertDatabaseMissing('users', ['email' => 'client.one@example.test']);
    }

    public function test_the_login_page_has_no_way_to_register(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('/register', false);
    }

    public function test_a_guest_cannot_reach_the_client_account_screen(): void
    {
        $this->get(route('admin.clients.create'))->assertRedirect(route('login'));
        $this->post(route('admin.clients.store'), $this->payload())->assertRedirect(route('login'));

        $this->assertDatabaseMissing('users', ['email' => 'client.one@example.test']);
    }

    public function test_only_an_admin_can_use_the_client_account_screen(): void
    {
        foreach ([null, 'projectManager', 'stakeholder'] as $state) {
            $this->actingAs($this->makeUser($state));

            $this->get(route('admin.clients.create'))->assertForbidden();
            $this->post(route('admin.clients.store'), $this->payload())->assertForbidden();
        }

        $this->assertDatabaseMissing('users', ['email' => 'client.one@example.test']);

        $this->actingAs($this->makeUser('admin'))->get(route('admin.clients.create'))->assertOk()
            ->assertSee(__('client_accounts.title'));
    }

    public function test_an_admin_creates_a_stakeholder_account_that_can_sign_in(): void
    {
        Bus::fake([SendWelcomeEmail::class]);
        $team = Team::factory()->create();

        $this->actingAs($this->makeUser('admin'))
            ->post(route('admin.clients.store'), $this->payload(['team_id' => $team->id, 'role' => 'admin']))
            ->assertRedirect(route('users.index'));

        $client = User::query()->where('email', 'client.one@example.test')->firstOrFail();
        $this->assertSame(UserRole::Stakeholder, $client->role);
        $this->assertSame($team->id, $client->team_id);
        $this->assertTrue(Hash::check('Str0ng-Passw0rd!', $client->password));
        Bus::assertDispatched(SendWelcomeEmail::class, fn (SendWelcomeEmail $job): bool => $job->user->is($client));

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => 'client.one@example.test', 'password' => 'Str0ng-Passw0rd!'])
            ->assertRedirect(route('overview'));
        $this->assertAuthenticatedAs($client);
    }

    public function test_the_client_account_form_rejects_a_taken_email_and_a_taken_username(): void
    {
        $this->makeUser(null, null, ['email' => 'client.one@example.test', 'username' => 'client.one']);
        $users = User::query()->count();

        $this->actingAs($this->makeUser('admin'))
            ->post(route('admin.clients.store'), $this->payload())
            ->assertSessionHasErrors(['email', 'username']);

        $this->assertSame($users + 1, User::query()->count());
    }
}
