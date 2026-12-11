<?php

namespace Tests\Feature\Reports;

use App\Services\Reports\AchievementItem;
use App\Services\Reports\AchievementPdfExporter;
use App\Services\Reports\AchievementReport;
use App\Services\Reports\AchievementXlsxExporter;
use App\Services\Reports\ReportTooLarge;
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

    public function test_too_many_rows_is_refused(): void
    {
        $this->expectException(ReportTooLarge::class);

        (new AchievementPdfExporter())->render(
            $this->report(array_fill(0, AchievementReport::MAX_ROWS + 1, $this->item()))
        );
    }

    public function test_file_name_uses_the_cairo_date(): void
    {
        $this->assertSame('achievement-5-7d-2026-12-10.pdf', $this->report([])->fileName('pdf'));
    }

    private function item(string $title = 'مشكلة في تسجيل الدخول'): AchievementItem
    {
        return new AchievementItem('101', 'ticket', $title, 'عالية', new DateTimeImmutable('2026-12-08 10:00 UTC'), true);
    }

    private function report(array $items): AchievementReport
    {
        return new AchievementReport(
            userId: 5,
            employeeName: 'محمد',
            periodDays: 7,
            from: new DateTimeImmutable('2026-12-03 22:00 UTC'),
            generatedAt: new DateTimeImmutable('2026-12-09 23:30 UTC'),
            ticketsDone: count($items),
            tasksDone: 0,
            onTimeRate: $items === [] ? null : 1.0,
            averageHours: null,
            reopened: 0,
            openNow: 2,
            overdueNow: 0,
            previousDone: 0,
            items: $items,
        );
    }
}
