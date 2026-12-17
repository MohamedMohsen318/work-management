<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Models\User;
use App\Services\Reports\AchievementReportBuilder;
use App\Services\Reports\Exports\ExportFormat;
use App\Services\Reports\Exports\ExportRunner;
use App\Services\Reports\Exports\ExportSubject;
use App\Services\Reports\Exports\TicketExportSubject;
use App\Services\Reports\ReportTooLarge;
use App\Services\Reports\TicketExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ReportExportController extends Controller
{
    public function __construct(private readonly ExportRunner $exports) {}

    public function tickets(ReportFilterRequest $request, string $format, TicketExporter $tickets): Response|RedirectResponse
    {
        $this->exports->authorize();

        $format = ExportFormat::from($format);
        $subject = new TicketExportSubject($tickets->query($request->toFilters(), $request->user()));

        return $this->send($subject, $format, $request->user(), 'ticket-performance-'.now()->format('Ymd').'.'.$format->value);
    }

    public function achievement(Request $request, User $user, string $format, AchievementReportBuilder $builder): Response|RedirectResponse
    {
        Gate::authorize('viewReports', User::class);
        Gate::authorize('viewAchievement', $user);

        $format = ExportFormat::from($format);
        // Anything other than 30 means 7.
        $days = $request->query('days') === '30' ? 30 : 7;
        $report = $builder->build($user, $days);

        return $this->send($report, $format, $request->user(), $report->fileName($format->value), $user, $days);
    }

    private function send(ExportSubject $subject, ExportFormat $format, User $actor, string $name, ?User $target = null, ?int $days = null): Response|RedirectResponse
    {
        try {
            $path = $this->exports->run($subject, $format, $actor, $target, $days);
        } catch (ReportTooLarge $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()->download($path, $name, ['Content-Type' => $format->mimeType()])->deleteFileAfterSend();
    }
}
