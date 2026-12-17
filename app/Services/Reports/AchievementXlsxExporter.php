<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Services\Reports\Exports\ExportFormat;
use App\Services\Reports\Exports\ExportSubject;
use App\Services\Reports\Exports\ReportExporter;
use Illuminate\Support\Facades\App;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

final class AchievementXlsxExporter implements ReportExporter
{
    public function report(): string
    {
        return 'achievement';
    }

    public function format(): ExportFormat
    {
        return ExportFormat::Xlsx;
    }

    public function write(ExportSubject $subject, string $path): void
    {
        if (! $subject instanceof AchievementReport) {
            throw new \InvalidArgumentException('The achievement Excel file exports an achievement report.');
        }

        $this->writeTo($subject, $path);
    }

    public function writeTo(AchievementReport $report, string $path): void
    {
        $presenter = new AchievementPresenter();
        $writer = new Writer();
        $writer->openToFile($path);

        try {
            $this->startSheet($writer, __('reports.summary_sheet'));
            $writer->addRow($this->row([__('reports.employee'), (string) $report->scope->employeeName]));
            $writer->addRow($this->row([__('reports.period_days'), $report->period->days]));
            $writer->addRow($this->row([__('reports.from'), $report->local($report->period->from)]));
            $writer->addRow($this->row([__('reports.generated_at'), $report->local($report->period->to)]));

            foreach ($presenter->summary($report) as $line) {
                $writer->addRow($this->row([$line['label'], $line['value']]));
            }

            $writer->addNewSheetAndMakeItCurrent();
            $this->startSheet($writer, __('reports.items_sheet'));
            $writer->addRow($this->row($presenter->itemHeaders()));

            foreach ($report->items as $item) {
                $writer->addRow($this->row($presenter->itemCells($report, $item)));
            }

            if ($report->items === []) {
                $writer->addRow($this->row([__('reports.empty')]));
            }
        } finally {
            $writer->close();
        }
    }

    private function startSheet(Writer $writer, string $name): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName($name);

        if (App::currentLocale() === 'ar') {
            $sheet->setSheetView((new SheetView())->setRightToLeft(true));
        }
    }

    /**
     * Typed cells only: a title starting with "=" must stay text, never a formula.
     *
     * @param  list<int|string>  $values
     */
    private function row(array $values): Row
    {
        return new Row(array_map(
            fn (int|string $value) => is_int($value)
                ? new NumericCell($value, null)
                : new StringCell($value, null),
            $values,
        ));
    }
}
