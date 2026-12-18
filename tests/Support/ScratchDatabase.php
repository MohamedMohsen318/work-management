<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ScratchDatabase
{
    public const PREFIX = 'mohsen_scratch_';

    public const ROUNDTRIP = self::PREFIX.'roundtrip';

    public const BACKUP_SOURCE = self::PREFIX.'backup_source';

    public const BACKUP_RESTORE = self::PREFIX.'backup_restore';

    private const SERVER = 'scratch_server';

    public static function assertSafeName(string $database): void
    {
        if (preg_match('/^'.preg_quote(self::PREFIX, '/').'[a-z0-9_]+$/', $database) !== 1) {
            throw new RuntimeException('Refusing to touch ['.$database.']: a scratch database starts with '.self::PREFIX.'.');
        }

        if ($database === (string) config('database.connections.mysql.database')) {
            throw new RuntimeException('Refusing to touch ['.$database.']: it is the test database.');
        }
    }

    public static function connect(string $database, string $name = 'scratch'): string
    {
        self::assertSafeName($database);

        config(['database.connections.'.$name => self::settings($database)]);
        DB::purge($name);

        return $name;
    }

    public static function create(string $database): void
    {
        self::assertSafeName($database);
        self::drop($database);

        $charset = (string) config('database.connections.mysql.charset', 'utf8mb4');
        $collation = (string) config('database.connections.mysql.collation', 'utf8mb4_unicode_ci');

        DB::connection(self::server())->statement("CREATE DATABASE `{$database}` CHARACTER SET {$charset} COLLATE {$collation}");
    }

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
        $settings['url'] = null;

        return $settings;
    }
}
