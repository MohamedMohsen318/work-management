<?php

declare(strict_types=1);

namespace App\Services\Administration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What one account holds in the database, counted from the schema instead of from a list someone maintains.
 *
 * The account-disposition step and M-3 both need the same numbers before anything is removed, and a hand-written list
 * of tables would go stale the first time a table gained a foreign key to users. So the foreign keys are read from
 * information_schema and every one of them is counted for the account.
 */
final class AccountFootprint
{
    /**
     * Every foreign key that points at users, with the number of rows it holds for this account.
     *
     * The rule is the delete rule the constraint itself declares: RESTRICT is what stops a delete, CASCADE and
     * SET NULL are what a delete would carry with it or leave behind.
     *
     * @return list<array{table: string, column: string, rule: string, rows: int}>
     */
    public static function references(int $userId): array
    {
        $keys = DB::select(<<<'SQL'
            SELECT k.TABLE_NAME AS table_name, k.COLUMN_NAME AS column_name, r.DELETE_RULE AS delete_rule
            FROM information_schema.KEY_COLUMN_USAGE k
            INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME = 'users'
            ORDER BY k.TABLE_NAME, k.COLUMN_NAME
            SQL);

        $references = [];

        foreach ($keys as $key) {
            $table = (string) $key->table_name;
            $column = (string) $key->column_name;

            // Names come from the schema, but a name that is not a plain identifier never reaches a query string.
            if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1 || preg_match('/^[A-Za-z0-9_]+$/', $column) !== 1) {
                continue;
            }

            $references[] = [
                'table' => $table,
                'column' => $column,
                'rule' => strtoupper((string) $key->delete_rule),
                'rows' => (int) DB::table($table)->where($column, $userId)->count(),
            ];
        }

        return $references;
    }

    /**
     * The six numbers the disposition decision is made on: what the account wrote, resolved, was assigned to and
     * followed, in tickets and in tasks.
     *
     * @return array{created: int, resolved: int, assigned: int, followed: int, tasks_created: int, tasks_assigned: int}
     */
    public static function work(int $userId): array
    {
        return [
            'created' => self::count('tickets', 'created_by', $userId),
            'resolved' => self::count('tickets', 'resolved_by', $userId),
            'assigned' => self::count('ticket_assignee', 'user_id', $userId),
            'followed' => self::count('ticket_follower', 'user_id', $userId),
            'tasks_created' => self::count('tasks', 'created_by', $userId),
            'tasks_assigned' => self::count('task_assignee', 'user_id', $userId),
        ];
    }

    /**
     * The references that stop a delete, with a row in them.
     *
     * @param  list<array{table: string, column: string, rule: string, rows: int}>  $references
     * @return list<array{table: string, column: string, rule: string, rows: int}>
     */
    public static function blocking(array $references): array
    {
        return array_values(array_filter(
            $references,
            static fn (array $reference): bool => $reference['rule'] === 'RESTRICT' && $reference['rows'] > 0,
        ));
    }

    private static function count(string $table, string $column, int $userId): int
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return 0;
        }

        return (int) DB::table($table)->where($column, $userId)->count();
    }
}
