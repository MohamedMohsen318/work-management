<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SchemaDigest;
use Tests\Support\ScratchDatabase;
use Tests\TestCase;

/**
 * The migration round trip of architecture document 10.4: every migration up, down and up again on a scratch MySQL
 * database, with a row digest and a schema digest at each step. It edits no migration and proves the ones that exist
 * can be reversed, which is what MIG-01 asks for.
 *
 * Five things per phase, in the document's order: migrate from empty and snapshot, run the rollback, compare with the
 * pre-phase snapshot, migrate again and compare with the post-phase snapshot, then run the phase's targeted tests.
 * Phase 0 has no data migration, so the fifth step is the suite itself and the fourth is the one that proves the
 * second run is the same as the first. The fixture set named in 10.4 belongs to the phase that migrates data (1).
 *
 * The scratch database is created and dropped by this test. The test database is never touched: ScratchDatabase
 * refuses any name that is not a scratch one.
 */
final class MigrationRoundTripTest extends TestCase
{
    /**
     * The migrations table's id is an auto-increment counter, not content: after migrate:reset the counter keeps
     * going, so ids 1..14 become 15..28 and a raw digest would call two identical runs different. The migration
     * name and its batch are the content, so only the counter is excluded.
     */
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

    /**
     * The digest has to be able to tell two databases apart, or the comparison above proves nothing. The long values
     * are the point: a group_concat digest stops at 1024 bytes and would call these two rows equal.
     */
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
