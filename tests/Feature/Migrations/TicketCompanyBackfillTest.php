<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchemaDigest;
use Tests\Support\ScratchDatabase;
use Tests\TestCase;

/**
 * M-1 and M-2 on a scratch MySQL database, with the fixture set document 10.4 asks for: two spellings of one company,
 * a company renamed after the migration, a reclassified person, a ticket with no customer and a whitespace-only one.
 *
 * The sequence is the document's: migrate, seed, snapshot; roll back the phase; compare row by row and byte for byte;
 * migrate again and compare with the post-phase snapshot. Nothing here edits a migration.
 */
final class TicketCompanyBackfillTest extends TestCase
{
    private const M1 = 'database/migrations/2026_12_17_000001_create_companies_and_ticket_company_columns.php';

    private const M2 = 'database/migrations/2026_12_17_000002_backfill_companies_from_ticket_customer.php';

    private string $connection;

    private ?string $decisionsFile = null;

    private string|false $previousDecisions = false;

    /** @var array<int, string|null> ticket id => the exact customer text it started with */
    private array $original = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = ScratchDatabase::connect(ScratchDatabase::PREFIX.'company_roundtrip');
        ScratchDatabase::create(ScratchDatabase::PREFIX.'company_roundtrip');

        $this->previousDecisions = getenv('PHASE1_CUSTOMER_DECISIONS');
        $this->decisionsFile = tempnam(sys_get_temp_dir(), 'phase1_') ?: throw new \RuntimeException('Could not create classification fixture.');
        file_put_contents($this->decisionsFile, json_encode([hash('sha256', 'Ahmed Ali') => 'person'], JSON_THROW_ON_ERROR));
        putenv('PHASE1_CUSTOMER_DECISIONS='.$this->decisionsFile);
        $this->migrate();
        $this->rollbackPhase(); // back to the pre-phase schema, where tickets.customer still exists
        $this->seedTickets();
    }

    protected function tearDown(): void
    {
        ScratchDatabase::drop(ScratchDatabase::PREFIX.'company_roundtrip');

        putenv($this->previousDecisions === false ? 'PHASE1_CUSTOMER_DECISIONS' : 'PHASE1_CUSTOMER_DECISIONS='.$this->previousDecisions);
        if ($this->decisionsFile !== null) {
            unlink($this->decisionsFile);
        }

        parent::tearDown();
    }

    private function migrate(): void
    {
        $result = ScratchDatabase::artisan('migrate', ['--database' => $this->connection, '--force' => true]);

        $this->assertSame(0, $result['code'], "migrate failed:\n".$result['output']);
    }

    private function rollbackPhase(): void
    {
        // M-3 (five roles and team kinds) and M-4 (the share token hash) sit on top of the pair, so undoing the pair
        // is nine steps: M-1 and M-2 sit under M-3, M-4, M-5, M-6, M-7, M-8 and M-9.
        $result = ScratchDatabase::artisan('migrate:rollback', ['--database' => $this->connection, '--force' => true, '--step' => 9]);

        $this->assertSame(0, $result['code'], "migrate:rollback --step=9 failed:\n".$result['output']);
    }

    private function db(): ConnectionInterface
    {
        return DB::connection($this->connection);
    }

    /** @return array{0: int, 1: int} the team id and the user id */
    private function seedTickets(): array
    {
        $now = now()->toDateTimeString();

        $teamId = (int) $this->db()->table('teams')->insertGetId(['name' => 'Platform Engineering', 'slug' => 'platform', 'created_at' => $now, 'updated_at' => $now]);
        $userId = (int) $this->db()->table('users')->insertGetId([
            'name' => 'Seed User', 'username' => 'seed.user', 'email' => 'seed@example.test', 'password' => 'x',
            'role' => 'technical_team_member', 'team_id' => $teamId, 'locale' => 'en', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->original = [
            1 => 'Acme Co.',
            2 => 'ACME CO',
            3 => 'Ahmed Ali',
            4 => null,
            5 => '   ',
            6 => 'Initech Holdings',
            7 => 'Acme Co.',
        ];

        $id = 0;

        foreach ($this->original as $customer) {
            $id++;

            $this->db()->table('tickets')->insert([
                'id' => $id,
                'reference' => 'TKT-'.(1000 + $id),
                'title' => 'Fixture ticket '.$id,
                'description' => 'Fixture',
                'team_id' => $teamId,
                'category' => 'bug',
                'priority' => 'medium',
                'status' => 'open',
                'needs_tech' => false,
                'created_by' => $userId,
                'customer' => $customer,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return [$teamId, $userId];
    }

    /** @return array{rows: list<array{0: int, 1: string|null}>, sha256: string} */
    private function customerSnapshot(): array
    {
        $rows = [];
        $hash = hash_init('sha256');

        foreach ($this->db()->table('tickets')->orderBy('id')->get(['id', 'customer']) as $row) {
            $rows[] = [(int) $row->id, $row->customer];
            hash_update($hash, $row->id."\x1f".($row->customer === null ? "\x00null" : $row->customer)."\x1e");
        }

        return ['rows' => $rows, 'sha256' => hash_final($hash)];
    }

    public function test_the_backfill_maps_merges_reclassifies_and_empties_then_restores_every_string_byte_for_byte(): void
    {
        // ---- before the phase
        $this->freezeTime();
        $beforeSchema = SchemaDigest::schema($this->connection);
        $beforeTickets = SchemaDigest::table($this->connection, 'tickets');
        $before = $this->customerSnapshot();
        $this->assertSame([1 => 'Acme Co.', 2 => 'ACME CO', 3 => 'Ahmed Ali', 4 => null, 5 => '   ', 6 => 'Initech Holdings', 7 => 'Acme Co.'], array_column($before['rows'], 1, 0));

        // ---- up
        $this->migrate();

        $this->assertFalse($this->db()->getSchemaBuilder()->hasColumn('tickets', 'customer'), 'M-2 drops tickets.customer');

        $ledger = $this->db()->table('ticket_customer_legacy')->orderBy('ticket_id')->get();
        $this->assertCount(7, $ledger, 'the ledger holds a row for every ticket, including the empty ones');

        $outcomes = $ledger->pluck('outcome', 'ticket_id')->all();
        $this->assertSame([1 => 'mapped', 2 => 'merged', 3 => 'reclassified', 4 => 'empty', 5 => 'empty', 6 => 'mapped', 7 => 'merged'], $outcomes);

        // two spellings of one company are one row; the person is not a company; the whitespace-only text is nothing
        $this->assertSame(2, $this->db()->table('companies')->count(), 'Acme Co and Initech Holdings, and nothing else');

        $acme = (int) $this->db()->table('companies')->where('name', 'Acme Co')->value('id');
        $initech = (int) $this->db()->table('companies')->where('name', 'Initech Holdings')->value('id');

        $companies = $this->db()->table('tickets')->orderBy('id')->pluck('company_id', 'id')->all();
        $this->assertSame([1 => $acme, 2 => $acme, 3 => null, 4 => null, 5 => null, 6 => $initech, 7 => $acme], array_map(fn ($v) => $v === null ? null : (int) $v, $companies));

        // the reclassified person moved to reporter_name, and only that one
        $reporters = $this->db()->table('tickets')->orderBy('id')->pluck('reporter_name', 'id')->all();
        $this->assertSame([1 => null, 2 => null, 3 => 'Ahmed Ali', 4 => null, 5 => null, 6 => null, 7 => null], $reporters);

        // the generated kind column agrees with company_id, because it is company_id
        $kinds = $this->db()->table('tickets')->orderBy('id')->pluck('kind', 'id')->all();
        $this->assertSame([1 => 'company', 2 => 'company', 3 => 'general', 4 => 'general', 5 => 'general', 6 => 'company', 7 => 'company'], $kinds);

        $after = $this->phaseDigests();
        $this->assertSame($this->original, $ledger->pluck('raw_customer', 'ticket_id')->all());

        // ---- the company is renamed after the migration: the rollback must not read companies.name
        $this->db()->table('companies')->where('id', $acme)->update(['name' => 'Acme Corporation']);

        // ---- down
        $this->rollbackPhase();

        $this->assertTrue($this->db()->getSchemaBuilder()->hasColumn('tickets', 'customer'));
        $this->assertFalse($this->db()->getSchemaBuilder()->hasTable('companies'));
        $this->assertFalse($this->db()->getSchemaBuilder()->hasTable('ticket_customer_legacy'));

        $this->assertSame($beforeSchema, SchemaDigest::schema($this->connection));
        $this->assertSame($beforeTickets, SchemaDigest::table($this->connection, 'tickets'));
        $restored = $this->customerSnapshot();
        $this->assertSame($before, $restored, 'every original customer string must come back byte for byte');

        // ---- up again, and the second run produces what the first one did
        $this->migrate();

        $this->assertSame($after, $this->phaseDigests(), 'the second run must produce the same rows as the first');
        $this->assertCount(7, $this->db()->table('ticket_customer_legacy')->get());
        $this->assertSame(2, $this->db()->table('companies')->count());
    }

    private function phaseDigests(): array
    {
        $digests = [];

        foreach (['tickets', 'companies', 'company_merges', 'ticket_customer_legacy'] as $table) {
            $digests[$table] = SchemaDigest::table($this->connection, $table);
        }

        return $digests;
    }

    public function test_a_half_finished_run_can_be_repeated(): void
    {
        // The real half-finished state: M-1 is applied, M-2 wrote one ledger row and stopped before dropping the column.
        $only = ScratchDatabase::artisan('migrate', [
            '--database' => $this->connection, '--force' => true, '--path' => self::M1,
        ]);
        $this->assertSame(0, $only['code'], $only['output']);
        $this->assertTrue($this->db()->getSchemaBuilder()->hasColumn('tickets', 'customer'));

        $now = now()->toDateTimeString();
        $company = (int) $this->db()->table('companies')->insertGetId([
            'name' => 'Acme Co', 'slug' => 'acme-co', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db()->table('ticket_customer_legacy')->insert([
            'ticket_id' => 1, 'raw_customer' => 'Acme Co.', 'normalized_customer' => 'Acme Co',
            'company_id' => $company, 'outcome' => 'mapped', 'backfilled_at' => $now,
        ]);

        // The second attempt must skip the row it already wrote and finish the rest.
        $rest = ScratchDatabase::artisan('migrate', [
            '--database' => $this->connection, '--force' => true, '--path' => self::M2,
        ]);
        $this->assertSame(0, $rest['code'], $rest['output']);

        $this->assertFalse($this->db()->getSchemaBuilder()->hasColumn('tickets', 'customer'));
        $this->assertSame(7, $this->db()->table('ticket_customer_legacy')->count());
        $this->assertSame('Acme Co.', $this->db()->table('ticket_customer_legacy')->where('ticket_id', 1)->value('raw_customer'));
        $this->assertSame(1, $this->db()->table('companies')->where('name', 'Acme Co')->count(), 'the row it already wrote is not duplicated');
        $this->assertSame(2, $this->db()->table('companies')->count());
    }
}
