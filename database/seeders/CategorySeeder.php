<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public const NAMES = [
        'Incident', 'Integration', 'Enhancement', 'Service Request', 'Bug', 'Change Request',
        'Support', 'Feature Request', 'Access & Permissions', 'Reporting', 'Data & Quality', 'Configuration',
    ];

    public function run(): void
    {
        foreach (self::NAMES as $name) {
            Category::query()->updateOrCreate(['name' => $name]);
        }
    }
}
