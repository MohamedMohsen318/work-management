<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TeamSeeder::class,
            CategorySeeder::class,
            UserSeeder::class,
            SprintSeeder::class,
            TaskSeeder::class,
            TicketSeeder::class,
            NotificationSeeder::class,
        ]);
    }
}
