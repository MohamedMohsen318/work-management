<?php

namespace App\Services\Reports;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

final class AchievementPdfExporter
{
    /** Returns the PDF file contents. */
    public function render(AchievementReport $report): string
    {
        $report->ensureExportable();

        $rtl = app()->getLocale() === 'ar';
        $tempDir = storage_path('framework/cache/mpdf');

        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'default_font' => 'xbriyaz',
            'default_font_size' => 11,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'tempDir' => $tempDir,
        ]);

        $mpdf->SetDirectionality($rtl ? 'rtl' : 'ltr');
        $mpdf->SetHTMLFooter(
            '<div style="text-align: center; font-size: 10pt;">'.e(__('reports.page')).' {PAGENO} / {nbpg}</div>'
        );

        $html = view('reports.pdf', ['report' => $report, 'rtl' => $rtl])->render();

        // mPDF refuses HTML longer than pcre.backtrack_limit.
        if (strlen($html) >= (int) ini_get('pcre.backtrack_limit')) {
            ini_set('pcre.backtrack_limit', (string) (strlen($html) * 2));
        }

        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
