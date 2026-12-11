<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TeamSeeder extends Seeder
{
    public const NAMES = ['Platform Engineering', 'Integrations', 'Product', 'Customer Success', 'Analytics', 'QA', 'Store Operations'];

    public function run(): void
    {
        foreach (self::NAMES as $name) {
            Team::query()->updateOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
        }
    }
}
