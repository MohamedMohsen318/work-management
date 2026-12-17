<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use App\Models\ReportExport;
use App\Models\User;
use App\Services\Reports\ReportTooLarge;
use Illuminate\Support\Facades\Gate;

/**
 * Every PDF and Excel export goes through here: the permission check, the row limit, the exporter of the format, and
 * the audit row. A refused export leaves no file and no audit row.
 */
final class ExportRunner
{
    public function __construct(private readonly ExporterRegistry $registry) {}

    /** The one permission check for exporting a ticket report, in any format (CSV included). */
    public function authorize(): void
    {
        Gate::authorize('view-reports');
        Gate::authorize('exportReports', User::class);
    }

    /**
     * @return string path of the finished file; the caller sends it and deletes it afterwards
     *
     * @throws ReportTooLarge
     */
    public function run(ExportSubject $subject, ExportFormat $format, User $actor, ?User $target = null, ?int $days = null): string
    {
        $rows = $subject->rowCount();
        ExportLimits::ensureWithin($subject->report(), $format, $rows);

        $path = (string) tempnam(sys_get_temp_dir(), 'export');

        try {
            $this->registry->get($subject->report(), $format)->write($subject, $path);
            ReportExport::record($actor, $subject->report(), $format->value, $rows, $target, $days);
        } catch (\Throwable $e) {
            @unlink($path); // a failed export must not leave a half-written file behind

            throw $e;
        }

        return $path;
    }
}
