<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Priority;
use App\Services\Reports\AchievementFigures;
use App\Services\Reports\AchievementItem;
use App\Services\Reports\AchievementPdfExporter;
use App\Services\Reports\AchievementPeriod;
use App\Services\Reports\AchievementReport;
use App\Services\Reports\AchievementScope;
use App\Services\Reports\AchievementXlsxExporter;
use App\Services\Reports\Exports\ExportFormat;
use App\Services\Reports\Exports\ExportLimits;
use App\Services\Reports\ReportTooLarge;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Tests\TestCase;
use ZipArchive;

class AchievementExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('ar');
    }

    public function test_pdf_is_produced_for_items_and_for_an_empty_period(): void
    {
        foreach ([[$this->item()], []] as $items) {
            $pdf = (new AchievementPdfExporter())->render($this->report($items));

            $this->assertStringStartsWith('%PDF', $pdf);
        }
    }

    public function test_the_raised_pcre_limit_is_restored_after_the_pdf_is_made(): void
    {
        ini_set('pcre.backtrack_limit', '1000'); // far below the size of the document, so the exporter must raise it

        try {
            (new AchievementPdfExporter())->render($this->report([$this->item()]));

            $this->assertSame('1000', ini_get('pcre.backtrack_limit'));
        } finally {
            ini_restore('pcre.backtrack_limit');
        }
    }

    public function test_xlsx_is_rtl_has_two_sheets_and_no_formulas(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new AchievementXlsxExporter())->writeTo($this->report([$this->item('=1+1')]), $path);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $summary = $zip->getFromName('xl/worksheets/sheet1.xml');
        $items = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('rightToLeft="true"', $summary);
        $this->assertStringContainsString('rightToLeft="true"', $items);
        $this->assertStringNotContainsString('<f>', $items);
    }

    public function test_the_limit_for_achievement_exports_is_2000_rows_in_both_formats(): void
    {
        foreach (ExportFormat::cases() as $format) {
            ExportLimits::ensureWithin('achievement', $format, 2000);

            try {
                ExportLimits::ensureWithin('achievement', $format, 2001);
                $this->fail('2001 rows must be refused');
            } catch (ReportTooLarge $e) {
                $this->assertSame([2001, 2000], [$e->rowCount, $e->limit]);
            }
        }
    }

    public function test_the_report_counts_its_rows_for_the_runner(): void
    {
        $this->assertSame(3, $this->report(array_fill(0, 3, $this->item()))->rowCount());
        $this->assertSame('achievement', $this->report([])->report());
    }

    public function test_summary_keys_are_stable_and_values_raw(): void
    {
        $summary = $this->report([$this->item()])->summary();

        $this->assertSame(['tickets_done', 'tasks_done', 'on_time_rate', 'average_hours', 'reopened', 'open_now', 'overdue_now', 'previous_done'], array_keys($summary));
        $this->assertSame(1.0, $summary['on_time_rate']);
        $this->assertNull($summary['average_hours']);
    }

    public function test_file_name_uses_the_cairo_date(): void
    {
        $this->assertSame('achievement-5-7d-2026-12-10.pdf', $this->report([])->fileName('pdf'));
    }

    private function item(string $title = 'مشكلة في تسجيل الدخول'): AchievementItem
    {
        return new AchievementItem('101', 'ticket', $title, Priority::High, new DateTimeImmutable('2026-12-08 10:00 UTC'), true);
    }

    /** @param list<AchievementItem> $items */
    private function report(array $items): AchievementReport
    {
        return new AchievementReport(
            scope: AchievementScope::users([5]),
            period: AchievementPeriod::lastDays(7, CarbonImmutable::parse('2026-12-09 23:30 UTC')),
            figures: new AchievementFigures(
                ticketsDone: count($items),
                tasksDone: 0,
                onTimeRate: $items === [] ? null : 1.0,
                averageHours: null,
                reopened: 0,
                openNow: 2,
                overdueNow: 0,
                previousDone: 0,
            ),
            items: $items,
        );
    }
}
