<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use RuntimeException;

/**
 * Stops the test run before anything can migrate or wipe a database that is not the dedicated test one.
 * Two rules, both mandatory: APP_ENV is "testing" and the default connection points at "mohsen_test".
 * The message names the rule that failed, never a host, a user or a password.
 */
final class EnvironmentGuard
{
    public const REQUIRED_ENV = 'testing';

    public const REQUIRED_DATABASE = 'mohsen_test';

    /** @return list<string> the rules that are broken (empty = safe) */
    public static function violations(?string $environment, ?string $database): array
    {
        $broken = [];

        if ($environment !== self::REQUIRED_ENV) {
            $broken[] = 'APP_ENV must be "'.self::REQUIRED_ENV.'"';
        }

        if ($database !== self::REQUIRED_DATABASE) {
            $broken[] = 'the default database must be "'.self::REQUIRED_DATABASE.'"';
        }

        return $broken;
    }

    public static function assertSafe(Application $app): void
    {
        /** @var \Illuminate\Contracts\Config\Repository $config */
        $config = $app->make('config');

        $connection = (string) $config->get('database.default');
        $database = $config->get("database.connections.{$connection}.database");

        $broken = self::violations($app->environment(), is_string($database) ? $database : null);

        if ($broken !== []) {
            throw new RuntimeException(
                'Refusing to run the tests: '.implode(' and ', $broken).'. '
                .'Nothing was migrated or deleted. Run them with: php vendor\bin\phpunit',
            );
        }
    }
}
