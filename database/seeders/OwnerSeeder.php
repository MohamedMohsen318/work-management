<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the first owner account from config/owner.php.
 *
 * Set OWNER_EMAIL and OWNER_PASSWORD in .env to choose them. Without a
 * password in the environment a random one is generated and printed once.
 *
 * Every later account is created from the factory instead, for example:
 * php artisan tinker --execute="App\Models\User::factory()->manager()->create(['email' => 'manager@example.com']);"
 */
class OwnerSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('owner.password') ?: Str::password(16);

        $owner = User::query()->firstOrCreate(
            ['email' => config('owner.email')],
            [
                'name' => config('owner.name'),
                'password' => $password,
                'role' => Role::Owner,
                'email_verified_at' => now(),
            ],
        );

        if ($owner->wasRecentlyCreated && ! config('owner.password')) {
            $this->command?->warn('Owner account created for '.config('owner.email')." with the password: {$password}");
        }
    }
}
