<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\TeamSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'demo-account-pass-1';

    /**
     * The demo no longer publishes one account per role: it publishes two, one from each team, and never the owner
     * (config/demo.php). What the old test protected - no role is doubled and the owner is not published - still holds.
     */
    public function test_the_demo_publishes_one_account_per_role_and_never_the_owner(): void
    {
        $roles = array_column(config('demo.accounts'), 'role');
        $published = array_values(array_filter(UserRole::cases(), fn (UserRole $role): bool => $role !== UserRole::Owner));

        $this->assertNotContains(UserRole::Owner->value, $roles, 'the owner is never published in the demo');
        $this->assertSame($roles, array_values(array_unique($roles)), 'one account per role');

        foreach ($roles as $role) {
            $this->assertContains($role, array_map(fn (UserRole $r): string => $r->value, $published), 'a demo account names a real role');
        }
    }

    public function test_every_demo_account_can_sign_in_with_the_shown_password(): void
    {
        config(['demo.enabled' => true, 'demo.password' => self::PASSWORD]);

        $this->seed([TeamSeeder::class, UserSeeder::class]);

        foreach (config('demo.accounts') as $account) {
            $this->post(route('login.store'), ['email' => $account['email'], 'password' => config('demo.password')])
                ->assertRedirect(route('overview'));

            $user = User::query()->where('email', $account['email'])->firstOrFail();
            $this->assertAuthenticatedAs($user);
            $this->assertSame($account['role'], $user->role->value);

            $this->post(route('logout'));
            $this->assertGuest();
        }
    }

    public function test_the_login_page_shows_the_demo_credentials_in_a_labelled_box_when_enabled(): void
    {
        config(['demo.enabled' => true, 'demo.password' => self::PASSWORD]);

        $page = $this->get(route('login'))->assertOk()->assertSee(__('demo.title'));

        foreach (config('demo.accounts') as $account) {
            $page->assertSee($account['email'])->assertSee(__('demo.roles.'.$account['role']));
        }
        $page->assertSee(config('demo.password'));
    }

    public function test_the_demo_box_is_not_rendered_when_demo_accounts_are_disabled(): void
    {
        config(['demo.enabled' => false]);

        $this->get(route('login'))->assertOk()->assertDontSee(__('demo.title'))->assertDontSee('lama@workmangment.test');
    }
}
