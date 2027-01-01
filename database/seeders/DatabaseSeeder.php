<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isLocal()) {
            return;
        }

        User::query()->firstOrCreate(
            ['email' => 'dev@example.com'],
            ['name' => 'Dev User', 'password' => 'password'],
        );
    }
}
