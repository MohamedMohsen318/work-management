<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TicketCategory;
use Carbon\CarbonImmutable;

/**
 * Immutable, validated filter set shared by the three performance reports.
 *
 * It is built by name: fromArray() for request input, between() for a bare period, and the derived sets
 * (forTeam, withoutSprint, previous) from an existing one. The constructor is private on purpose, so no caller can
 * pass nine positional arguments and get two of them swapped.
 */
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

    /** The value of the cluster filter that means "the tickets of no cluster at all", like Ticket::NO_COMPANY_FILTER. */
    public const NO_CLUSTER = '__none__';

    /** The two kinds of ticket (tickets.kind, a generated column): a company ticket, or a general one. */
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

    /** The cluster filter: a numeric cluster id, the "no cluster" marker, or nothing. */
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

    /** A period with no other filter. */
    public static function between(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self(from: $from->startOfDay(), to: $to->endOfDay());
    }

    /** The same filters held to one team (a team that does not exist, such as 0, matches nothing). */
    public function forTeam(int $teamId): self
    {
        return $this->with(['teamId' => $teamId]);
    }

    /** The same filters across every sprint (and the backlog): the sprint pick and its comparison are dropped. */
    public function withoutSprint(): self
    {
        return $this->with(['sprintId' => null, 'compareSprintId' => null]);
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

        return $this->with(['from' => $to->subDays($days - 1)->startOfDay(), 'to' => $to]);
    }

    /** @param array<string, mixed> $changes property name => new value */
    private function with(array $changes): self
    {
        // A string-keyed array spread into a call is passed by name.
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
