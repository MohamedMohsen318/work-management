<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\TeamSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DemoStatesTest extends TestCase
{
    use EvaluatesConfig, RefreshDatabase;

    /** @param array<string, string|null> $environment */
    private function useDemo(array $environment): void
    {
        config(['demo' => $this->configUnder('demo', $environment + [
            'DEMO_ACCOUNTS' => null,
            'DEMO_ACCOUNTS_PASSWORD' => null,
            'SEED_PASSWORD' => null,
        ])]);
    }

    /** The published accounts are the way into the demo; the administrator is never one of them. */
    public function test_accounts_use_the_password_from_the_environment(): void
    {
        $password = Str::random(20);
        $this->useDemo(['DEMO_ACCOUNTS' => 'true', 'DEMO_ACCOUNTS_PASSWORD' => $password]);
        $this->seed([TeamSeeder::class, UserSeeder::class]);

        $this->get(route('login'))->assertOk()
            ->assertSee(__('demo.title'))
            ->assertSee($password)
            ->assertDontSee('admin@workmangment.test');

        foreach (config('demo.accounts') as $account) {
            $user = User::query()->where('email', $account['email'])->firstOrFail();

            $this->assertSame($account['role'], $user->role->value);
            $this->assertNotSame(UserRole::Owner, $user->role);
            $this->assertTrue(Hash::check($password, $user->password));
        }

        foreach (User::query()->where('role', UserRole::Owner)->get() as $admin) {
            $this->assertFalse(Hash::check($password, $admin->password));
        }
    }

    public function test_the_accounts_flag_without_a_password_publishes_nothing(): void
    {
        $this->useDemo(['DEMO_ACCOUNTS' => 'true']);

        $this->assertFalse(config('demo.enabled'));
        $this->get(route('login'))->assertOk()->assertDontSee(__('demo.title'));
    }

    public function test_with_both_off_the_login_page_offers_nothing(): void
    {
        $this->useDemo([]);

        $this->get(route('login'))->assertOk()->assertDontSee(__('demo.title'));
    }

    public function test_the_administrator_gets_the_private_seed_password_only(): void
    {
        $published = Str::random(20);
        $private = Str::random(20);
        $this->useDemo(['DEMO_ACCOUNTS' => 'true', 'DEMO_ACCOUNTS_PASSWORD' => $published, 'SEED_PASSWORD' => $private]);
        $this->seed([TeamSeeder::class, UserSeeder::class]);

        $admin = User::query()->where('email', 'admin@workmangment.test')->firstOrFail();

        $this->assertTrue(Hash::check($private, $admin->password));
        $this->assertFalse(Hash::check($published, $admin->password));
    }
}
