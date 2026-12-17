<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Enums\WorkflowOwner;
use App\Models\Comment;
use App\Models\Company;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\TicketTimeService;
use App\Support\Percent;
use App\Support\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The ticket performance report. Drafts are not work yet, so every figure leaves them out. */
final class TicketReport
{
    public function __construct(private readonly TicketTimeService $times, private readonly ReportClock $clock) {}

    /** @return array<string, mixed> */
    public function build(ReportFilters $f, ?User $viewer = null): array
    {
        $now = $this->clock->now();
        $prev = $f->previous();

        $created = $this->created($f, $viewer)->count();
        $createdPrev = $this->created($prev, $viewer)->count();
        $resolved = $this->resolved($f, $viewer)->count();
        $resolvedPrev = $this->resolved($prev, $viewer)->count();
        $rate = Percent::of($resolved, $created);
        $ratePrev = Percent::of($resolvedPrev, $createdPrev);
        $pending = $this->base($f, $viewer)->open()->count();
        $pendingPrev = $this->base($f, $viewer)->where('created_at', '<', $f->from)->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', $f->from))->count();

        $hours = $this->hoursByOwner($f, $viewer);
        $hoursPrev = $this->hoursByOwner($prev, $viewer);

        $open = $this->base($f, $viewer)->open()->get(['id', 'created_at']);

        return [
            'kpis' => [
                'created' => ['value' => $created, 'delta' => Percent::change($created, $createdPrev)],
                'resolved' => ['value' => $resolved, 'delta' => Percent::change($resolved, $resolvedPrev)],
                'resolution_rate' => ['value' => $rate, 'delta' => ReportMetrics::points($rate, $ratePrev)],
                'mention_response' => ReportMetrics::delta($this->mentionResponseMinutes($f, $viewer), $this->mentionResponseMinutes($prev, $viewer)),
                'responsible_action' => ReportMetrics::delta($this->firstActionMinutes($f, $viewer), $this->firstActionMinutes($prev, $viewer)),
                'pending' => ['value' => $pending, 'delta' => Percent::change($pending, $pendingPrev)],
            ],
            'time_kpis' => [
                'tech' => ['value' => $hours['tech'], 'delta' => Percent::change($hours['tech'], $hoursPrev['tech'])],
                'operations' => ['value' => $hours['operations'], 'delta' => Percent::change($hours['operations'], $hoursPrev['operations'])],
                'customer' => ['value' => $hours['customer'], 'delta' => Percent::change($hours['customer'], $hoursPrev['customer'])],
            ],
            'created_vs_resolved' => $this->createdVsResolved($f, $viewer),
            'status_distribution' => $this->statusDistribution($f, $viewer),
            'time_by_owner' => $hours,
            'by_company' => $this->byCompany($f),
            'aging' => ReportMetrics::aging($open->pluck('created_at'), $now),
            'attention' => $this->attention($f, $now, $viewer),
        ];
    }

    /**
     * The tickets created in the period. Also the base of the CSV, PDF and Excel exports (TicketExporter::query()), so
     * a file holds exactly the rows the report counts as "created".
     *
     * @return Builder<Ticket>
     */
    public function created(ReportFilters $f, ?User $viewer = null): Builder
    {
        return $this->base($f, $viewer)->whereBetween('created_at', [$f->from, $f->to]);
    }

