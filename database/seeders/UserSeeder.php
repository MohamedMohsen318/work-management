<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamKindMap;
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
    /**
     * The demo accounts, one line per person: name, username, email, role, team, locale.
     *
     * The two client accounts are gone with the read-only role they carried (document 3.1). The owner is the one
     * account with no team, and every other role has to agree with the kind of its team, which run() checks.
     *
     * @var list<array{0:string,1:string,2:string,3:UserRole,4:string|null,5:string}>
     */
    private const USERS = [
        ['Admin MMG', 'admin', 'admin@workmangment.test', UserRole::Owner, null, 'en'],
        ['Priya Sharma', 'priya.sharma', 'pm@workmangment.test', UserRole::TechnicalTeamManager, 'Platform Engineering', 'en'],
        ['Maria Perez', 'maria.perez', 'maria@workmangment.test', UserRole::OperationsTeamMember, 'Store Operations', 'en'],
        ['James Lee', 'james.lee', 'james@workmangment.test', UserRole::OperationsTeamMember, 'Store Operations', 'en'],
        ['John Smith', 'john.smith', 'john@workmangment.test', UserRole::TechnicalTeamMember, 'Product', 'en'],
        ['Emma Reyes', 'emma.reyes', 'emma@workmangment.test', UserRole::TechnicalTeamMember, 'Platform Engineering', 'en'],
        ['David Lee', 'david.lee', 'david@workmangment.test', UserRole::TechnicalTeamMember, 'Platform Engineering', 'en'],
        ['Maria Chen', 'maria.chen', 'chen@workmangment.test', UserRole::TechnicalTeamMember, 'QA', 'en'],
        ['Alex Carter', 'alex.carter', 'alex@workmangment.test', UserRole::TechnicalTeamMember, 'Platform Engineering', 'en'],
        ['Sara Khalid', 'sara.khalid', 'sara@workmangment.test', UserRole::TechnicalTeamMember, 'Integrations', 'ar'],
        ['Ahmed Alharbi', 'ahmed.alharbi', 'ahmed@workmangment.test', UserRole::TechnicalTeamMember, 'Integrations', 'ar'],
        ['Yousef Nasser', 'yousef.nasser', 'yousef@workmangment.test', UserRole::TechnicalTeamMember, 'Integrations', 'ar'],
        ['Noura Ali', 'noura.ali', 'noura@workmangment.test', UserRole::OperationsTeamManager, 'Customer Success', 'ar'],
        ['Sophia Reed', 'sophia.reed', 'sophia@workmangment.test', UserRole::TechnicalTeamMember, 'Analytics', 'en'],
    ];

    public function run(): void
    {
        $teams = Team::query()->pluck('id', 'name');

        foreach (self::USERS as [$name, $username, $email, $role, $team, $locale]) {
            $this->assertRoleAgreesWithTheTeam($role, $team);

            User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'username' => $username,
                'password' => $this->passwordFor($email),
                'role' => $role,
                'team_id' => $team === null ? null : $teams[$team],
                'locale' => $locale,
                'email_verified_at' => now(),
            ]);
        }
    }

    /**
     * One rule, checked before anything is written: a role belongs to a team kind, the owner belongs to no team, and a
     * team has to be a team the seeder knows. A demo dataset that breaks it would fail the first permission test.
     */
    private function assertRoleAgreesWithTheTeam(UserRole $role, ?string $team): void
    {
        if ($role === UserRole::Owner) {
            if ($team !== null) {
                throw new \RuntimeException('UserSeeder: the owner belongs to no team, and '.$team.' was given.');
            }

            return;
        }

        if ($team === null) {
            throw new \RuntimeException('UserSeeder: '.$role->value.' belongs to a team kind and needs a team.');
        }

        if (TeamKindMap::kindFor($team) !== $role->teamKind()) {
            throw new \RuntimeException('UserSeeder: '.$role->value.' does not belong to the kind of team '.$team.' is in.');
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
