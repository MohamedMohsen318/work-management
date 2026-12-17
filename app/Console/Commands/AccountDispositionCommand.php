<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\TeamKind;
use App\Enums\UserRole;
use App\Support\AccountFootprint;
use App\Support\TeamKindMap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * The one step allowed to remove an account whose role has no successor in the five (document 2.8, 3.1).
 *
 * Phase 2 removes the customer accounts, and removing an account is irreversible, so it does not happen inside the
 * migration and it does not happen on a guess. This command does two things and never a third:
 *
 *   1. without --apply it reports. Every account holding a role outside the five is listed with every row it holds in
 *      the database, counted from the schema's own foreign keys, and the references that would stop a delete are named.
 *   2. with --apply and an explicit --decision it writes exactly one of three outcomes for the accounts named by
 *      --account: delete (hard, and only when nothing restricts it), convert to one of the five roles, or deactivate
 *      (convert and switch off). It writes a JSON record of what it did and where.
 *
 * It never touches an account that already holds one of the five roles, and it never decides by itself.
 */
final class AccountDispositionCommand extends Command
{
    /** @var string */
    protected $signature = 'accounts:disposition
                            {--decision=report : report, delete, convert or deactivate}
                            {--account=* : the user id the decision applies to; repeat it for more than one}
                            {--to= : the role to write for convert and deactivate, or auto for the member role matching each account team kind}
                            {--reassign-to= : with delete, the user id that takes over the tickets, tasks and sprints the removed account created}
                            {--apply : write the decision; without it nothing is written}';

    /** @var string */
    protected $description = 'Report what each account without a role in the five holds, and apply the owner\'s decision for it';

    public function handle(): int
    {
        $decision = (string) $this->option('decision');

        if (! in_array($decision, ['report', 'delete', 'convert', 'deactivate'], true)) {
            $this->error('Unknown --decision. Use report, delete, convert or deactivate.');

            return self::FAILURE;
        }

        $accounts = $this->affectedAccounts();

        if ($accounts === []) {
            $this->info('No account holds a role outside the five roles, so there is nothing to decide.');

            return self::SUCCESS;
        }

        $this->report($accounts);

        if ($decision === 'report' || ! (bool) $this->option('apply')) {
            $this->newLine();
            $this->line('Read only: nothing was written. Add --account=<id> --decision=<delete|convert|deactivate> --apply to write.');

            return self::SUCCESS;
        }

        return $this->applyDecision($accounts, $decision);
    }

    /**
     * Every account whose role is not one of the five, including soft-deleted ones: a deleted row still holds a role
     * value, and a value no enum knows is a value that breaks the first query that reads it.
     *
     * @return list<object>
     */
    private function affectedAccounts(): array
    {
        $query = DB::table('users')
            ->select(['id', 'name', 'username', 'email', 'role', 'team_id', 'is_active', 'deleted_at'])
            ->whereNotIn('role', UserRole::values())
            ->orderBy('id');

        $requested = array_values(array_filter(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $this->option('account'),
        ), static fn (int $id): bool => $id > 0));

        if ($requested !== []) {
            $query->whereIn('id', $requested);
        }

