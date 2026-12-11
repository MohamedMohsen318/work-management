<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/** Immutable, validated filter set shared by the three performance reports. */
final class ReportFilters
{
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?int $teamId = null,
        public readonly ?int $assigneeId = null,
        public readonly ?int $categoryId = null,
        public readonly ?string $priority = null,
        public readonly ?string $status = null,
        public readonly ?int $sprintId = null,
        public readonly ?int $compareSprintId = null,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $to = isset($input['date_to']) ? CarbonImmutable::parse($input['date_to'])->endOfDay() : CarbonImmutable::now()->endOfDay();
        $from = isset($input['date_from']) ? CarbonImmutable::parse($input['date_from'])->startOfDay() : $to->subDays(29)->startOfDay();

        $int = static fn (string $key): ?int => isset($input[$key]) && $input[$key] !== '' ? (int) $input[$key] : null;
        $str = static fn (string $key): ?string => isset($input[$key]) && $input[$key] !== '' ? (string) $input[$key] : null;

        return new self($from, $to, $int('team_id'), $int('assignee_id'), $int('category_id'), $str('priority'), $str('status'), $int('sprint_id'), $int('compare_sprint_id'));
    }

    /** The same filters held to one team (a team that does not exist, such as 0, matches nothing). */
    public function forTeam(int $teamId): self
    {
        return new self($this->from, $this->to, $teamId, $this->assigneeId, $this->categoryId, $this->priority, $this->status, $this->sprintId, $this->compareSprintId);
    }

    public function days(): int
    {
        return max(1, (int) $this->from->diffInDays($this->to) + 1);
    }

    /** The equally long period that immediately precedes the selected one (for "vs prior period" deltas). */
    public function previous(): self
    {
        $days = $this->days();
        $to = $this->from->subSecond();

        return new self($to->subDays($days - 1)->startOfDay(), $to, $this->teamId, $this->assigneeId, $this->categoryId, $this->priority, $this->status, $this->sprintId, $this->compareSprintId);
    }
}
