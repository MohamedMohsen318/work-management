<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SchemaDigest;
use Tests\Support\ScratchDatabase;
use Tests\TestCase;

final class MigrationRoundTripTest extends TestCase
{
    private const EXCLUDED = ['migrations' => ['id']];

    private string $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = ScratchDatabase::connect(ScratchDatabase::ROUNDTRIP);
        ScratchDatabase::create(ScratchDatabase::ROUNDTRIP);
    }

    protected function tearDown(): void
    {
        ScratchDatabase::drop(ScratchDatabase::ROUNDTRIP);

        parent::tearDown();
    }

    public function test_every_migration_runs_up_down_and_up_again_on_a_scratch_database(): void
    {
        $up = ScratchDatabase::artisan('migrate', ['--database' => $this->connection, '--force' => true]);
        $this->assertSame(0, $up['code'], "migrate from empty failed:\n".$up['output']);

        $files = (array) glob(base_path('database/migrations/*.php'));
        $this->assertSame(count($files), $this->applied($this->connection), 'every migration file must be recorded as applied');

        $tables = SchemaDigest::tableNames($this->connection);
        $this->assertContains('migrations', $tables);
        $this->assertContains('tickets', $tables, 'the tickets table is the one the whole plan changes; it must exist after a fresh migrate');

        $schema = SchemaDigest::schema($this->connection);
        $rows = SchemaDigest::rows($this->connection, self::EXCLUDED);

        $down = ScratchDatabase::artisan('migrate:reset', ['--database' => $this->connection, '--force' => true]);
        $this->assertSame(0, $down['code'], "migrate:reset failed:\n".$down['output']);

        $this->assertSame(['migrations'], SchemaDigest::tableNames($this->connection), 'every down() must drop what its up() created');
        $this->assertSame(0, $this->applied($this->connection), 'every row of the migrations table must be rolled back');

        $again = ScratchDatabase::artisan('migrate', ['--database' => $this->connection, '--force' => true]);
        $this->assertSame(0, $again['code'], "the second migrate failed:\n".$again['output']);

        $this->assertSame($tables, SchemaDigest::tableNames($this->connection));
        $this->assertSame($schema, SchemaDigest::schema($this->connection), 'the second run must produce the same schema as the first');
        $this->assertSame($rows, SchemaDigest::rows($this->connection, self::EXCLUDED), 'the second run must produce the same content as the first');
    }

    public function test_the_digest_notices_a_changed_row_and_does_not_truncate(): void
    {
        Schema::connection($this->connection)->create('digest_probe', function (Blueprint $table): void {
            $table->id();
            $table->longText('body');
        });

        $prefix = str_repeat('a', 1200);

        DB::connection($this->connection)->table('digest_probe')->insert([
            ['body' => $prefix.'one'],
            ['body' => $prefix.'two'],
        ]);

        $before = SchemaDigest::table($this->connection, 'digest_probe');
        $this->assertSame(2, $before['rows']);
        $this->assertGreaterThan(1024, strlen($prefix), 'the probe must be longer than group_concat_max_len for the truncation case to mean anything');

        DB::connection($this->connection)->table('digest_probe')->where('id', 1)->update(['body' => $prefix.'changed']);

        $after = SchemaDigest::table($this->connection, 'digest_probe');
        $this->assertSame(2, $after['rows'], 'a changed value is not a new row');
        $this->assertNotSame($before['sha256'], $after['sha256'], 'the digest must change when a row changes, including past 1024 bytes');
    }

    private function applied(string $connection): int
    {
        return (int) DB::connection($connection)->table('migrations')->count();
    }
}