        return $query->get()->all();
    }

    /** @param list<object> $accounts */
    private function report(array $accounts): void
    {
        $teams = DB::table('teams')->pluck('name', 'id');
        $rows = [];

        foreach ($accounts as $account) {
            $work = AccountFootprint::work((int) $account->id);
            $blocking = AccountFootprint::blocking(AccountFootprint::references((int) $account->id));
            $team = $account->team_id === null ? 'no team' : (string) ($teams->get($account->team_id) ?? 'team #'.$account->team_id);

            $rows[] = [
                (int) $account->id,
                (string) $account->name,
                (string) $account->role,
                $team,
                $account->deleted_at === null ? ((bool) $account->is_active ? 'active' : 'inactive') : 'deleted',
                $work['created'].' / '.$work['resolved'].' / '.$work['assigned'].' / '.$work['followed'],
                $work['tasks_created'].' / '.$work['tasks_assigned'],
                $blocking === [] ? 'none' : implode(', ', array_map(
                    static fn (array $reference): string => $reference['table'].'.'.$reference['column'].' ('.$reference['rows'].')',
                    $blocking,
                )),
            ];
        }

        $this->newLine();
        $this->line('Accounts holding a role outside the five ('.count($accounts).'):');
        $this->table(
            ['id', 'name', 'role', 'team', 'state', 'tickets created / resolved / assigned / followed', 'tasks created / assigned', 'a delete is blocked by'],
            $rows,
        );
        $this->line('Everything a delete would carry with it is counted from the schema: CASCADE rows go with the account, SET NULL rows keep the record and lose the name.');
    }

    /**
     * @param  list<object>  $accounts
     */
    private function applyDecision(array $accounts, string $decision): int
    {
        $to = $this->option('to');
        $fixed = null;
        $auto = false;

        if ($decision === 'convert' || $decision === 'deactivate') {
            if (is_string($to) && $to === 'auto') {
                // The two accounts a phase like this removes are usually in teams of different kinds, so one role
                // cannot fit both. auto writes the member role of each account's own team kind (document 2.8).
                $auto = true;
            } else {
                $fixed = is_string($to) ? UserRole::tryFrom($to) : null;

                if ($fixed === null) {
                    $this->error('--decision='.$decision.' needs --to= one of: '.implode(', ', UserRole::values()).', or --to=auto. Nothing was written.');

                    return self::FAILURE;
                }
            }
        }

        $reassignTo = (int) ($this->option('reassign-to') ?? 0);
        $done = [];
        $written = [];

        foreach ($accounts as $account) {
            $id = (int) $account->id;

            if ($decision === 'delete') {
                $blocking = AccountFootprint::blocking(AccountFootprint::references($id));

                if ($blocking !== [] && $reassignTo === 0) {
                    $this->error(
                        'Account #'.$id.' cannot be deleted while it holds rows the schema refuses to lose: '
                        .implode(', ', array_map(
                            static fn (array $reference): string => $reference['table'].'.'.$reference['column'].' ('.$reference['rows'].' row(s))',
                            $blocking,
                        )).'. Nothing was written. '
                        .'Choose convert or deactivate, or pass --reassign-to=<user id> to move those rows to another account first.',
                    );

                    return self::FAILURE;
                }

                if ($blocking !== []) {
                    $replacement = DB::table('users')->where('id', $reassignTo)->whereNull('deleted_at')->value('id');

                    if ($replacement === null) {
                        $this->error('--reassign-to='.$reassignTo.' is not an existing active account. Nothing was written.');

                        return self::FAILURE;
                    }

                    if ($reassignTo === $id) {
                        $this->error('--reassign-to cannot be the account being removed. Nothing was written.');

                        return self::FAILURE;
                    }

                    DB::transaction(function () use ($blocking, $id, $reassignTo): void {
                        foreach ($blocking as $reference) {
                            DB::table($reference['table'])->where($reference['column'], $id)->update([$reference['column'] => $reassignTo]);
                        }
                    });

                    $written[] = 'reassigned '.implode(', ', array_map(
                        static fn (array $reference): string => $reference['table'].'.'.$reference['column'].' ('.$reference['rows'].')',
                        $blocking,
                    )).' from account #'.$id.' to account #'.$reassignTo;
                }

                DB::transaction(static function () use ($id): void {
                    DB::table('users')->where('id', $id)->delete();
                });

                $done[] = ['id' => $id, 'decision' => 'delete'];
                $this->line('Deleted account #'.$id.' ('.$account->email.').');

                continue;
            }

            $target = $auto ? $this->memberRoleFor($account) : $fixed;

            if ($target === null) {
                $this->error('Account #'.$id.' is in no team with a known kind, so --to=auto cannot choose a role for it. Nothing was written.');

                return self::FAILURE;
            }

            $refusal = $this->refuseRoleThatDisagreesWithTheTeam($account, $target);

            if ($refusal !== null) {
                $this->error($refusal.' Nothing was written.');

                return self::FAILURE;
            }

            $attributes = ['role' => $target->value];

            if ($decision === 'deactivate') {
                $attributes['is_active'] = false;
            }

            DB::transaction(static function () use ($id, $attributes): void {
                DB::table('users')->where('id', $id)->update($attributes);
            });

            $done[] = ['id' => $id, 'decision' => $decision, 'role' => $target->value];
            $this->line(($decision === 'deactivate' ? 'Deactivated' : 'Converted').' account #'.$id.' ('.$account->email.') to '.$target->value.'.');
        }

        $path = $this->writeRecord($done, $written, $decision, $auto ? 'auto' : $fixed?->value);

        $this->newLine();
        $this->info('Wrote '.count($done).' change(s). Record: '.$path);
        $this->line('Now run "php artisan migrate --path=database/migrations/2026_12_17_000003_five_roles_and_team_kinds.php".');

        return self::SUCCESS;
    }

    /** The member role of the account's own team kind: the one target that fits a team of either kind. */
    private function memberRoleFor(object $account): ?UserRole
    {
        if ($account->team_id === null) {
            return null;
        }

        $teamKind = null;

        if (Schema::hasColumn('teams', 'kind')) {
            $stored = DB::table('teams')->where('id', $account->team_id)->value('kind');
            $teamKind = is_string($stored) ? TeamKind::tryFrom($stored) : null;
        }

        if ($teamKind === null) {
            $name = DB::table('teams')->where('id', $account->team_id)->value('name');
            $teamKind = TeamKindMap::kindFor(is_string($name) ? $name : null);
        }

        return match ($teamKind) {
            TeamKind::Technical => UserRole::TechnicalTeamMember,
            TeamKind::Operations => UserRole::OperationsTeamMember,
            null => null,
        };
    }

    /**
     * A role belongs to a team kind, so the role written here has to agree with the team the account is in. The team's
     * kind is read from teams.kind when M-3 has already added it, and from the name map when it has not, so the command
     * works before and after the migration.
     */
    private function refuseRoleThatDisagreesWithTheTeam(object $account, UserRole $target): ?string
    {
        $teamName = $account->team_id === null
            ? null
            : DB::table('teams')->where('id', $account->team_id)->value('name');

        $teamKind = null;

        if ($account->team_id !== null) {
            if (Schema::hasColumn('teams', 'kind')) {
                $stored = DB::table('teams')->where('id', $account->team_id)->value('kind');
                $teamKind = is_string($stored) ? TeamKind::tryFrom($stored) : null;
            }

            $teamKind ??= TeamKindMap::kindFor(is_string($teamName) ? $teamName : null);
        }

        if ($account->team_id !== null && $teamKind === null) {
            return 'Account #'.$account->id.' is in a team with no kind ('.(string) $teamName.'), so no working role can be checked against it.';
        }

        $roleKind = $target->teamKind();

        if ($account->team_id === null && $roleKind !== null) {
            return 'Account #'.$account->id.' has no team, and '.$target->value.' belongs to the '.$roleKind->value
                .' team kind. Give the account a team first, or choose owner.';
        }

        if ($account->team_id !== null && $roleKind !== $teamKind) {
            $roleKindName = $roleKind === null ? 'no' : $roleKind->value;

            return 'Account #'.$account->id.' is in a '.$teamKind->value.' team, and '.$target->value.' belongs to the '
                .$roleKindName.' team kind. Choose the role that matches the team.';
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $done
     * @param  list<string>  $written
     */
    private function writeRecord(array $done, array $written, string $decision, ?string $to): string
    {
        $directory = storage_path('app/phase2');

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $path = $directory.'/account-disposition-'.now()->format('Ymd-His').'.json';

        File::put($path, (string) json_encode([
            'at' => now()->toIso8601String(),
            'decision' => $decision,
            'to' => $to,
            'accounts' => $done,
            'other_changes' => $written,
            'note' => 'M-3 cannot restore a removed account on rollback. The pre-migration dump is the only copy.',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $path;
    }
}
