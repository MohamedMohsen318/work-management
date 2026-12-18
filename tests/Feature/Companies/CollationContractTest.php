<?php

declare(strict_types=1);

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The company name is compared case-insensitively and accent-insensitively
 * (utf8mb4_unicode_ci), and the share token hash is compared exactly (ascii_bin). Both collations are checked
 * against the current schema; the hash columns are part of the initial tickets schema.
 */
class CollationContractTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> column => collation, from information_schema */
    private function collations(string $table): array
    {
        return DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->whereNotNull('collation_name')
            ->select(['column_name as column_name', 'collation_name as collation_name'])
            ->pluck('collation_name', 'column_name')
            ->all();
    }

    public function test_the_company_name_and_slug_use_the_approved_collation(): void
    {
        $collations = $this->collations('companies');

        $this->assertSame('utf8mb4_unicode_ci', $collations['name'] ?? null);
        $this->assertSame('utf8mb4_unicode_ci', $collations['slug'] ?? null);
    }

    /** @return array<string, array{string}> */
    public static function duplicates(): array
    {
        return ['case' => ['ACME'], 'trailing-space' => ['Acme '], 'accent' => ['Ácme']];
    }

    #[DataProvider('duplicates')]
    public function test_the_collation_is_what_the_unique_key_relies_on(string $spelling): void
    {
        Company::factory()->create(['name' => 'Acme', 'slug' => 'acme']);
        $rejected = false;

        try {
            Company::factory()->create(['name' => $spelling, 'slug' => 'unrelated-slug']);
        } catch (QueryException $e) {
            $rejected = (int) ($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'uq_companies_name_active');
        }

        $this->record('duplicate:'.json_encode($spelling, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $rejected);
        $this->assertTrue($rejected, 'Expected duplicate name index to reject '.var_export($spelling, true));
    }

    public function test_company_search_and_mixed_order(): void
    {
        Company::factory()->create(['name' => 'شركة النور', 'slug' => 'al-nour']);
        Company::factory()->create(['name' => 'Zebra', 'slug' => 'zebra']);
        Company::factory()->create(['name' => 'شركة الأمل', 'slug' => 'al-amal']);
        Company::factory()->create(['name' => 'Café Atlas', 'slug' => 'cafe-atlas', 'contact_email' => 'Demo.Address@example.test']);
        $cases = [
            'Atlas' => ['Café Atlas'],
            'CAFE' => ['Café Atlas'],
            'DEMO.ADDRESS@EXAMPLE' => ['Café Atlas'],
            'النور' => ['شركة النور'],
            'الامل' => ['شركة الأمل'],
        ];
        $actual = [];
        foreach ($cases as $needle => $expected) {
            $actual[$needle] = Company::query()->search($needle)->orderBy('name')->orderBy('id')->pluck('name')->all();
        }
        $ordered = fn () => Company::query()->orderBy('name')->orderBy('id')->pluck('name')->all();
        $order = $ordered();
        $rawAlef = Company::query()->where('name', 'like', '%الامل%')->pluck('name')->all();
        $this->record('Arabic alef-hamza', [
            'term' => 'الامل',
            'stored' => 'شركة الأمل',
            'bare_like' => $rawAlef,
            'normalized_like' => $actual['الامل'],
        ]);
        $this->record('search', $actual);
        $this->record('order', $order);
        $this->assertSame($cases, $actual);
        $this->assertSame(['Café Atlas', 'Zebra', 'شركة الأمل', 'شركة النور'], $order);
        $this->assertSame($order, $ordered());
    }

    public function test_arabic_orthography_is_folded_on_both_sides_without_changing_the_name(): void
    {
        $name = 'شَـرِكَة   إِحْيَاء  الأَمَلِ وآفاق الهُدى';
        $company = Company::factory()->create(['name' => $name, 'slug' => 'orthography']);
        $ticket = Ticket::factory()->create(['company_id' => $company->id, 'title' => 'Linked orthography ticket']);
        $needles = ['شركه احياء الامل وافاق الهدي', 'شـرْكَه   إحياء الأمل وَآفاق الهُدى', 'الهدي', 'إحياء الأمل'];

        foreach ($needles as $needle) {
            $this->assertSame([$name], Company::query()->search($needle)->pluck('name')->all(), $needle);
        }

        $this->signIn('admin');
        $this->get(route('tickets.index', ['company' => 'الامل وافاق']))->assertOk()->assertSee($ticket->title);
        $this->get(route('tickets.index', ['q' => 'الهدي']))->assertOk()->assertSee($ticket->title);
        $this->assertSame($name, $company->refresh()->name);
    }

    private function record(string $case, mixed $value): void
    {
        fwrite(STDERR, 'COLLATION '.json_encode([
            'engine' => DB::selectOne('SELECT VERSION() AS version')->version,
            'case' => $case,
            'result' => $value,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL);
    }

    public function test_the_share_token_hash_is_compared_exactly_and_the_plaintext_column_is_gone(): void
    {
        $this->assertSame('ascii_bin', $this->collations('tickets')['share_token_hash'] ?? null, 'the hash is compared byte for byte (6.2, G-5)');
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('tickets', 'share_token'), 'M-4 dropped the plaintext column');
    }
}
