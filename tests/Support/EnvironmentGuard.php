<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;

/**
 * Stops the test run before anything can migrate, wipe, queue, cache or mail on something that is not the test setup.
 * Every rule is mandatory:
 *
 *  - APP_ENV is "testing";
 *  - EVERY configured database connection (not only the default) points at "mohsen_test" and sets no URL (a URL
 *    would override the database name, so the configured name would prove nothing);
 *  - the default queue connection is sync or null (a database or redis queue would write jobs somewhere real);
 *  - the default cache store is array or null (a database or redis cache would write somewhere real);
 *  - the session driver is array or null;
 *  - the default mailer is array or log (smtp, ses... would send real mail).
 *
 * The message names the rule that failed (and, for a connection, its configuration name), never a host, a user, a
 * password or a database name.
 */
final class EnvironmentGuard
{
    public const REQUIRED_ENV = 'testing';

    public const REQUIRED_DATABASE = 'mohsen_test';

    /** @var list<string> */
    public const SAFE_QUEUE_DRIVERS = ['sync', 'null'];

    /** @var list<string> */
    public const SAFE_CACHE_DRIVERS = ['array', 'null'];

    /** @var list<string> */
    public const SAFE_SESSION_DRIVERS = ['array', 'null'];

    /** @var list<string> */
    public const SAFE_MAIL_TRANSPORTS = ['array', 'log'];

    /**
     * What the guard looks at, read from the configuration. Kept apart from the rules so the rules can be tested
     * with plain arrays.
     *
     * @return array{
     *     environment: string,
     *     default_connection: string,
     *     connections: array<string, array{database: ?string, url: bool}>,
     *     queue: ?string,
     *     cache: ?string,
     *     session: ?string,
     *     mail: ?string
     * }
     */
    public static function inspect(Application $app): array
    {
        /** @var Repository $config */
        $config = $app->make('config');

        $connections = [];

        foreach ((array) $config->get('database.connections', []) as $name => $settings) {
            $settings = (array) $settings;
            $database = $settings['database'] ?? null;
            $url = $settings['url'] ?? null;

            $connections[(string) $name] = [
                'database' => is_string($database) ? $database : null,
                'url' => is_string($url) && $url !== '',
            ];
        }

        $queue = (string) $config->get('queue.default');
        $store = (string) $config->get('cache.default');
        $mailer = (string) $config->get('mail.default');

        return [
            'environment' => $app->environment(),
            'default_connection' => (string) $config->get('database.default'),
            'connections' => $connections,
            'queue' => self::text($config->get("queue.connections.{$queue}.driver")),
            'cache' => self::text($config->get("cache.stores.{$store}.driver")),
            'session' => self::text($config->get('session.driver')),
            'mail' => self::text($config->get("mail.mailers.{$mailer}.transport")),
        ];
    }

    /**
     * @param  array{environment: string, default_connection: string, connections: array<string, array{database: ?string, url: bool}>, queue: ?string, cache: ?string, session: ?string, mail: ?string}  $facts
     * @return list<string> the rules that are broken (empty = safe)
     */
    public static function violations(array $facts): array
    {
        $broken = [];

        if ($facts['environment'] !== self::REQUIRED_ENV) {
            $broken[] = 'APP_ENV must be "'.self::REQUIRED_ENV.'"';
        }

        $default = $facts['default_connection'];

        if (! array_key_exists($default, $facts['connections'])) {
            $broken[] = 'the default database connection must be one of the configured connections';
        }

        $urls = [];

        foreach ($facts['connections'] as $name => $connection) {
            if ($connection['database'] !== self::REQUIRED_DATABASE) {
                $broken[] = $name === $default
                    ? 'the default database must be "'.self::REQUIRED_DATABASE.'"'
                    : 'the database connection ['.$name.'] must point at "'.self::REQUIRED_DATABASE.'"';
            }

            if ($connection['url']) {
                $urls[] = $name;
            }
        }

        if ($urls !== []) {
            $broken[] = 'no database connection may set a URL, which overrides its database name (found on ['.implode(', ', $urls).'])';
        }

        foreach ([
            'queue connection' => [$facts['queue'], self::SAFE_QUEUE_DRIVERS],
            'cache store' => [$facts['cache'], self::SAFE_CACHE_DRIVERS],
            'session driver' => [$facts['session'], self::SAFE_SESSION_DRIVERS],
            'mailer' => [$facts['mail'], self::SAFE_MAIL_TRANSPORTS],
        ] as $surface => [$actual, $allowed]) {
            if (! in_array($actual, $allowed, true)) {
                $broken[] = 'the default '.$surface.' must use '.implode(' or ', $allowed).' ('.($actual === null ? 'it is not configured' : 'it uses '.$actual).')';
            }
        }

        return $broken;
    }

    public static function assertSafe(Application $app): void
    {
        $broken = self::violations(self::inspect($app));

        if ($broken !== []) {
            throw new \RuntimeException(
                'Refusing to run the tests: '.implode('; ', $broken).'. '
                .'Nothing was migrated or deleted. Run them with: php vendor\bin\phpunit',
            );
        }
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
