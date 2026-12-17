<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Services\Reports\Exports\ExportFormat;
use App\Services\Reports\Exports\ExportSubject;
use App\Services\Reports\Exports\MpdfFactory;
use App\Services\Reports\Exports\ReportExporter;
use Illuminate\Support\Facades\App;
use Mpdf\Output\Destination;

final class AchievementPdfExporter implements ReportExporter
{
    public function report(): string
    {
        return 'achievement';
    }

    public function format(): ExportFormat
    {
        return ExportFormat::Pdf;
    }

    public function write(ExportSubject $subject, string $path): void
    {
        if (! $subject instanceof AchievementReport) {
            throw new \InvalidArgumentException('The achievement PDF exports an achievement report.');
        }

        file_put_contents($path, $this->render($subject));
    }

    /** Returns the PDF file contents. */
    public function render(AchievementReport $report): string
    {
        $rtl = App::currentLocale() === 'ar';
        $mpdf = MpdfFactory::make();

        $html = view('reports.pdf', ['report' => $report, 'rtl' => $rtl, 'presenter' => new AchievementPresenter()])->render();

        // mPDF refuses HTML longer than pcre.backtrack_limit: raise it for this document only.
        $original = (string) ini_get('pcre.backtrack_limit');
        $raised = strlen($html) >= (int) $original;

        if ($raised) {
            ini_set('pcre.backtrack_limit', (string) (strlen($html) * 2));
        }

        try {
            $mpdf->WriteHTML($html);

            return $mpdf->Output('', Destination::STRING_RETURN);
        } finally {
            if ($raised) {
                ini_set('pcre.backtrack_limit', $original);
            }
        }
    }
}
