<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The active_key design of document 2.1, read from the database and proved with five real inserts. The test does not
 * trust the model and does not trust a comment: it reads SHOW CREATE TABLE and then asks MySQL itself.
 */
class CompanyNameUniquenessTest extends TestCase
{
    use RefreshDatabase;

    /** @return string the CREATE TABLE statement, with backticks removed and whitespace collapsed, lowercased */
    private function createTable(): string
    {
        $row = DB::selectOne('SHOW CREATE TABLE companies');
        $sql = (string) ($row->{'Create Table'} ?? '');

        $this->assertNotSame('', $sql, 'SHOW CREATE TABLE companies returned nothing');

        return (string) preg_replace('/\s+/', ' ', strtolower(str_replace('`', '', $sql)));
    }

    private function insert(string $name, string $slug, ?string $deletedAt = null): void
    {
        DB::table('companies')->insert([
            'name' => $name,
            'slug' => $slug,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => $deletedAt,
        ]);
    }

    /** Runs $write and asserts that MySQL refused it as a duplicate key. */
    private function assertDuplicate(callable $write, string $because): void
    {
        try {
            $write();
        } catch (QueryException $e) {
            $this->assertSame(1062, (int) ($e->errorInfo[1] ?? 0), $because.' (expected error 1062, got: '.$e->getMessage().')');

            return;
        }

        $this->fail($because.' - the insert was accepted.');
    }

    public function test_the_generated_key_and_both_unique_keys_are_in_the_table(): void
    {
        $sql = $this->createTable();
        $compact = preg_replace('/\s+/', '', $sql) ?? $sql;

        $this->assertMatchesRegularExpression(
            '/generatedalwaysas\(if\((?:\(?deleted_atisnull\)?|isnull\(deleted_at\)),0,null\)\)(?:stored|persistent)/',
            $compact,
            'active_key must be a STORED generated column defined as IF(deleted_at IS NULL, 0, NULL)',
        );
        $this->assertStringContainsString('uniquekeyuq_companies_name_active(name,active_key)', $compact);
        $this->assertStringContainsString('uniquekeyuq_companies_slug_active(slug,active_key)', $compact);
        $this->assertStringContainsString('check(', $compact);
    }

    public function test_one_live_company_per_name(): void
    {
        $this->insert('Acme', 'acme');

        $this->assertDuplicate(fn () => $this->insert('Acme', 'acme-2'), 'a second live Acme must be refused');
        $this->assertDatabaseCount('companies', 1);
    }

    public function test_the_name_comparison_ignores_case(): void
    {
        $this->insert('Acme', 'acme');

        $this->assertDuplicate(fn () => $this->insert('acme', 'acme-lower'), 'the collation is case-insensitive on purpose');
    }

    public function test_a_soft_deleted_name_is_free_again_and_the_old_row_keeps_its_tickets(): void
    {
        $this->insert('Acme', 'acme');
        $old = (int) DB::table('companies')->where('name', 'Acme')->value('id');

        $ticket = Ticket::factory()->create(['company_id' => $old]);
        DB::table('companies')->where('id', $old)->update(['deleted_at' => now()]);

        $this->insert('Acme', 'acme');

        $this->assertSame(2, DB::table('companies')->where('name', 'Acme')->count());
        $this->assertSame($old, (int) $ticket->refresh()->company?->id);
        $this->assertNotSame($old, (int) DB::table('companies')->whereNull('deleted_at')->value('id'));
    }

    public function test_two_deleted_rows_may_hold_the_same_name(): void
    {
        $this->insert('Acme', 'acme', now()->toDateTimeString());
        $this->insert('Acme', 'acme-2', now()->toDateTimeString());

        $this->assertSame(2, DB::table('companies')->where('name', 'Acme')->count());
    }

    public function test_the_slug_is_reusable_too(): void
    {
        $this->insert('Acme', 'acme');
        DB::table('companies')->where('name', 'Acme')->update(['deleted_at' => now()]);

        $this->insert('Beta', 'acme');

        $this->assertSame(1, DB::table('companies')->whereNull('deleted_at')->where('slug', 'acme')->count());
    }
}