    /**
     * The one base query of the ticket report, and the one home of its scoping (R-01): with a viewer the report counts
     * only the tickets that person may see (Ticket::visibleTo), so the page and every export hold the same rows and no
     * controller has to narrow anything.
     *
     * @return Builder<Ticket>
     */
    private function base(ReportFilters $f, ?User $viewer = null): Builder
    {
        $query = Ticket::query();

        if ($viewer !== null) {
            $query->visibleTo($viewer);
        }

        return $query
            ->where('status', '!=', TicketStatus::Draft->value)
            ->when($f->teamId !== null, fn (Builder $q) => $q->where('team_id', $f->teamId))
            ->when($f->category, fn (Builder $q, TicketCategory $v) => $q->where('category', $v->value))
            ->when($f->priority, fn (Builder $q, string $v) => $q->where('priority', $v))
            ->when($f->assigneeId, fn (Builder $q, int $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)));
    }

    /** @return Builder<Ticket> */
    private function resolved(ReportFilters $f, ?User $viewer = null): Builder
    {
        return $this->base($f, $viewer)->whereBetween('resolved_at', [$f->from, $f->to]);
    }

    /** @return array{tech: float, operations: float, customer: float} average hours per resolved ticket */
    private function hoursByOwner(ReportFilters $f, ?User $viewer = null): array
    {
        $tickets = $this->resolved($f, $viewer)->orderByDesc('id')->limit(1000)->get();
        $sum = [WorkflowOwner::Tech->value => 0, WorkflowOwner::Operations->value => 0, WorkflowOwner::Customer->value => 0];

        foreach ($tickets as $ticket) {
            foreach ($this->times->breakdown($ticket) as $owner => $seconds) {
                $sum[$owner] += $seconds;
            }
        }

        $n = max(1, $tickets->count());

        return [
            'tech' => round($sum['tech'] / $n / 3600, 1),
            'operations' => round($sum['operations'] / $n / 3600, 1),
            'customer' => round($sum['customer'] / $n / 3600, 1),
        ];
    }

    /** Average minutes between a ticket being created and its first status change. */
    private function firstActionMinutes(ReportFilters $f, ?User $viewer = null): int
    {
        $tickets = $this->created($f, $viewer)->orderByDesc('id')->limit(1000)->get();

        // The first row is the creation itself (from null to the initial status), so the second one is the first move.
        $moves = TicketActivity::query()->whereIn('ticket_id', $tickets->pluck('id'))->whereNotNull('to_status')
            ->orderBy('created_at')->orderBy('id')->get(['ticket_id', 'created_at'])
            ->groupBy('ticket_id')->map(fn (Collection $rows): mixed => $rows->get(1)?->created_at);

        $minutes = $tickets->map(function (Ticket $t) use ($moves): ?float {
            $first = $moves[$t->getKey()] ?? null;

            return $first !== null ? $t->created_at->diffInMinutes($first, false) : null;
        })->filter(fn (?float $m): bool => $m !== null && $m >= 0);

        return (int) round($minutes->avg() ?? 0);
    }

    /**
     * Average minutes between an @mention and the mentioned user's next comment on the same item.
     *
     * A comment writes no activity row (paper 2.6.1), so the mentions are read from the comments themselves: the
     * handles are parsed from the body at read time until phase 5 stores them as rows of their own.
     */
    private function mentionResponseMinutes(ReportFilters $f, ?User $viewer = null): int
    {
        $comments = Comment::query()->whereBetween('created_at', [$f->from, $f->to])
            // A team report only measures mentions on that team's tickets and tasks.
            ->when($f->teamId !== null, fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->where(fn (Builder $t) => $t->where('commentable_type', 'ticket')->whereIn('commentable_id', Ticket::query()->where('team_id', $f->teamId)->select('id')))
                ->orWhere(fn (Builder $t) => $t->where('commentable_type', 'task')->whereIn('commentable_id', Task::query()->where('team_id', $f->teamId)->select('id')))))
            ->orderBy('created_at')->orderBy('id')->get();

        $mentions = [];

        foreach ($comments as $comment) {
            preg_match_all('/(?<![\w@])@([A-Za-z0-9][A-Za-z0-9._-]*)/', (string) $comment->body, $matches);
            $handles = collect($matches[1])->map(fn (string $handle): string => strtolower(rtrim($handle, '.-_')))
                ->unique()->values()->all();

            if ($handles !== []) {
                $mentions[$comment->getKey()] = $handles;
            }
        }

        if ($mentions === []) {
            return 0;
        }

        $users = User::query()->whereIn('username', collect($mentions)->flatten()->unique()->all())->pluck('id', 'username');
        $byItem = $comments->groupBy(fn (Comment $c): string => $c->commentable_type.':'.$c->commentable_id);

        $durations = [];

        foreach ($comments as $comment) {
            $item = $comment->commentable_type.':'.$comment->commentable_id;

            foreach ($mentions[$comment->getKey()] ?? [] as $handle) {
                $userId = $users[$handle] ?? null;

                if ($userId === null) {
                    continue;
                }

                $reply = ($byItem[$item] ?? collect())->first(
                    fn (Comment $c): bool => (int) $c->user_id === (int) $userId && $c->created_at->greaterThan($comment->created_at),
                );

                if ($reply !== null) {
                    $durations[] = $comment->created_at->diffInMinutes($reply->created_at);
                }
            }
        }

        return $durations === [] ? 0 : (int) round(array_sum($durations) / count($durations));
    }

    /**
     * The tickets created in the period, counted by company, with the general tickets as their own labelled bucket.
     * A general ticket is a case of its own, so it is never a blank cell and never a dropped row (phase 1).
     *
     * @return array{total: int, items: list<array{company_id: ?int, name: string, count: int, percent: float}>}
     */
    public function byCompany(ReportFilters $f): array
    {
        $rows = $this->created($f)->toBase()->selectRaw('company_id, count(*) as total')->groupBy('company_id')->get();
        $names = Company::query()->withTrashed()
            ->whereIn('id', $rows->pluck('company_id')->filter()->all())
            ->pluck('name', 'id');

        $total = (int) $rows->sum('total');

        $items = $rows->map(function (object $row) use ($names): array {
            $id = $row->company_id === null ? null : (int) $row->company_id;

            return [
                'company_id' => $id,
                'name' => $id === null ? __('company.general') : (string) ($names[$id] ?? __('company.general')),
                'count' => (int) $row->total,
            ];
        })->sortByDesc('count')->values();

        return [
            'total' => $total,
            'items' => $items->map(fn (array $item): array => $item + ['percent' => Percent::of($item['count'], $total)])->all(),
        ];
    }

    /** @return array{labels: list<string>, created: list<int>, resolved: list<int>} */
    private function createdVsResolved(ReportFilters $f, ?User $viewer = null): array
    {
        $created = $this->created($f, $viewer)->get(['created_at'])->countBy(fn (Ticket $t): string => $t->created_at->format('Y-m-d'));
        $resolved = $this->resolved($f, $viewer)->get(['resolved_at'])->countBy(fn (Ticket $t): string => $t->resolved_at->format('Y-m-d'));

        $labels = $c = $r = [];
        for ($day = $f->from; $day->lessThanOrEqualTo($f->to); $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $labels[] = $day->format('M j');
            $c[] = (int) ($created[$key] ?? 0);
            $r[] = (int) ($resolved[$key] ?? 0);
        }

        return ['labels' => $labels, 'created' => $c, 'resolved' => $r];
    }

    /** @return array{total: int, items: list<array{status: TicketStatus, value: int, percent: float}>} */
    private function statusDistribution(ReportFilters $f, ?User $viewer = null): array
    {
        $counts = $this->created($f, $viewer)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = (int) $counts->sum();

        $items = collect(TicketStatus::cases())
            ->map(fn (TicketStatus $s): array => ['status' => $s, 'value' => (int) ($counts[$s->value] ?? 0), 'percent' => Percent::of((int) ($counts[$s->value] ?? 0), $total)])
            ->filter(fn (array $i): bool => $i['value'] > 0)->sortByDesc('value')->values()->all();

        return ['total' => $total, 'items' => $items];
    }

    /** @return Collection<int, Ticket> */
    private function attention(ReportFilters $f, CarbonImmutable $now, ?User $viewer = null): Collection
    {
        return $this->base($f, $viewer)->open()
            ->when($f->status, fn (Builder $q, string $v) => $q->where('status', $v))
            ->with(['assignees', 'team'])
            ->where(fn (Builder $q) => $q->where('due_date', '<', $now)->orWhereIn('priority', ['critical', 'high'])->orWhere('updated_at', '<', $now->subDays(7)))
            ->orderBy('created_at')->limit(8)->get();
    }
}
