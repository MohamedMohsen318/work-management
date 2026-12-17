<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Throwaway MySQL databases for the tests that must create and drop schema: the migration round trip (10.4) and the
 * backup drill (8.4). Every name is built here and checked against the test database, and the server connection is
 * derived from the configured one, so a test cannot point these helpers at a real database by accident.
 *
 * The EnvironmentGuard allows exactly one database (mohsen_test) and runs before this class is used; the connections
 * here are added afterwards, for one test, and the database is dropped in the same test.
 */
final class ScratchDatabase
{
    /** Every scratch database starts with this; assertSafeName() accepts nothing else. */
    public const PREFIX = 'mohsen_scratch_';

    public const ROUNDTRIP = self::PREFIX.'roundtrip';

    public const BACKUP_SOURCE = self::PREFIX.'backup_source';

    public const BACKUP_RESTORE = self::PREFIX.'backup_restore';

    private const SERVER = 'scratch_server';

    /** Refuses a name this class would not create itself, above all the test database. */
    public static function assertSafeName(string $database): void
    {
        if (preg_match('/^'.preg_quote(self::PREFIX, '/').'[a-z0-9_]+$/', $database) !== 1) {
            throw new RuntimeException('Refusing to touch ['.$database.']: a scratch database starts with '.self::PREFIX.'.');
        }

        if ($database === (string) config('database.connections.mysql.database')) {
            throw new RuntimeException('Refusing to touch ['.$database.']: it is the test database.');
        }
    }

    /** Registers a connection on the configured server that points at $database, and returns its name. */
    public static function connect(string $database, string $name = 'scratch'): string
    {
        self::assertSafeName($database);

        config(['database.connections.'.$name => self::settings($database)]);
        DB::purge($name);

        return $name;
    }

    /** Creates $database empty (dropping it first) with the charset and collation of the application. */
    public static function create(string $database): void
    {
        self::assertSafeName($database);
        self::drop($database);

        $charset = (string) config('database.connections.mysql.charset', 'utf8mb4');
        $collation = (string) config('database.connections.mysql.collation', 'utf8mb4_unicode_ci');

        DB::connection(self::server())->statement("CREATE DATABASE `{$database}` CHARACTER SET {$charset} COLLATE {$collation}");
    }

    /** Drops $database if it exists. The name is checked first, so this can never reach a real database. */
    public static function drop(string $database): void
    {
        self::assertSafeName($database);

        DB::connection(self::server())->statement("DROP DATABASE IF EXISTS `{$database}`");
    }

    /**
     * Runs an artisan command and returns its exit code and output, so the test asserts on both: a migration that fails
     * has to say why, not only that it failed.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{code: int, output: string}
     */
    public static function artisan(string $command, array $parameters = []): array
    {
        $code = Artisan::call($command, $parameters);

        return ['code' => $code, 'output' => Artisan::output()];
    }

    /** A connection to the server with no database selected: CREATE and DROP DATABASE need one. */
    private static function server(): string
    {
        config(['database.connections.'.self::SERVER => self::settings(null)]);
        DB::purge(self::SERVER);

        return self::SERVER;
    }

    /** @return array<string, mixed> the configured connection with another database name and no URL */
    private static function settings(?string $database): array
    {
        $settings = (array) config('database.connections.mysql');
        $settings['database'] = $database;
        $settings['url'] = null; // a URL would override the database name

        return $settings;
    }
}
