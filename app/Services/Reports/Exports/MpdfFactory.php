<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use Illuminate\Support\Facades\App;
use Mpdf\Mpdf;

/** The mPDF set-up both PDF exporters share: Arabic-capable font, text direction of the locale, page footer. */
final class MpdfFactory
{
    public static function make(bool $landscape = false): Mpdf
    {
        $tempDir = storage_path('framework/cache/mpdf');

        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf(($landscape ? ['format' => 'A4-L'] : []) + [
            'default_font' => 'xbriyaz',
            'default_font_size' => 11,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'tempDir' => $tempDir,
        ]);

        $mpdf->SetDirectionality(App::currentLocale() === 'ar' ? 'rtl' : 'ltr');
        $mpdf->SetHTMLFooter(
            '<div style="text-align: center; font-size: 10pt;">'.e(__('reports.page')).' {PAGENO} / {nbpg}</div>',
        );

        return $mpdf;
    }
}
