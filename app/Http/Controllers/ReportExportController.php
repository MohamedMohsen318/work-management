<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\Reports\AchievementPdfExporter;
use App\Services\Reports\AchievementReportBuilder;
use App\Services\Reports\AchievementXlsxExporter;
use App\Services\Reports\ReportTooLarge;
use App\Services\Reports\TicketExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ReportExportController extends Controller
{
    private const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function tickets(ReportFilterRequest $request, string $format, TicketExporter $exporter): Response|RedirectResponse
    {
        Gate::authorize('view-reports');
        Gate::authorize('exportReports', User::class);

        $query = $exporter->query($request->toFilters());
        $count = (clone $query)->count();
        $max = $format === 'pdf' ? TicketExporter::MAX_PDF_ROWS : TicketExporter::MAX_XLSX_ROWS;

        if ($count > $max) {
            return back()->with('error', __('report_export.too_large', ['max' => $max]));
        }

        $name = 'ticket-performance-'.now()->format('Ymd').'.'.$format;
        $response = $format === 'pdf'
            ? $this->pdf($exporter->pdf($query), $name)
            : $this->xlsx(fn (string $path) => $exporter->writeXlsx($query, $path), $name);

        $this->record($request->user(), 'tickets', $format, $count);

        return $response;
    }

    public function achievement(
        Request $request,
        User $user,
        string $format,
        AchievementReportBuilder $builder,
        AchievementPdfExporter $pdf,
        AchievementXlsxExporter $xlsx,
    ): Response|RedirectResponse {
        Gate::authorize('viewReports', User::class);
        Gate::authorize('viewAchievement', $user);

        // Anything other than 30 means 7.
        $days = $request->query('days') === '30' ? 30 : 7;
        $report = $builder->build($user, $days);
        $name = $report->fileName($format);

        try {
            $response = $format === 'pdf'
                ? $this->pdf($pdf->render($report), $name)
                : $this->xlsx(fn (string $path) => $xlsx->writeTo($report, $path), $name);
        } catch (ReportTooLarge $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->record($request->user(), 'achievement', $format, count($report->items), $user, $days);

        return $response;
    }

    private function pdf(string $content, string $name): Response
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /** @param callable(string): void $write */
    private function xlsx(callable $write, string $name): Response
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');

        try {
            $write($path);
        } catch (\Throwable $e) {
            @unlink($path); // a failed write must not leave a half-written file behind

            throw $e;
        }

        return response()->download($path, $name, ['Content-Type' => self::XLSX_TYPE])->deleteFileAfterSend();
    }

    private function record(User $actor, string $report, string $format, int $rows, ?User $target = null, ?int $days = null): void
    {
        ReportExport::query()->create([
            'user_id' => $actor->getKey(),
            'target_user_id' => $target?->getKey(),
            'report' => $report,
            'format' => $format,
            'period_days' => $days,
            'row_count' => $rows,
        ]);
    }
}
