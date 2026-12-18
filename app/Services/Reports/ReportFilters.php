<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TicketCategory;
use Carbon\CarbonImmutable;

final class ReportFilters
{
    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?int $teamId = null,
        public readonly ?int $assigneeId = null,
        public readonly ?TicketCategory $category = null,
        public readonly ?string $priority = null,
        public readonly ?string $status = null,
        public readonly ?int $sprintId = null,
        public readonly ?int $compareSprintId = null,
        public readonly ?string $kind = null,
        public readonly ?string $cluster = null,
    ) {}

    public const NO_CLUSTER = '__none__';

    public const KINDS = ['company', 'general'];

    /**
     * @param  array<string, mixed>  $input  blank values are ignored; the period defaults to the 30 days ending $now
     */
    public static function fromArray(array $input, ?CarbonImmutable $now = null): self
    {
        $now ??= CarbonImmutable::now();
        $to = isset($input['date_to']) ? CarbonImmutable::parse($input['date_to'])->endOfDay() : $now->endOfDay();
        $from = isset($input['date_from']) ? CarbonImmutable::parse($input['date_from'])->startOfDay() : $to->subDays(29)->startOfDay();

        $int = static fn (string $key): ?int => isset($input[$key]) && $input[$key] !== '' ? (int) $input[$key] : null;
        $str = static fn (string $key): ?string => isset($input[$key]) && $input[$key] !== '' ? (string) $input[$key] : null;

        $category = $input['category'] ?? null;
        $category = $category instanceof TicketCategory ? $category : TicketCategory::tryFrom((string) $category);

        return new self(
            from: $from,
            to: $to,
            teamId: $int('team_id'),
            assigneeId: $int('assignee_id'),
            category: $category,
            priority: $str('priority'),
            status: $str('status'),
            sprintId: $int('sprint_id'),
            compareSprintId: $int('compare_sprint_id'),
            kind: in_array($input['kind'] ?? null, self::KINDS, true) ? (string) $input['kind'] : null,
            cluster: self::clusterOf($input['cluster'] ?? null),
        );
    }

    private static function clusterOf(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value === self::NO_CLUSTER) {
            return self::NO_CLUSTER;
        }

        return is_numeric($value) && (int) $value > 0 ? (string) (int) $value : null;
    }

    public static function between(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self(from: $from->startOfDay(), to: $to->endOfDay());
    }

    public function forTeam(int $teamId): self
    {
        return $this->with(['teamId' => $teamId]);
    }

    public function withoutSprint(): self
    {
        return $this->with(['sprintId' => null, 'compareSprintId' => null]);
    }

    public function days(): int
    {
        return max(1, (int) $this->from->diffInDays($this->to) + 1);
    }

    public function previous(): self
    {
        $days = $this->days();
        $to = $this->from->subSecond();

        return $this->with(['from' => $to->subDays($days - 1)->startOfDay(), 'to' => $to]);
    }

    /** @param array<string, mixed> $changes property name => new value */
    private function with(array $changes): self
    {

        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
