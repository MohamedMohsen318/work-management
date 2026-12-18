<?php

declare(strict_types=1);

namespace Tests\Feature\Phase6;

use App\Enums\ClusterScope;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Team;
use App\Models\User;
use App\Services\Administration\CompanyService;
use App\Services\Tech\Tickets\IssueClusterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The title key and the collation that decides equality.
 *
 * The key is normalised in PHP with code points written into the function, so no locale, mbstring setting or extension
 * can change it. Whether two keys are the same title is MySQL's answer, in one GROUP BY over a session temporary table
 * whose key column declares utf8mb4_0900_ai_ci. PHP never compares two titles.
 */
class TitleKeyCollationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->makeUser('owner', Team::factory()->operations()->create());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function keys(): array
    {
        return [
            'plain' => ['Printer queue stalls', 'Printer queue stalls'],
            'leading and trailing' => ["\t  Printer queue stalls  \n", 'Printer queue stalls'],
            'inner runs collapse' => ["Printer \t\n queue   stalls", 'Printer queue stalls'],
            'non-breaking space' => ["Printer\u{00A0}queue stalls", 'Printer queue stalls'],
            'ideographic space' => ["Printer\u{3000}queue stalls", 'Printer queue stalls'],
            'case is kept' => ['PRINTER Queue Stalls', 'PRINTER Queue Stalls'],
            'accents are kept' => ['Café printer', 'Café printer'],
            'punctuation is kept' => ['Printer queue stalls!', 'Printer queue stalls!'],
            'Arabic kept as typed' => ['شركة  الأمل', 'شركة الأمل'],
            'empty' => ['   ', ''],
        ];
    }

    #[DataProvider('keys')]
    public function test_the_normalised_key_is_pinned(string $input, string $expected): void
    {
        $this->assertSame($expected, IssueClusterService::titleKey($input));
    }

    /** @return iterable<string, array{0: string, 1: string, 2: bool}> title a, title b, same title */
    public static function matrix(): iterable
    {
        yield 'identical' => ['Printer queue stalls', 'Printer queue stalls', true];
        yield 'case' => ['Printer queue stalls', 'PRINTER QUEUE STALLS', true];
        yield 'accent' => ['Café printer', 'Cafe printer', true];
        yield 'spacing' => ["Printer  queue\tstalls", 'Printer queue stalls', true];
        yield 'punctuation' => ['Printer queue stalls', 'Printer queue stalls!', false];
        yield 'different words' => ['Printer queue stalls', 'Printer queue hangs', false];
        // utf8mb4_0900_ai_ci treats the Arabic hamza forms and the ta marbuta as letters of their own, so two
        // spellings of one Arabic word do NOT fold here. Recorded from the server, not assumed.
        yield 'Arabic hamza' => ['شركة الأمل', 'شركة الامل', false];
        yield 'Arabic ta marbuta' => ['مشكلة الطابعة', 'مشكله الطابعه', false];
        yield 'Arabic identical' => ['شركة الأمل', 'شركة الأمل', true];
    }

    #[DataProvider('matrix')]
    public function test_mysql_decides_whether_two_titles_are_the_same(string $a, string $b, bool $same): void
    {
        $this->assertSame($same, $this->sameTitle($a, $b), $a.' / '.$b);
    }

    /** MySQL's answer for two titles, asked exactly the way the merge asks it. */
    private function sameTitle(string $a, string $b): bool
    {
        DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_title_check');
        DB::statement('CREATE TEMPORARY TABLE tmp_title_check (cluster_key VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL) ENGINE = InnoDB');
        DB::table('tmp_title_check')->insert([
            ['cluster_key' => IssueClusterService::titleKey($a)],
            ['cluster_key' => IssueClusterService::titleKey($b)],
        ]);

        return (int) DB::table('tmp_title_check')->selectRaw('COUNT(DISTINCT cluster_key) AS key_count')->value('key_count') === 1;
    }

    public function test_the_temporary_table_and_the_real_column_group_the_same_way(): void
    {
        $company = Company::factory()->create();
        $titles = ['Printer queue stalls', 'PRINTER QUEUE STALLS', 'Café printer', 'Cafe printer', 'Printer queue stalls!', 'Mail relay times out'];

        foreach ($titles as $title) {
            IssueCluster::query()->create(['title' => $title, 'scope' => ClusterScope::Company, 'company_id' => $company->id, 'status' => 'open']);
        }

        // GROUP BY on the real column.
        $real = DB::table('issue_clusters')->selectRaw('title AS cluster_key, COUNT(*) AS total')->groupBy('title')->get();
        $realGroups = $real->map(fn ($row): string => (string) $row->cluster_key)->sort()->values()->all();

        // The same rows through a session temporary table that declares the same collation.
        DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_title_parity');
        DB::statement('CREATE TEMPORARY TABLE tmp_title_parity (cluster_key VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL) ENGINE = InnoDB');

        foreach ($titles as $title) {
            DB::table('tmp_title_parity')->insert(['cluster_key' => IssueClusterService::titleKey($title)]);
        }

        $temporary = DB::table('tmp_title_parity')->selectRaw('cluster_key, COUNT(*) AS total')->groupBy('cluster_key')->get();
        $temporaryGroups = $temporary->map(fn ($row): string => (string) $row->cluster_key)->sort()->values()->all();

        $this->assertSame($realGroups, $temporaryGroups);
        $this->assertCount(4, $realGroups);
    }

    public function test_the_same_merge_under_two_connection_collations(): void
    {
        $outcomes = [];

        foreach (['utf8mb4_unicode_ci', 'utf8mb4_general_ci'] as $index => $collation) {
            // The connection's collation is the client's; the merge's answer must not depend on it.
            DB::statement("SET NAMES utf8mb4 COLLATE {$collation}");

            $source = Company::factory()->create(['name' => 'Acme Co '.$index]);
            $target = Company::factory()->create(['name' => 'Acme Corporation '.$index]);
            $survivor = $this->cluster($target, 'Café printer');
            $folded = $this->cluster($source, 'CAFE PRINTER');

            app(CompanyService::class)->merge($source, $target, $this->owner);

            $outcomes[$collation] = [(int) $survivor->id, (int) $folded->refresh()->merged_into_cluster_id];
        }

        DB::statement('SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci');

        foreach ($outcomes as $collation => [$survivorId, $foldedInto]) {
            $this->assertSame($survivorId, $foldedInto, 'the merge folded the same pair under '.$collation);
        }
    }

    public function test_the_servers_answer_for_the_arabic_pairs_is_recorded(): void
    {
        $pairs = [
            ['شركة الأمل', 'شركة الامل'],
            ['مشكلة الطابعة', 'مشكله الطابعه'],
            ['إعداد الخادم', 'اعداد الخادم'],
            ['الْأمل', 'الامل'],
        ];

        $recorded = [];

        foreach ($pairs as [$a, $b]) {
            $recorded[$a.' | '.$b] = $this->sameTitle($a, $b);
        }

        fwrite(STDERR, 'COLLATION '.json_encode([
            'engine' => DB::selectOne('SELECT VERSION() AS version')->version,
            'case' => 'Arabic title pairs',
            'result' => $recorded,
        ], JSON_UNESCAPED_UNICODE)."\n");

        // The server's answer on 8.0.46: none of these pairs folds. Arabic spelling differences are letters here,
        // not accents, which is why the company search normalises Arabic on its own side and this merge does not.
        foreach ($recorded as $pair => $same) {
            $this->assertFalse($same, 'recorded answer for '.$pair);
        }
    }

    public function test_no_php_comparison_touches_a_title(): void
    {
        $source = (string) file_get_contents(app_path('Services/Tech/Tickets/IssueClusterService.php'));

        foreach (['strcasecmp', 'strcoll', 'mb_strtolower', 'strtolower', 'Collator', 'strtoupper', 'mb_strtoupper'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $source, 'the merge must not compare titles with '.$forbidden.'()');
        }

        $this->assertStringContainsString('public static function titleKey', $source);
        $this->assertStringContainsString('utf8mb4_0900_ai_ci', $source, 'the temporary table declares the collation that decides equality');
        $this->assertStringContainsString('GROUP BY cluster_key', $source, 'the grouping is MySQL\'s, in one statement');
    }

    private function cluster(Company $company, string $title): IssueCluster
    {
        return app(IssueClusterService::class)->create([
            'title' => $title, 'scope' => ClusterScope::Company, 'company_id' => $company->id,
        ], $this->owner);
    }
}
