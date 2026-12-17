<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The demo companies. Two of them are Arabic names on purpose: the companies table compares names with
 * utf8mb4_0900_ai_ci, and the seed is where that is visible in the demo data.
 */
class CompanySeeder extends Seeder
{
    public function run(): void
    {
        $companies = [
            ['name' => 'شركة النور للتجارة', 'contact_name' => 'سارة الحربي', 'contact_email' => 'sara@alnoor.test'],
            ['name' => 'شركة المثال', 'contact_name' => 'Ahmed Alharbi', 'contact_email' => 'ahmed@almithal.test'],
            ['name' => 'Jahez', 'contact_name' => 'Jahez Support', 'contact_email' => 'support@jahez.test'],
            ['name' => 'Acme Co', 'contact_name' => 'Dana Smith', 'contact_email' => 'dana@acme.test'],
            ['name' => 'Globex', 'contact_name' => 'Omar Saad', 'contact_email' => 'omar@globex.test'],
            ['name' => 'Initech Holdings', 'contact_name' => 'Priya Sharma', 'contact_email' => 'priya@initech.test'],
        ];

        foreach ($companies as $company) {
            $slug = Str::slug($company['name']);
            $slug = $slug === '' ? 'company-'.substr(sha1($company['name']), 0, 8) : $slug;

            Company::query()->firstOrCreate(
                ['name' => $company['name']],
                [
                    'slug' => $slug,
                    'contact_name' => $company['contact_name'],
                    'contact_email' => $company['contact_email'],
                    'contact_phone' => null,
                    'status' => CompanyStatus::Active,
                ],
            );
        }
    }
}
