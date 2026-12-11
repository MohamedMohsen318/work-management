<?php

namespace App\Services\Reports;

use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

final class AchievementXlsxExporter
{
    public function writeTo(AchievementReport $report, string $path): void
    {
        $report->ensureExportable();

        $writer = new Writer();
        $writer->openToFile($path);

        try {
            $this->startSheet($writer, __('reports.summary_sheet'));
            $writer->addRow($this->row([__('reports.employee'), $report->employeeName]));
            $writer->addRow($this->row([__('reports.period_days'), $report->periodDays]));
            $writer->addRow($this->row([__('reports.from'), $report->local($report->from)]));
            $writer->addRow($this->row([__('reports.generated_at'), $report->local($report->generatedAt)]));

            foreach ($report->summary() as $label => $value) {
                $writer->addRow($this->row([$label, $value]));
            }

            $writer->addNewSheetAndMakeItCurrent();
            $this->startSheet($writer, __('reports.items_sheet'));
            $writer->addRow($this->row([
                __('reports.number'), __('reports.type'), __('reports.item_title'),
                __('reports.priority'), __('reports.completed_at'), __('reports.timing'),
            ]));

            foreach ($report->items as $item) {
                $writer->addRow($this->row([
                    $item->number, $item->typeLabel(), $item->title,
                    $item->priority, $report->local($item->completedAt), $item->timingLabel(),
                ]));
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

        if (app()->getLocale() === 'ar') {
            $sheet->setSheetView((new SheetView())->setRightToLeft(true));
        }
    }

    /** Typed cells only: a title starting with "=" must stay text, never a formula. */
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
