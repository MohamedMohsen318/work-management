<?php

// Run from the project root: php arabic-pdf-check.php
require getcwd().'/vendor/autoload.php';

$mpdf = new \Mpdf\Mpdf([
    'default_font' => 'xbriyaz',
    'default_font_size' => 11,
    'autoScriptToLang' => true,
    'autoLangToFont' => true,
    'tempDir' => sys_get_temp_dir().'/mpdf-check',
]);

$mpdf->SetDirectionality('rtl');
$mpdf->SetHTMLFooter('<div style="text-align: center; font-size: 10pt;">صفحة {PAGENO} من {nbpg}</div>');

$mpdf->WriteHTML(<<<'HTML'
<style>
    body { font-family: 'xbriyaz'; font-size: 11pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #444; padding: 6px; text-align: right; font-size: 10pt; }
</style>
<h2>تقرير إنجاز الموظف</h2>
<p>أنجز محمد ثلاث تذاكر ومهمتين خلال آخر 7 أيام في مشروع Mohsen Work Management.</p>
<table>
    <thead><tr><th>الرقم</th><th>العنوان</th><th>الحالة</th></tr></thead>
    <tbody>
        <tr><td>101</td><td>مشكلة في تسجيل الدخول</td><td>تم الحل</td></tr>
        <tr><td>102</td><td>تحديث صفحة البحث (Search)</td><td>مغلقة</td></tr>
    </tbody>
</table>
HTML);

$mpdf->Output(getcwd().'/arabic-test.pdf', \Mpdf\Output\Destination::FILE);
echo "Written: arabic-test.pdf\n";
