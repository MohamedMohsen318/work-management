<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Content and schema digests for the migration harness (architecture document 10.4).
 *
 * The digest is computed in PHP, never in SQL: md5(group_concat(...)) truncates at group_concat_max_len (1024 bytes by
 * default), so a digest over more than a handful of rows would compare two truncated prefixes and pass. Here the rows
 * are read in chunks of 1000, in a fixed order, and hashed with hash_update() over hash('sha256'), so no SQL string
 * limit exists on the path. The column list is read once per table from information_schema in ordinal order: a column
 * added later changes the digest on purpose.
 */
final class SchemaDigest
{
    /** Rows per query. Big enough to be cheap, small enough to stay out of memory on a real table. */
    private const CHUNK = 1000;

    /** @return list<string> the base tables of the connection's database, in name order */
    public static function tableNames(string $connection): array
    {
        $rows = DB::connection($connection)
            ->table('information_schema.tables')
            ->select('table_name as table_name')
            ->where('table_schema', self::database($connection))
            ->where('table_type', 'BASE TABLE')
            ->orderBy('table_name')
            ->pluck('table_name')
            ->all();

        return array_values(array_map(static fn ($name): string => (string) $name, $rows));
    }

    /**
     * Every table of the database, each with its row count and content digest.
     *
     * @return array<string, array{rows: int, sha256: string}>
     */
    public static function rows(string $connection, array $excludeByTable = []): array
    {
        $digests = [];

        foreach (self::tableNames($connection) as $table) {
            $digests[$table] = self::table($connection, $table, $excludeByTable[$table] ?? []);
        }

        return $digests;
    }

    /** @return array{rows: int, sha256: string} */
    public static function table(string $connection, string $table, array $exclude = []): array
    {
        $columns = self::columns($connection, $table);

        if ($exclude !== []) {
            $columns = array_values(array_diff($columns, $exclude));
        }

        $order = array_values(array_diff(self::primaryKey($connection, $table) ?: $columns, $exclude));

        if ($order === []) {
            $order = $columns;
        }

        $hash = hash_init('sha256');
        $rows = 0;

        $query = DB::connection($connection)->table($table);

        foreach ($order as $column) {
            $query->orderBy($column);
        }

        $query->chunk(self::CHUNK, function ($chunk) use ($hash, $columns, &$rows): void {
            foreach ($chunk as $row) {
                $rows++;
                $cells = [];

                foreach ($columns as $column) {
                    $value = $row->{$column} ?? null;
                    $cells[] = $column.'='.($value === null ? "\x00null" : (string) $value);
                }

                hash_update($hash, implode("\x1f", $cells)."\x1e");
            }
        });

        return ['rows' => $rows, 'sha256' => hash_final($hash)];
    }

    /** One hash over every table, column, index and foreign key: the shape of the schema, not its content. */
    public static function schema(string $connection): string
    {
        $database = self::database($connection);
        $db = DB::connection($connection);
        $parts = [];

        foreach (self::tableNames($connection) as $table) {
            $parts[] = 'table '.$table;

            foreach ($db->table('information_schema.columns')
                ->where('table_schema', $database)->where('table_name', $table)
                ->orderBy('ordinal_position')
                ->get(['column_name as column_name', 'column_type as column_type', 'is_nullable as is_nullable', 'column_default as column_default', 'extra as extra', 'collation_name as collation_name']) as $column) {
                $parts[] = implode('|', ['column', $table, (string) $column->column_name, (string) $column->column_type,
                    (string) $column->is_nullable, (string) $column->column_default, (string) $column->extra, (string) $column->collation_name]);
            }

            foreach ($db->table('information_schema.statistics')
                ->where('table_schema', $database)->where('table_name', $table)
                ->orderBy('index_name')->orderBy('seq_in_index')
                ->get(['index_name as index_name', 'non_unique as non_unique', 'seq_in_index as seq_in_index', 'column_name as column_name', 'sub_part as sub_part', 'index_type as index_type']) as $index) {
                $parts[] = implode('|', ['index', $table, (string) $index->index_name, (string) $index->non_unique,
                    (string) $index->seq_in_index, (string) $index->column_name, (string) $index->sub_part, (string) $index->index_type]);
            }

            foreach ($db->table('information_schema.key_column_usage')
                ->where('table_schema', $database)->where('table_name', $table)
                ->whereNotNull('referenced_table_name')
                ->orderBy('constraint_name')->orderBy('ordinal_position')
                ->get(['constraint_name as constraint_name', 'column_name as column_name', 'referenced_table_name as referenced_table_name', 'referenced_column_name as referenced_column_name']) as $key) {
                $parts[] = implode('|', ['foreign', $table, (string) $key->constraint_name, (string) $key->column_name,
                    (string) $key->referenced_table_name, (string) $key->referenced_column_name]);
            }

            foreach ($db->table('information_schema.referential_constraints')
                ->where('constraint_schema', $database)->where('table_name', $table)
                ->orderBy('constraint_name')
                ->get(['constraint_name as constraint_name', 'update_rule as update_rule', 'delete_rule as delete_rule']) as $rule) {
                $parts[] = implode('|', ['rule', $table, (string) $rule->constraint_name, (string) $rule->update_rule, (string) $rule->delete_rule]);
            }
        }

        return hash('sha256', implode("\n", $parts));
    }

    /** @return list<string> */
    private static function columns(string $connection, string $table): array
    {
        $rows = DB::connection($connection)
            ->table('information_schema.columns')
            ->where('table_schema', self::database($connection))
            ->where('table_name', $table)
            ->orderBy('ordinal_position')
            ->select('column_name as column_name')
            ->pluck('column_name')
            ->all();

        return array_values(array_map(static fn ($name): string => (string) $name, $rows));
    }

    /** @return list<string> */
    private static function primaryKey(string $connection, string $table): array
    {
        $rows = DB::connection($connection)
            ->table('information_schema.statistics')
            ->where('table_schema', self::database($connection))
            ->where('table_name', $table)
            ->where('index_name', 'PRIMARY')
            ->orderBy('seq_in_index')
            ->select('column_name as column_name')
            ->pluck('column_name')
            ->all();

        return array_values(array_map(static fn ($name): string => (string) $name, $rows));
    }

    private static function database(string $connection): string
    {
        return (string) DB::connection($connection)->getDatabaseName();
    }
}
