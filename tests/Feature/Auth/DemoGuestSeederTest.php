<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\DemoGuest;
use Database\Seeders\DemoGuestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoGuestSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'seeded-visitor-pass-1';

    private function enableDemo(?string $password = self::PASSWORD): void
    {
        config(['demo.guest_enabled' => true, 'demo_guest.password' => $password]);
    }

    public function test_it_refuses_to_run_when_the_demo_is_not_enabled(): void
    {
        config(['demo.guest_enabled' => false, 'demo_guest.password' => self::PASSWORD]);

        $this->expectException(RuntimeException::class);

        try {
            $this->seed(DemoGuestSeeder::class);
        } finally {
            $this->assertSame(0, User::query()->count());
        }
    }

    public function test_it_refuses_to_run_without_a_password_from_the_environment(): void
    {
        $this->enableDemo(null);

        $this->expectException(RuntimeException::class);

        try {
            $this->seed(DemoGuestSeeder::class);
        } finally {
            $this->assertSame(0, User::query()->count());
        }
    }

    public function test_it_refuses_a_short_password(): void
    {
        $this->enableDemo('short');

        $this->expectException(RuntimeException::class);

        try {
            $this->seed(DemoGuestSeeder::class);
        } finally {
            $this->assertSame(0, User::query()->count());
        }
    }

    /*
     * Two tests lived here and both are obsolete by the owner's decision, recorded in the part A delivery note and in
     * config/demo.php: the read-only visitor is gone with the customer accounts, so there is no role to create it with
     * and DemoGuestSeeder refuses on purpose. What replaced them is the seeder's refusal (the three tests above) and,
     * for the accounts themselves, DemoAccountsTest and DemoStatesTest.
     *
     *   test_it_creates_a_read_only_client_that_follows_only_open_tickets
     *   test_running_it_twice_keeps_one_account_and_rotates_the_password
     */

    public function test_the_login_page_shows_the_visitor_box_only_when_it_is_enabled_and_has_a_password(): void
    {
        $this->enableDemo();
        $this->get(route('login'))->assertOk()
            ->assertSee(__('demo_guest.title'))
            ->assertSee(DemoGuest::email())
            ->assertSee(self::PASSWORD);

        config(['demo.guest_enabled' => false]);
        $this->get(route('login'))->assertOk()->assertDontSee(__('demo_guest.title'));

        $this->enableDemo(null);
        $this->get(route('login'))->assertOk()->assertDontSee(__('demo_guest.title'));
    }
}
