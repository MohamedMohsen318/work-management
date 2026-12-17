<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Tests\Support\ScratchDatabase;
use Tests\TestCase;

/**
 * The acceptance test 8.5 asks of M-4, in two parts.
 *
 * Part 1: up() revokes every existing link, records it with a system actor, and leaves no column a plaintext could be
 * written into. Part 2: down() returns the schema and leaves share_token empty for every row, so no link works
 * afterwards. The register entry in 8.1 is repeated in the migration itself.
 */
final class IrreversibleMigrationTest extends TestCase
{
    private const M4 = 'database/migrations/2026_12_17_000004_add_share_token_hash_to_tickets.php';

    private const DATABASE = ScratchDatabase::PREFIX.'share_token';

    private string $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = ScratchDatabase::connect(self::DATABASE);
        ScratchDatabase::create(self::DATABASE);

        $result = ScratchDatabase::artisan('migrate', ['--database' => $this->connection, '--force' => true]);
        $this->assertSame(0, $result['code'], $result['output']);
    }

    protected function tearDown(): void
    {
        ScratchDatabase::drop(self::DATABASE);

        parent::tearDown();
    }

    /** Back to the pre-M-4 schema, with one ticket holding a plaintext token, as a real database would look. */
    private function rewindAndSeedALink(): int
    {
        $down = ScratchDatabase::artisan('migrate:rollback', ['--database' => $this->connection, '--force' => true, '--step' => 4]);
        $this->assertSame(0, $down['code'], $down['output']);

        $db = DB::connection($this->connection);
        $this->assertTrue($db->getSchemaBuilder()->hasColumn('tickets', 'share_token'), 'the rollback brings the plaintext column back');

        $now = now()->toDateTimeString();
        $team = (int) $db->table('teams')->insertGetId(['name' => 'Platform', 'slug' => 'platform', 'kind' => 'technical', 'created_at' => $now, 'updated_at' => $now]);
        $user = (int) $db->table('users')->insertGetId([
            'name' => 'Share User', 'username' => 'share.user', 'email' => 'share@example.test', 'password' => 'x',
            'role' => 'technical_team_member', 'team_id' => $team, 'locale' => 'en', 'created_at' => $now, 'updated_at' => $now,
        ]);

        return (int) $db->table('tickets')->insertGetId([
            'reference' => 'TKT-9001', 'title' => 'Link holder', 'description' => 'x', 'team_id' => $team, 'category' => 'bug',
            'priority' => 'medium', 'status' => 'open', 'needs_tech' => false, 'created_by' => $user,
            'share_token' => str_repeat('a', 48), 'share_expires_at' => now()->addYear()->toDateTimeString(),
            'share_locale' => 'ar', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_up_revokes_every_existing_link_and_leaves_no_plaintext_column(): void
    {
        $ticket = $this->rewindAndSeedALink();

        $up = ScratchDatabase::artisan('migrate', ['--database' => $this->connection, '--force' => true]);
        $this->assertSame(0, $up['code'], $up['output']);

        $db = DB::connection($this->connection);
        $schema = $db->getSchemaBuilder();

        $this->assertFalse($schema->hasColumn('tickets', 'share_token'), 'the plaintext column is gone');
        $this->assertTrue($schema->hasColumn('tickets', 'share_token_hash'));
        $this->assertTrue($schema->hasColumn('tickets', 'share_token_hint'));

        $row = $db->table('tickets')->where('id', $ticket)->first();
        $this->assertNull($row->share_expires_at, 'a revoked link keeps no end date');
        $this->assertNull($row->share_locale);
        $this->assertNull($row->share_token_hash, 'nothing is carried over by hashing');

        // M-4 writes its row into activity_logs, and M-6 carries it into ticket_activities before M-7 drops the old
        // table, so the row a reader can still see is the one in ticket_activities.
        $activity = $db->table('ticket_activities')->where('ticket_id', $ticket)->where('action', 'share_revoked')->get();
        $this->assertCount(1, $activity);
        $this->assertNull($activity->first()->actor_id, 'a system actor');
        $this->assertSame('deploy', json_decode((string) $activity->first()->meta, true)['reason']);
    }

    public function test_down_returns_the_schema_and_leaves_every_link_dead(): void
    {
        $ticket = $this->rewindAndSeedALink();

        $up = ScratchDatabase::artisan('migrate', ['--database' => $this->connection, '--force' => true]);
        $this->assertSame(0, $up['code'], $up['output']);

        $down = ScratchDatabase::artisan('migrate:rollback', ['--database' => $this->connection, '--force' => true, '--step' => 4]);
        $this->assertSame(0, $down['code'], $down['output']);

        $db = DB::connection($this->connection);
        $schema = $db->getSchemaBuilder();

        $this->assertTrue($schema->hasColumn('tickets', 'share_token'), 'the schema is back');
        $this->assertFalse($schema->hasColumn('tickets', 'share_token_hash'));
        $this->assertFalse($schema->hasColumn('tickets', 'share_token_hint'));

        $this->assertSame(0, $db->table('tickets')->whereNotNull('share_token')->count(), 'every row is empty: no token comes back');
        $this->assertSame(1, $db->table('tickets')->count(), 'and the ticket itself is still there');
        $this->assertNull($db->table('tickets')->where('id', $ticket)->value('share_token'));
    }

    public function test_the_migration_declares_itself_irreversible(): void
    {
        $source = (string) file_get_contents(base_path(self::M4));

        $this->assertStringContainsString('IRREVERSIBLE', $source, 'the class comment repeats the register entry (8.5, item 1)');
        $this->assertStringContainsString('cannot return the data', $source, 'down() says what it cannot do (8.5, item 4)');
    }
}
