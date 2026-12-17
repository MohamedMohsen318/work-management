<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Exceptions\LedgerNotEmptyException;
use Illuminate\Support\Facades\DB;
use Tests\Support\ScratchDatabase;
use Tests\TestCase;

/**
 * Document 8.2: the two migrations roll back in one order only. M-1's down() refuses while the ledger still holds a
 * customer text that M-2 has not put back, so the wrong order fails loudly instead of deleting the only copy.
 */
final class LedgerGuardTest extends TestCase
{
    private const M1 = 'database/migrations/2026_12_17_000001_create_companies_and_ticket_company_columns.php';

    private string $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = ScratchDatabase::connect(ScratchDatabase::PREFIX.'company_guard');
        ScratchDatabase::create(ScratchDatabase::PREFIX.'company_guard');

        $result = ScratchDatabase::artisan('migrate', ['--database' => $this->connection, '--force' => true]);
        $this->assertSame(0, $result['code'], $result['output']);

        // One ticket with a customer, migrated: the ledger now holds the only copy of its text.
        $now = now()->toDateTimeString();
        $db = DB::connection($this->connection);
        $team = (int) $db->table('teams')->insertGetId(['name' => 'Platform', 'slug' => 'platform', 'kind' => 'technical', 'created_at' => $now, 'updated_at' => $now]);
        $user = (int) $db->table('users')->insertGetId([
            'name' => 'Guard User', 'username' => 'guard.user', 'email' => 'guard@example.test', 'password' => 'x',
            'role' => 'technical_team_member', 'team_id' => $team, 'locale' => 'en', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $company = (int) $db->table('companies')->insertGetId(['name' => 'Acme Co', 'slug' => 'acme-co', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);

        $db->table('tickets')->insert([
            'reference' => 'TKT-1001', 'title' => 'Guard ticket', 'description' => 'x', 'team_id' => $team, 'category' => 'bug',
            'priority' => 'medium', 'status' => 'open', 'needs_tech' => false, 'created_by' => $user,
            'company_id' => $company, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $ticket = (int) $db->table('tickets')->value('id');

        $db->table('ticket_customer_legacy')->insert([
            'ticket_id' => $ticket, 'raw_customer' => 'Acme Co.', 'normalized_customer' => 'Acme Co',
            'company_id' => $company, 'outcome' => 'mapped', 'backfilled_at' => $now,
        ]);
    }

    protected function tearDown(): void
    {
        ScratchDatabase::drop(ScratchDatabase::PREFIX.'company_guard');

        parent::tearDown();
    }

    public function test_m1_refuses_to_run_before_m2_has_restored_the_column(): void
    {
        $caught = null;
        $default = DB::getDefaultConnection();

        try {
            DB::setDefaultConnection($this->connection);
            (require base_path(self::M1))->down();
        } catch (LedgerNotEmptyException $e) {
            $caught = $e;
        } finally {
            DB::setDefaultConnection($default);
        }

        $this->assertNotNull($caught, 'M-1 must refuse to run before M-2 down');
        $this->assertStringContainsString('1 row(s)', $caught->getMessage());

        $db = DB::connection($this->connection);
        $this->assertTrue($db->getSchemaBuilder()->hasTable('ticket_customer_legacy'), 'nothing was dropped');
        $this->assertTrue($db->getSchemaBuilder()->hasTable('companies'));
        $this->assertSame('Acme Co.', $db->table('ticket_customer_legacy')->value('raw_customer'));
    }

    public function test_the_right_order_restores_the_column_and_then_drops_the_ledger(): void
    {
        // eight migrations now sit on top of the pair: M-3 (five roles and team kinds) arrived with part B, M-4 (the
        // share token hash) with phase 3, M-5 to M-9 with phases 4 and 5, and M-10 (issue clusters and the closure
        // record) with phase 6, so undoing the pair means rolling back eight, in the same order the guard checks.
        $down = ScratchDatabase::artisan('migrate:rollback', ['--database' => $this->connection, '--force' => true, '--step' => 10]);

        $this->assertSame(0, $down['code'], $down['output']);

        $db = DB::connection($this->connection);
        $this->assertSame('Acme Co.', $db->table('tickets')->value('customer'), 'M-2 restored the exact original text');
        $this->assertFalse($db->getSchemaBuilder()->hasTable('ticket_customer_legacy'));
        $this->assertFalse($db->getSchemaBuilder()->hasTable('companies'));
        $this->assertFalse($db->getSchemaBuilder()->hasColumn('tickets', 'company_id'));
    }
}
