<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use App\Support\DemoGuest;
use Database\Seeders\DemoGuestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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

    public function test_it_creates_a_read_only_client_that_follows_only_open_tickets(): void
    {
        $this->enableDemo();
        $open = Ticket::factory()->count(3)->create();
        $draft = Ticket::factory()->status(TicketStatus::Draft)->create();
        $archived = Ticket::factory()->status(TicketStatus::Archived)->create();

        $this->seed(DemoGuestSeeder::class);

        $guest = User::query()->where('email', DemoGuest::email())->firstOrFail();

        $this->assertSame(UserRole::Stakeholder, $guest->role);
        $this->assertTrue($guest->is_active);
        $this->assertNotSame(self::PASSWORD, $guest->getRawOriginal('password'));
        $this->assertTrue(Hash::check(self::PASSWORD, $guest->password));
        $this->assertEqualsCanonicalizing($open->pluck('id')->all(), $guest->followedTickets()->pluck('tickets.id')->all());
        $this->assertFalse($draft->followers()->whereKey($guest->id)->exists());
        $this->assertFalse($archived->followers()->whereKey($guest->id)->exists());
    }

    public function test_running_it_twice_keeps_one_account_and_rotates_the_password(): void
    {
        $this->enableDemo();
        $this->seed(DemoGuestSeeder::class);

        $this->enableDemo('a-new-visitor-password-2');
        $this->seed(DemoGuestSeeder::class);

        $this->assertSame(1, User::query()->where('email', DemoGuest::email())->count());

        $guest = User::query()->where('email', DemoGuest::email())->firstOrFail();
        $this->assertTrue(Hash::check('a-new-visitor-password-2', $guest->password));
        $this->assertFalse(Hash::check(self::PASSWORD, $guest->password));
    }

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
