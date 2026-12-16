<?php

declare(strict_types=1);

namespace App\Services\Reports;

/** Turns an AchievementReport into the labelled text the PDF and the Excel file show, in the current locale. */
final class AchievementPresenter
{
    /** The declared columns of the items table, in order; each is also the key of its label in reports.php. */
    public const ITEM_COLUMNS = ['number', 'type', 'item_title', 'priority', 'completed_at', 'timing'];

    /** @return list<array{label: string, value: int|string}> */
    public function summary(AchievementReport $report): array
    {
        $rows = [];

        foreach ($report->summary() as $key => $value) {
            $rows[] = ['label' => __('reports.'.$key), 'value' => match ($key) {
                'on_time_rate' => $value === null ? '—' : round($value * 100).'%',
                'average_hours' => $value === null ? '—' : (string) round($value, 1),
                default => $value,
            }];
        }

        return $rows;
    }

    /** @return list<string> */
    public function itemHeaders(): array
    {
        return array_map(fn (string $column): string => __('reports.'.$column), self::ITEM_COLUMNS);
    }

    /** @return list<string> one text cell per column of ITEM_COLUMNS */
    public function itemCells(AchievementReport $report, AchievementItem $item): array
    {
        $cells = [
            'number' => $item->number,
            'type' => __('reports.type_'.$item->type),
            'item_title' => $item->title,
            'priority' => $item->priority->label(),
            'completed_at' => $report->local($item->completedAt),
            'timing' => match ($item->onTime) {
                true => __('reports.on_time'),
                false => __('reports.late'),
                null => '—',
            },
        ];

        return array_map(fn (string $column): string => $cells[$column], self::ITEM_COLUMNS);
    }
}
