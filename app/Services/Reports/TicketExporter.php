<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Ticket;
use App\Support\ReportFilters;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/** PDF and Excel of the same tickets the CSV export returns, plus the description as plain text. */
final class TicketExporter
{
    public const MAX_PDF_ROWS = 500;

    public const MAX_XLSX_ROWS = 2000;

    private const EXCEL_CELL_LIMIT = 32767;

    /** Keep the conditions identical to ReportController::exportTickets(). @return Builder<Ticket> */
    public function query(ReportFilters $f): Builder
    {
        return Ticket::query()->with(['team', 'category', 'assignees'])
            ->when($f->teamId, fn (Builder $q, int $v) => $q->where('team_id', $v))
            ->when($f->categoryId, fn (Builder $q, int $v) => $q->where('category_id', $v))
            ->when($f->priority, fn (Builder $q, string $v) => $q->where('priority', $v))
            ->when($f->assigneeId, fn (Builder $q, int $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)))
            ->whereBetween('created_at', [$f->from, $f->to])->orderBy('id');
    }

    /** @param Builder<Ticket> $query */
    public function writeXlsx(Builder $query, string $path): void
    {
        $writer = new Writer();
        $writer->openToFile($path);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName(__('report_export.sheet'));

            if (app()->getLocale() === 'ar') {
                $sheet->setSheetView((new SheetView())->setRightToLeft(true));
            }

            $writer->addRow($this->row(array_values($this->labels())));

            foreach ($query->lazy(200) as $ticket) {
                $writer->addRow($this->row(array_values($this->values($ticket))));
            }
        } finally {
            $writer->close();
        }
    }

    /** One block per ticket: a long description inside a table cell would make mPDF shrink the text. */
    public function pdf(Builder $query): string
    {
        $tempDir = storage_path('framework/cache/mpdf');

        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $mpdf = new Mpdf([
            'format' => 'A4-L',
            'default_font' => 'xbriyaz',
            'default_font_size' => 11,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'tempDir' => $tempDir,
        ]);

        $mpdf->SetDirectionality(app()->getLocale() === 'ar' ? 'rtl' : 'ltr');
        $mpdf->SetHTMLFooter(
            '<div style="text-align: center; font-size: 10pt;">'.e(__('reports.page')).' {PAGENO} / {nbpg}</div>'
        );

        $mpdf->WriteHTML(
            "body { font-family: 'xbriyaz'; font-size: 11pt; } h3 { margin-bottom: 4px; } .meta { font-size: 10pt; color: #444; }",
            HTMLParserMode::HEADER_CSS,
        );
        $mpdf->WriteHTML('<h2>'.e(__('report_export.heading')).'</h2>', HTMLParserMode::HTML_BODY);

        $empty = true;

        foreach ($query->lazy(100) as $ticket) {
            $empty = false;
            $mpdf->WriteHTML(
                view('reports.export-ticket', ['labels' => $this->labels(), 'values' => $this->values($ticket)])->render(),
                HTMLParserMode::HTML_BODY,
            );
        }

        if ($empty) {
            $mpdf->WriteHTML('<p>'.e(__('report_export.empty')).'</p>', HTMLParserMode::HTML_BODY);
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /** @return array<string, string> */
    private function labels(): array
    {
        $labels = [];

        foreach (['number', 'title', 'team', 'category', 'priority', 'status', 'assignees', 'created', 'resolved', 'description'] as $key) {
            $labels[$key] = __('report_export.'.$key);
        }

        return $labels;
    }

    /** @return array<string, string> same keys and order as labels() */
    private function values(Ticket $t): array
    {
        return [
            'number' => $t->reference,
            'title' => $t->title,
            'team' => $t->team->name,
            'category' => $t->category->name,
            'priority' => $t->priority->label(),
            'status' => $t->status->label(),
            'assignees' => $t->assignees->pluck('name')->implode('; '),
            'created' => $t->created_at->format('Y-m-d'),
            'resolved' => (string) $t->resolved_at?->format('Y-m-d'),
            'description' => RichText::plainText($t->description),
        ];
    }

    /** Text cells only, so a value starting with "=" is never a formula. @param list<string> $values */
    private function row(array $values): Row
    {
        return new Row(array_map(
            fn (string $value) => new StringCell(mb_substr($value, 0, self::EXCEL_CELL_LIMIT), null),
            $values,
        ));
    }
}
