<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Support\DemoGuest;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * The read-only visitor of the public demo: php artisan db:seed --class=DemoGuestSeeder
 * Runs only on a demo site (DEMO_ACCOUNTS=true) and only with a password taken from DEMO_GUEST_PASSWORD.
 */
class DemoGuestSeeder extends Seeder
{
    private const MIN_PASSWORD_LENGTH = 12;

    private const FOLLOWED_TICKETS = 6;

    public function run(): void
    {
        if (! config('demo.enabled')) {
            throw new RuntimeException('DemoGuestSeeder: the visitor account exists on a demo site only. Set DEMO_ACCOUNTS=true first.');
        }

        $password = config('demo_guest.password');

        if (! is_string($password) || mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new RuntimeException('DemoGuestSeeder: set DEMO_GUEST_PASSWORD in the environment (at least '.self::MIN_PASSWORD_LENGTH.' characters).');
        }

        $guest = User::query()->updateOrCreate(['email' => DemoGuest::email()], [
            'name' => 'Demo Visitor',
            'username' => 'demo.visitor',
            'password' => $password,
            'role' => UserRole::Stakeholder,
            'team_id' => Team::query()->where('name', 'Customer Success')->value('id'),
            'locale' => 'en',
            'email_verified_at' => now(),
        ]);

        $guest->forceFill(['is_active' => true])->save();

        // a client only sees the tickets it follows, so give the demo a few to look at
        Ticket::query()
            ->whereNotIn('status', [TicketStatus::Draft->value, TicketStatus::Archived->value])
            ->orderBy('id')
            ->limit(self::FOLLOWED_TICKETS)
            ->get()
            ->each(fn (Ticket $ticket) => $ticket->followers()->syncWithoutDetaching([$guest->getKey()]));
    }
}
