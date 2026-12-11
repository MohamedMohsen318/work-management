<?php

declare(strict_types=1);

namespace Tests\Unit\Qa;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\EnvironmentGuard;

/** The guard that protects every other test: it must refuse in each broken case and accept the real setup. */
class EnvironmentGuardTest extends TestCase
{
    private function app(string $environment, ?string $database, string $connection = 'mysql'): Application
    {
        $app = new Application(sys_get_temp_dir());
        $app->instance('env', $environment);
        $app->instance('config', new Repository([
            'database' => [
                'default' => $connection,
                'connections' => [$connection => ['driver' => 'mysql', 'database' => $database, 'password' => 'S3cret-pass']],
            ],
        ]));

        return $app;
    }

    public function test_the_real_test_setup_is_accepted(): void
    {
        EnvironmentGuard::assertSafe($this->app('testing', 'mohsen_test'));

        $this->assertSame([], EnvironmentGuard::violations('testing', 'mohsen_test'));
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
        $this->assertCount($expectedViolations, EnvironmentGuard::violations($environment, $database));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Refusing to run the tests');

        EnvironmentGuard::assertSafe($this->app($environment, $database));
    }

    public function test_the_message_names_the_rule_but_never_leaks_connection_details(): void
    {
        try {
            EnvironmentGuard::assertSafe($this->app('production', 'live_customer_db'));
            $this->fail('The guard should have refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('APP_ENV must be "testing"', $e->getMessage());
            $this->assertStringContainsString('"mohsen_test"', $e->getMessage());
            $this->assertStringNotContainsString('live_customer_db', $e->getMessage());
            $this->assertStringNotContainsString('S3cret-pass', $e->getMessage());
            $this->assertStringContainsString('Nothing was migrated or deleted', $e->getMessage());
        }
    }

    public function test_the_guard_reads_the_default_connection_not_a_hard_coded_one(): void
    {
        $app = $this->app('testing', 'WorkMangment', 'other');

        $this->expectException(RuntimeException::class);

        EnvironmentGuard::assertSafe($app);
    }
}
