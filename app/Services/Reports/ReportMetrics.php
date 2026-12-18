<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Services\Reports\Percent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The arithmetic behind the report figures, as pure functions of plain values and an explicit "now", so each rule can
 * be tested with a fixed clock and no database.
 */
final class ReportMetrics
{
    /** label, first day, last day (inclusive) */
    private const AGING_BUCKETS = [['0 – 1', 0, 1], ['2 – 3', 2, 3], ['4 – 7', 4, 7], ['8 – 14', 8, 14], ['> 14', 15, PHP_INT_MAX]];

    /** Percentage-point difference, e.g. "+2.3 pp"; null when both rates are zero. */
    public static function points(float $current, float $previous): ?string
    {
        if ($previous == 0.0 && $current == 0.0) {
            return null;
        }

        $diff = round($current - $previous, 1);

        return ($diff >= 0 ? '+' : '-').number_format(abs($diff), 1).' pp';
    }

    /** @return array{value: int, delta: ?string} */
    public static function delta(int $current, int $previous): array
    {
        return ['value' => $current, 'delta' => Percent::change($current, $previous)];
    }

    /** Day difference for the cycle time, e.g. "+1.5"; null without a previous figure. */
    public static function dayDelta(float $current, float $previous): ?string
    {
        if ($previous <= 0) {
            return null;
        }

        return ($current - $previous >= 0 ? '+' : '-').number_format(abs($current - $previous), 1);
    }

    /**
     * How long the open tickets have been open, in five buckets.
     *
     * @param  iterable<CarbonInterface>  $createdAt  creation time of each open ticket
     * @return list<array{label: string, count: int, percent: float, danger: bool}>
     */
    public static function aging(iterable $createdAt, CarbonInterface $now): array
    {
        $ages = [];
        foreach ($createdAt as $created) {
            $ages[] = (int) $created->diffInDays($now);
        }
        $total = count($ages);

        return array_map(function (array $bucket) use ($ages, $total): array {
            [$label, $min, $max] = $bucket;
            $count = count(array_filter($ages, fn (int $d): bool => $d >= $min && $d <= $max));

            return ['label' => $label, 'count' => $count, 'percent' => Percent::of($count, $total), 'danger' => $max === PHP_INT_MAX];
        }, self::AGING_BUCKETS);
    }

    /**
     * What a sprint is projected to deliver: the pace so far, held to the commitment. A closed sprint delivered what it
     * completed. On track means at least 90 % of the commitment.
     *
     * @return array{percent: float, done: int, total: int, on_track: bool}
     */
    public static function forecast(int $committed, int $completed, CarbonInterface $start, int $durationDays, bool $closed, CarbonInterface $now): array
    {
        $duration = max(1, $durationDays);
        $elapsed = $closed ? $duration : max(1, min($duration, (int) $start->diffInDays($now) + 1));
        $projected = $closed ? $completed : min($committed, (int) round($completed / $elapsed * $duration));

        return [
            'percent' => Percent::of($projected, $committed, 0),
            'done' => $projected,
            'total' => $committed,
            'on_track' => $committed === 0 || $projected >= $committed * 0.9,
        ];
    }

    /**
     * Remaining work per day of the sprint against the straight ideal line. The actual line stops at today, or at the
     * day the sprint was closed, or at the last day of the sprint, whichever comes first.
     *
     * @param  list<CarbonInterface>  $completedAt  completion time of each completed task
     * @param  CarbonInterface|null  $closedAt  when the sprint was closed; null while it is still running
     * @return array{labels: list<string>, actual: list<int>, ideal: list<float>}
     */
    public static function burndown(CarbonInterface $start, CarbonInterface $end, int $committed, array $completedAt, ?CarbonInterface $closedAt, CarbonInterface $now): array
    {
        $first = CarbonImmutable::instance($start)->startOfDay();
        $stop = $closedAt !== null ? CarbonImmutable::instance($closedAt)->startOfDay() : CarbonImmutable::instance($now)->startOfDay();
        $last = $stop->greaterThan($end) ? CarbonImmutable::instance($end) : $stop;
        $totalDays = max(1, (int) $first->diffInDays($end));

        $labels = $actual = $ideal = [];
        for ($day = $first, $i = 0; $day->lessThanOrEqualTo($end); $day = $day->addDay(), $i++) {
            $labels[] = $day->format('M j');
            $ideal[] = round($committed * max(0, 1 - $i / $totalDays), 1);

            if ($day->lessThanOrEqualTo($last)) {
                $dayEnd = $day->endOfDay();
                $actual[] = $committed - count(array_filter($completedAt, fn (CarbonInterface $at): bool => $at->lessThanOrEqualTo($dayEnd)));
            }
        }

        return ['labels' => $labels, 'actual' => $actual, 'ideal' => $ideal];
    }
}
