<?php

declare(strict_types=1);

namespace Tests\Unit\Qa;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\EnvironmentGuard;

/** The guard that protects every other test: it must refuse in each broken case and accept the real setup. */
class EnvironmentGuardTest extends TestCase
{
    /**
     * An application whose configuration is the real test setup, with any part replaced.
     *
     * @param  array<string, array<string, mixed>|string|null>  $override  a dotted config key => value
     * @param  array<string, array<string, mixed>>  $connections  extra database connections by name
     */
    private function app(string $environment = 'testing', ?string $database = 'mohsen_test', string $connection = 'mysql', array $override = [], array $connections = []): Application
    {
        $config = [
            'database' => [
                'default' => $connection,
                'connections' => [$connection => ['driver' => 'mysql', 'database' => $database, 'password' => 'S3cret-pass']] + $connections,
            ],
            'queue' => ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync'], 'database' => ['driver' => 'database'], 'redis' => ['driver' => 'redis']]],
            'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array'], 'database' => ['driver' => 'database'], 'redis' => ['driver' => 'redis']]],
            'session' => ['driver' => 'array'],
            'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array'], 'log' => ['transport' => 'log'], 'smtp' => ['transport' => 'smtp', 'host' => 'smtp.live.example']]],
        ];

        $repository = new Repository($config);

        foreach ($override as $key => $value) {
            $repository->set($key, $value);
        }

        $app = new Application(sys_get_temp_dir());
        $app->instance('env', $environment);
        $app->instance('config', $repository);

        return $app;
    }

    private function refusal(Application $app): string
    {
        try {
            EnvironmentGuard::assertSafe($app);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        $this->fail('The guard should have refused.');
    }

    public function test_the_real_test_setup_is_accepted(): void
    {
        EnvironmentGuard::assertSafe($this->app());

        $this->assertSame([], EnvironmentGuard::violations(EnvironmentGuard::inspect($this->app())));
    }

    /** @return array<string, array{0: string, 1: ?string, 2: int}> */
    public static function brokenSetups(): array
    {
        return [
            'production env, test database' => ['production', 'mohsen_test', 1],
            'local env, test database' => ['local', 'mohsen_test', 1],
            'empty env' => ['', 'mohsen_test', 1],
            'testing env, the main database' => ['testing', 'WorkMangment', 1],
            'testing env, a look-alike name' => ['testing', 'mohsen_test_backup', 1],
            'testing env, different case' => ['testing', 'Mohsen_Test', 1],
            'testing env, no database name' => ['testing', null, 1],
            'testing env, in-memory database' => ['testing', ':memory:', 1],
            'both wrong' => ['production', 'WorkMangment', 2],
        ];
    }

    #[DataProvider('brokenSetups')]
    public function test_every_broken_setup_is_refused(string $environment, ?string $database, int $expectedViolations): void
    {
        $app = $this->app($environment, $database);

        $this->assertCount($expectedViolations, EnvironmentGuard::violations(EnvironmentGuard::inspect($app)));
        $this->assertStringContainsString('Refusing to run the tests', $this->refusal($app));
    }

    public function test_the_message_names_the_rule_but_never_leaks_connection_details(): void
    {
        $message = $this->refusal($this->app('production', 'live_customer_db'));

        $this->assertStringContainsString('APP_ENV must be "testing"', $message);
        $this->assertStringContainsString('"mohsen_test"', $message);
        $this->assertStringNotContainsString('live_customer_db', $message);
        $this->assertStringNotContainsString('S3cret-pass', $message);
        $this->assertStringContainsString('Nothing was migrated or deleted', $message);
    }

    public function test_the_guard_reads_the_default_connection_not_a_hard_coded_one(): void
    {
        $this->refusal($this->app('testing', 'WorkMangment', 'other'));
        $this->addToAssertionCount(1);
    }

    public function test_a_default_connection_that_is_not_configured_is_refused(): void
    {
        $app = $this->app(override: ['database.default' => 'ghost']);

        $this->assertStringContainsString('must be one of the configured connections', $this->refusal($app));
    }

    // -------------------------------------------------- every connection, not only the default

    public function test_a_second_connection_on_another_database_is_refused_by_name_without_leaking(): void
    {
        $app = $this->app(connections: ['analytics' => ['driver' => 'mysql', 'database' => 'live_analytics', 'password' => 'Other-S3cret']]);

        $message = $this->refusal($app);

        $this->assertStringContainsString('[analytics]', $message);
        $this->assertStringContainsString('"mohsen_test"', $message);
        $this->assertStringNotContainsString('live_analytics', $message);
        $this->assertStringNotContainsString('Other-S3cret', $message);
        $this->assertStringNotContainsString('S3cret-pass', $message);
    }

    public function test_several_connections_that_all_use_the_test_database_are_accepted(): void
    {
        $same = ['driver' => 'mysql', 'database' => 'mohsen_test'];

        EnvironmentGuard::assertSafe($this->app(connections: ['mariadb' => $same, 'pgsql' => ['driver' => 'pgsql', 'database' => 'mohsen_test']]));

        $this->assertSame([], EnvironmentGuard::violations(EnvironmentGuard::inspect($this->app(connections: ['mariadb' => $same]))));
    }

    public function test_a_connection_url_is_refused_because_it_overrides_the_database_name(): void
    {
        $app = $this->app(connections: ['mariadb' => ['driver' => 'mariadb', 'database' => 'mohsen_test', 'url' => 'mysql://user:Url-S3cret@live-host/live_db']]);

        $message = $this->refusal($app);

        $this->assertStringContainsString('may set a URL', $message);
        $this->assertStringContainsString('[mariadb]', $message);
        $this->assertStringNotContainsString('Url-S3cret', $message);
        $this->assertStringNotContainsString('live-host', $message);
        $this->assertStringNotContainsString('live_db', $message);
    }

    // ------------------------------------------------------ queue, cache, session, mail

    /** @return array<string, array{0: string, 1: string, 2: string}> config key, bad value, the words the message must contain */
    public static function unsafeSurfaces(): array
    {
        return [
            'queue on the database' => ['queue.default', 'database', 'queue connection'],
            'queue on redis' => ['queue.default', 'redis', 'queue connection'],
            'cache on the database' => ['cache.default', 'database', 'cache store'],
            'cache on redis' => ['cache.default', 'redis', 'cache store'],
            'session on the database' => ['session.driver', 'database', 'session driver'],
            'session on files' => ['session.driver', 'file', 'session driver'],
            'session on redis' => ['session.driver', 'redis', 'session driver'],
            'mail through smtp' => ['mail.default', 'smtp', 'mailer'],
        ];
    }

    #[DataProvider('unsafeSurfaces')]
    public function test_an_unsafe_queue_cache_session_or_mailer_is_refused(string $key, string $value, string $words): void
    {
        $app = $this->app(override: [$key => $value]);

        $violations = EnvironmentGuard::violations(EnvironmentGuard::inspect($app));

        $this->assertCount(1, $violations);
        $this->assertStringContainsString($words, $violations[0]);
        $this->assertStringContainsString($value === 'smtp' ? 'it uses smtp' : "it uses {$value}", $violations[0]);
        $this->assertStringNotContainsString('smtp.live.example', $this->refusal($app));
    }

    public function test_the_safe_drivers_are_accepted(): void
    {
        foreach ([['queue.default', 'sync'], ['cache.default', 'array'], ['session.driver', 'array'], ['mail.default', 'array'], ['mail.default', 'log']] as [$key, $value]) {
            $this->assertSame([], EnvironmentGuard::violations(EnvironmentGuard::inspect($this->app(override: [$key => $value]))), "{$key} = {$value}");
        }
    }

    public function test_a_surface_that_is_not_configured_is_refused(): void
    {
        $app = $this->app(override: ['queue.default' => 'missing', 'mail.default' => 'missing']);

        $violations = EnvironmentGuard::violations(EnvironmentGuard::inspect($app));

        $this->assertCount(2, $violations);
        $this->assertStringContainsString('it is not configured', $violations[0]);
        $this->assertStringContainsString('it is not configured', $violations[1]);
    }

    public function test_every_broken_rule_is_named_in_one_message(): void
    {
        $message = $this->refusal($this->app('production', 'live_customer_db', override: [
            'queue.default' => 'redis', 'cache.default' => 'redis', 'session.driver' => 'database', 'mail.default' => 'smtp',
        ]));

        foreach (['APP_ENV must be', 'the default database must be', 'queue connection', 'cache store', 'session driver', 'mailer'] as $rule) {
            $this->assertStringContainsString($rule, $message);
        }
    }
}
