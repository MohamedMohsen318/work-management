<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\ReportExport;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\Reports\Exports\ExporterRegistry;
use App\Services\Reports\Exports\ExportFormat;
use App\Services\Reports\Exports\ExportRunner;
use App\Services\Reports\Exports\ExportSubject;
use App\Services\Reports\Exports\ReportExporter;
use App\Services\Reports\ReportTooLarge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The row limits (500 for a ticket PDF, 2000 for Excel), checked at the boundary with a stand-in exporter that writes nothing real. */
class ExportLimitsTest extends TestCase
{
    use RefreshDatabase;

    private function runner(ExportFormat $format): ExportRunner
    {
        $standIn = new class($format) implements ReportExporter
        {
            public function __construct(private readonly ExportFormat $format) {}

            public function report(): string
            {
                return 'tickets';
            }

            public function format(): ExportFormat
            {
                return $this->format;
            }

            public function write(ExportSubject $subject, string $path): void
            {
                file_put_contents($path, 'stand-in');
            }
        };

        return new ExportRunner((new ExporterRegistry)->register($standIn));
    }

    private function subject(int $rows): ExportSubject
    {
        return new class($rows) implements ExportSubject
        {
            public function __construct(private readonly int $rows) {}

            public function report(): string
            {
                return 'tickets';
            }

            public function rowCount(): int
            {
                return $this->rows;
            }
        };
    }

    public function test_the_boundaries_of_both_formats(): void
    {
        $actor = $this->makeUser();

        foreach ([[ExportFormat::Pdf, 500], [ExportFormat::Xlsx, 2000]] as [$format, $limit]) {
            $path = $this->runner($format)->run($this->subject($limit), $format, $actor);
            $this->assertFileExists($path);
            unlink($path);

            try {
                $this->runner($format)->run($this->subject($limit + 1), $format, $actor);
                $this->fail("{$format->value}: ".($limit + 1).' rows must be refused');
            } catch (ReportTooLarge $e) {
                $this->assertSame([$limit + 1, $limit], [$e->rowCount, $e->limit]);
                $this->assertSame(__('report_export.too_large', ['count' => $limit + 1, 'max' => $limit]), $e->getMessage());
                $this->assertStringContainsString((string) $limit, $e->getMessage());
            }
        }
    }

    public function test_only_finished_exports_are_audited_and_the_row_count_is_the_subjects(): void
    {
        $actor = $this->makeUser();
        $runner = $this->runner(ExportFormat::Pdf);

        try {
            $runner->run($this->subject(501), ExportFormat::Pdf, $actor);
        } catch (ReportTooLarge) {
        }
        $this->assertSame(0, ReportExport::query()->count(), 'a refused export leaves no audit row');

        unlink($runner->run($this->subject(7), ExportFormat::Pdf, $actor));
        $log = ReportExport::query()->sole();
        $this->assertSame(['tickets', 'pdf', 7, $actor->id], [$log->report, $log->format, $log->row_count, $log->user_id]);
    }

    public function test_the_pdf_route_refuses_501_tickets_with_the_message(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', $team);
        Ticket::factory()->count(501)->create(['team_id' => $team->id, 'created_by' => $this->makeUser()->id]);

        $this->from(route('reports.tickets'))
            ->get(route('reports.tickets.export.file', ['format' => 'pdf', 'team_id' => $team->id]))
            ->assertRedirect(route('reports.tickets'))
            ->assertSessionHas('error', __('report_export.too_large', ['count' => 501, 'max' => 500]));
        $this->assertSame(0, ReportExport::query()->count());
    }
}
