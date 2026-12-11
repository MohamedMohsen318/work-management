<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Demo accounts – every password is "password". */
class UserSeeder extends Seeder
{
    /** @var list<array{0:string,1:string,2:string,3:UserRole,4:string,5:string}> name, username, email, role, team, locale */
    private const USERS = [
        ['Admin Blend', 'admin', 'admin@blend.test', UserRole::Admin, 'Platform Engineering', 'en'],
        ['Priya Sharma', 'priya.sharma', 'pm@blend.test', UserRole::ProjectManager, 'Platform Engineering', 'en'],
        ['Maria Perez', 'maria.perez', 'maria@blend.test', UserRole::TeamMember, 'Store Operations', 'en'],
        ['James Lee', 'james.lee', 'james@blend.test', UserRole::TeamMember, 'Store Operations', 'en'],
        ['John Smith', 'john.smith', 'john@blend.test', UserRole::TeamMember, 'Product', 'en'],
        ['Emma Reyes', 'emma.reyes', 'emma@blend.test', UserRole::TeamMember, 'Platform Engineering', 'en'],
        ['David Lee', 'david.lee', 'david@blend.test', UserRole::TeamMember, 'Platform Engineering', 'en'],
        ['Maria Chen', 'maria.chen', 'chen@blend.test', UserRole::TeamMember, 'QA', 'en'],
        ['Alex Carter', 'alex.carter', 'alex@blend.test', UserRole::TeamMember, 'Platform Engineering', 'en'],
        ['Sara Khalid', 'sara.khalid', 'sara@blend.test', UserRole::TeamMember, 'Integrations', 'ar'],
        ['Ahmed Alharbi', 'ahmed.alharbi', 'ahmed@blend.test', UserRole::TeamMember, 'Integrations', 'ar'],
        ['Yousef Nasser', 'yousef.nasser', 'yousef@blend.test', UserRole::TeamMember, 'Integrations', 'ar'],
        ['Noura Ali', 'noura.ali', 'noura@blend.test', UserRole::TeamMember, 'Customer Success', 'ar'],
        ['Lama Fahad', 'lama.fahad', 'lama@blend.test', UserRole::Stakeholder, 'Customer Success', 'ar'],
        ['Omar Saad', 'omar.saad', 'omar@blend.test', UserRole::Stakeholder, 'Analytics', 'ar'],
        ['Sophia Reed', 'sophia.reed', 'sophia@blend.test', UserRole::TeamMember, 'Analytics', 'en'],
    ];

    public function run(): void
    {
        $teams = Team::query()->pluck('id', 'name');

        foreach (self::USERS as [$name, $username, $email, $role, $team, $locale]) {
            User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'username' => $username,
                'password' => 'password',
                'role' => $role,
                'team_id' => $teams[$team],
                'locale' => $locale,
                'email_verified_at' => now(),
            ]);
        }
    }
}
