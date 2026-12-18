<?php

declare(strict_types=1);

use App\Services\Administration\AccountFootprint;
use App\Services\Teams\TeamKindMap;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROLES_BEFORE = ['admin', 'project_manager', 'team_member'];

    private const ROLES_AFTER = [
        'owner',
        'technical_team_manager',
        'operations_team_manager',
        'technical_team_member',
        'operations_team_member',
    ];

    private const WAITING_FOR_TECHNICAL = 'waiting_for_technical';

    private const WAITING_FOR_OPERATIONS = 'waiting_for_operations';

    public function up(): void
    {

        $this->refuseWhileATeamHasNoKind();
        $this->refuseWhileAWorkingAccountHasNoTeam();
        $this->refuseWhileAnAccountHasNoTargetRole();

        Schema::table('teams', function (Blueprint $table): void {
            $table->string('kind', 20)->nullable()->after('slug')->index();
        });

        Schema::table('teams', function (Blueprint $table): void {
            $table->string('description')->nullable()->after('kind');
        });

        $this->classifyTeams();
        $this->remapRoles();
        $this->assertEveryRoleIsOneOfTheFive();
    }

    public function down(): void
    {
        $this->mapTheFiveRolesBackToFour();
        $this->moveTicketsOutOfWaitingForTechnical();

        Schema::table('teams', function (Blueprint $table): void {
            $table->dropIndex(['kind']);
        });

        Schema::table('teams', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'description']);
        });
    }

    private function refuseWhileATeamHasNoKind(): void
    {
        $query = DB::table('teams')->orderBy('name');

        if (Schema::hasColumn('teams', 'kind')) {
            $query->whereNull('kind');
        }

        $unknown = [];

        foreach ($query->pluck('name') as $name) {
            if (TeamKindMap::kindFor((string) $name) === null) {
                $unknown[] = (string) $name;
            }
        }

        if ($unknown !== []) {
            throw new RuntimeException(
                'M-3 stops before it changes anything: '.count($unknown).' team(s) have no kind in '
                .'App\Services\Teams\TeamKindMap::KIND_BY_NAME, and the new role of every account in them depends on it: '
                .implode(', ', $unknown).'. '
                .'Add each name to that map as technical or operations, then run the migration again. Nothing was changed.',
            );
        }
    }

    private function refuseWhileAnAccountHasNoTargetRole(): void
    {
        $accounts = DB::table('users')
            ->select(['id', 'name', 'username', 'email', 'role', 'team_id', 'deleted_at'])
            ->whereNotIn('role', array_merge(self::ROLES_AFTER, self::ROLES_BEFORE))
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            return;
        }

        $teams = DB::table('teams')->pluck('name', 'id');
        $lines = [];

        foreach ($accounts as $account) {
            $work = AccountFootprint::work((int) $account->id);
            $team = $account->team_id === null
                ? 'no team'
                : (string) ($teams->get($account->team_id) ?? 'team #'.$account->team_id);

            $lines[] = sprintf(
                '  #%d %s (%s <%s>), role %s, %s, %s: tickets created %d, resolved %d, assigned %d, followed %d; tasks created %d, assigned %d',
                (int) $account->id,
                (string) $account->name,
                (string) $account->username,
                (string) $account->email,
                (string) $account->role,
                $team,
                $account->deleted_at === null ? 'active' : 'deleted',
                $work['created'],
                $work['resolved'],
                $work['assigned'],
                $work['followed'],
                $work['tasks_created'],
                $work['tasks_assigned'],
            );
        }

        throw new RuntimeException(
            "M-3 stops before it changes anything: {$accounts->count()} account(s) hold a role that has no target in the "
            ."five, so no role can be written for them and nothing has been removed:\n"
            .implode("\n", $lines)."\n"
            ."Removing an account is irreversible and is the owner's decision, so it is a separate step and not part of a "
            .'migration. Run "php artisan accounts:disposition" to see the same accounts with every row they hold in the '
            .'database, then choose one of: delete, convert to one of the five roles, or deactivate. Apply it with '
            .'"php artisan accounts:disposition --account=<id> --decision=<decision> --apply", and run M-3 again afterwards. '
            .'Nothing was changed.',
        );
    }

    private function refuseWhileAWorkingAccountHasNoTeam(): void
    {
        $orphans = DB::table('users')
            ->select(['id', 'name', 'email', 'role'])
            ->whereIn('role', ['project_manager', 'team_member', 'technical_team_manager', 'operations_team_manager', 'technical_team_member', 'operations_team_member'])
            ->whereNull('team_id')
            ->orderBy('id')
            ->get();

        if ($orphans->isEmpty()) {
            return;
        }

        $lines = $orphans->map(static fn (object $user): string => sprintf(
            '  #%d %s <%s>, role %s',
            (int) $user->id,
            (string) $user->name,
            (string) $user->email,
            (string) $user->role,
        ))->all();

        throw new RuntimeException(
            'M-3 stops before it changes anything: '.$orphans->count().' working account(s) have no team, and their new '
            ."role is decided by their team's kind:\n".implode("\n", $lines)."\n"
            .'Give each one a team on the users page, then run the migration again. Nothing was changed.',
        );
    }

    private function classifyTeams(): void
    {
        foreach (TeamKindMap::KIND_BY_NAME as $name => $kind) {
            DB::table('teams')->where('name', $name)->update(['kind' => $kind->value]);
        }

        $unclassified = DB::table('teams')->whereNull('kind')->orderBy('name')->pluck('name')->all();

        if ($unclassified !== []) {
            throw new RuntimeException(
                'M-3 classified every team it knows and '.count($unclassified).' team(s) are still without a kind: '
                .implode(', ', array_map(strval(...), $unclassified))
                .'. Nothing else was changed.',
            );
        }

        DB::statement('ALTER TABLE teams MODIFY COLUMN kind VARCHAR(20) NOT NULL');
    }

    private function remapRoles(): void
    {
        DB::table('users')->where('role', 'admin')->update(['role' => 'owner', 'team_id' => null]);

        DB::statement(<<<'SQL'
            UPDATE users
            INNER JOIN teams ON teams.id = users.team_id
            SET users.role = CASE
                WHEN users.role = 'project_manager' AND teams.kind = 'technical' THEN 'technical_team_manager'
                WHEN users.role = 'project_manager' AND teams.kind = 'operations' THEN 'operations_team_manager'
                WHEN users.role = 'team_member' AND teams.kind = 'technical' THEN 'technical_team_member'
                WHEN users.role = 'team_member' AND teams.kind = 'operations' THEN 'operations_team_member'
                ELSE users.role
            END
            WHERE users.role IN ('project_manager', 'team_member')
            SQL);
    }

    private function assertEveryRoleIsOneOfTheFive(): void
    {
        $unknown = DB::table('users')
            ->select('role', DB::raw('COUNT(*) AS accounts'))
            ->whereNotIn('role', self::ROLES_AFTER)
            ->groupBy('role')
            ->orderBy('role')
            ->get();

        if ($unknown->isNotEmpty()) {
            $lines = $unknown->map(static fn (object $row): string => '  '.$row->role.': '.$row->accounts.' account(s)')->all();

            throw new RuntimeException(
                "M-3 wrote the five roles and these values are still not one of them:\n".implode("\n", $lines)
                ."\nRoll the migration back, fix the rows, and run it again.",
            );
        }

        $ownerWithTeam = DB::table('users')->where('role', 'owner')->whereNotNull('team_id')->count();

        if ($ownerWithTeam > 0) {
            throw new RuntimeException("M-3 left {$ownerWithTeam} owner account(s) with a team. The owner belongs to no team (Q-4).");
        }

        $workingWithoutTeam = DB::table('users')
            ->whereIn('role', ['technical_team_manager', 'operations_team_manager', 'technical_team_member', 'operations_team_member'])
            ->whereNull('team_id')
            ->count();

        if ($workingWithoutTeam > 0) {
            throw new RuntimeException("M-3 left {$workingWithoutTeam} working account(s) with no team, so their role cannot be checked against a team kind.");
        }
    }

    private function mapTheFiveRolesBackToFour(): void
    {
        DB::table('users')->where('role', 'owner')->update(['role' => 'admin']);

        DB::table('users')
            ->whereIn('role', ['technical_team_manager', 'operations_team_manager'])
            ->update(['role' => 'project_manager']);

        DB::table('users')
            ->whereIn('role', ['technical_team_member', 'operations_team_member'])
            ->update(['role' => 'team_member']);
    }

    private function moveTicketsOutOfWaitingForTechnical(): void
    {
        if (! Schema::hasTable('ticket_status_histories')) {
            throw new RuntimeException(
                'M-3 cannot roll back: ticket_status_histories is missing, so a ticket moved out of '
                .self::WAITING_FOR_TECHNICAL.' could not be recorded. Nothing was changed.',
            );
        }

        DB::transaction(function (): void {
            $ids = DB::table('tickets')
                ->where('status', self::WAITING_FOR_TECHNICAL)
                ->orderBy('id')
                ->pluck('id')
                ->all();

            if ($ids === []) {
                return;
            }

            $now = now();

            foreach (array_chunk($ids, 500) as $chunk) {
                $rows = [];

                foreach ($chunk as $id) {
                    $rows[] = [
                        'ticket_id' => $id,
                        'from_status' => self::WAITING_FOR_TECHNICAL,
                        'to_status' => self::WAITING_FOR_OPERATIONS,

                        'owner' => 'operations',
                        'changed_by' => null,
                        'created_at' => $now,
                    ];
                }

                DB::table('ticket_status_histories')->insert($rows);
            }

            DB::table('tickets')->whereIn('id', $ids)->update(['status' => self::WAITING_FOR_OPERATIONS]);
        });

        $left = DB::table('tickets')->where('status', self::WAITING_FOR_TECHNICAL)->count();

        if ($left > 0) {
            throw new RuntimeException(
                'M-3 moved the tickets out of '.self::WAITING_FOR_TECHNICAL." and {$left} ticket(s) still hold it, so the "
                .'rollback stopped before dropping teams.kind. Look at those tickets.',
            );
        }
    }
};
