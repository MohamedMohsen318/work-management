<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data accounts. No password is written in code:
 * - the accounts published in config/demo.php get DEMO_ACCOUNTS_PASSWORD while the demo accounts are on;
 * - every other account, the administrator included, gets SEED_PASSWORD (never the published one);
 * - without either, a random password (use "forgot password" to set one).
 */
class UserSeeder extends Seeder
{
    /** @var list<array{0:string,1:string,2:string,3:UserRole,4:string,5:string}> name, username, email, role, team, locale */
    private const USERS = [
        ['Admin MMG', 'admin', 'admin@workmangment.test', UserRole::Admin, 'Platform Engineering', 'en'],
        ['Priya Sharma', 'priya.sharma', 'pm@workmangment.test', UserRole::ProjectManager, 'Platform Engineering', 'en'],
        ['Maria Perez', 'maria.perez', 'maria@workmangment.test', UserRole::TeamMember, 'Store Operations', 'en'],
        ['James Lee', 'james.lee', 'james@workmangment.test', UserRole::TeamMember, 'Store Operations', 'en'],
        ['John Smith', 'john.smith', 'john@workmangment.test', UserRole::TeamMember, 'Product', 'en'],
        ['Emma Reyes', 'emma.reyes', 'emma@workmangment.test', UserRole::TeamMember, 'Platform Engineering', 'en'],
        ['David Lee', 'david.lee', 'david@workmangment.test', UserRole::TeamMember, 'Platform Engineering', 'en'],
        ['Maria Chen', 'maria.chen', 'chen@workmangment.test', UserRole::TeamMember, 'QA', 'en'],
        ['Alex Carter', 'alex.carter', 'alex@workmangment.test', UserRole::TeamMember, 'Platform Engineering', 'en'],
        ['Sara Khalid', 'sara.khalid', 'sara@workmangment.test', UserRole::TeamMember, 'Integrations', 'ar'],
        ['Ahmed Alharbi', 'ahmed.alharbi', 'ahmed@workmangment.test', UserRole::TeamMember, 'Integrations', 'ar'],
        ['Yousef Nasser', 'yousef.nasser', 'yousef@workmangment.test', UserRole::TeamMember, 'Integrations', 'ar'],
        ['Noura Ali', 'noura.ali', 'noura@workmangment.test', UserRole::TeamMember, 'Customer Success', 'ar'],
        ['Lama Fahad', 'lama.fahad', 'lama@workmangment.test', UserRole::Stakeholder, 'Customer Success', 'ar'],
        ['Omar Saad', 'omar.saad', 'omar@workmangment.test', UserRole::Stakeholder, 'Analytics', 'ar'],
        ['Sophia Reed', 'sophia.reed', 'sophia@workmangment.test', UserRole::TeamMember, 'Analytics', 'en'],
    ];

    public function run(): void
    {
        $teams = Team::query()->pluck('id', 'name');

        foreach (self::USERS as [$name, $username, $email, $role, $team, $locale]) {
            User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'username' => $username,
                'password' => $this->passwordFor($email),
                'role' => $role,
                'team_id' => $teams[$team],
                'locale' => $locale,
                'email_verified_at' => now(),
            ]);
        }
    }

    private function passwordFor(string $email): string
    {
        $published = config('demo.enabled') ? (string) config('demo.password') : '';

        if ($published !== '' && in_array($email, array_column(config('demo.accounts'), 'email'), true)) {
            return $published;
        }

        $private = (string) config('demo.seed_password');

        return $private !== '' && $private !== $published ? $private : Str::random(40);
    }
}
