<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\CompanyStatus;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Enums\WorkflowOwner;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use App\Models\User;
use App\Support\MentionParser;
use App\Support\Percent;
use App\Support\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The ticket performance report. Drafts are not work yet, so every figure leaves them out. */
final class TicketReport
{
    public function __construct(private readonly ReportClock $clock, private readonly MentionParser $mentions,
        private readonly HandoffLedger $ledger,
    ) {}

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
            'by_company' => $this->byCompany($f, $viewer),
            'by_kind' => $this->byKind($f, $viewer),
            'by_cluster' => $this->byCluster($f, $viewer),
            'closures' => $this->closures($f, $viewer),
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
            ->when($f->assigneeId, fn (Builder $q, int $v) => $q->whereHas('assignees', fn (Builder $a) => $a->where('users.id', $v)))
            // The kind is a generated column (phase 1): a company ticket or a general one, never a blank cell.
            ->when($f->kind, fn (Builder $q, string $v) => $q->where('tickets.kind', $v))
            ->when($f->cluster !== null, fn (Builder $q) => $f->cluster === ReportFilters::NO_CLUSTER
                ? $q->whereNull('tickets.cluster_id')
                : $q->where('tickets.cluster_id', (int) $f->cluster));
    }

    /** @return Builder<Ticket> */
    private function resolved(ReportFilters $f, ?User $viewer = null): Builder
    {
        return $this->base($f, $viewer)->whereBetween('resolved_at', [$f->from, $f->to]);
    }

    /**
     * Average hours per resolved ticket, per workflow owner.
     *
     * Phase 7 reads the intervals from ticket_activities for all the tickets at once (HandoffLedger) instead of
     * replaying each ticket's history one by one: the same answer, in one query rather than one per ticket.
     *
     * @return array{tech: float, operations: float, customer: float}
     */
    private function hoursByOwner(ReportFilters $f, ?User $viewer = null): array
    {
        $tickets = $this->resolved($f, $viewer)->orderByDesc('id')->limit(1000)->get(['id', 'created_at', 'resolved_at']);
        $sum = [WorkflowOwner::Tech->value => 0, WorkflowOwner::Operations->value => 0, WorkflowOwner::Customer->value => 0];

        if ($tickets->isNotEmpty()) {
            $ledger = $this->ledger->forTickets(
                $tickets->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                $tickets->min('created_at'),
                $f->to,
            );

            foreach ($ledger as $entry) {
                foreach ($entry['owners'] as $owner => $seconds) {
                    $sum[$owner] += $seconds;
                }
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
     * The comments come from the two comment tables this phase created (paper 2.7.1). The handles are read from the
     * body here rather than from comment_mentions, because this metric measures what people wrote and answered, and a
     * mention row records who may see the item, not what the sentence said.
     */
    private function mentionResponseMinutes(ReportFilters $f, ?User $viewer = null): int
    {
        $mentions = [];

        $comments = $this->commentsInRange($f);

        foreach ($comments as $comment) {
            $handles = $this->mentions->handles((string) $comment->body);

            if ($handles !== []) {
                $mentions[$comment->key] = $handles;
            }
        }

        if ($mentions === []) {
            return 0;
        }

        $users = User::query()->whereIn('username', collect($mentions)->flatten()->unique()->all())->pluck('id', 'username');
        $byItem = $comments->groupBy(fn (object $c): string => (string) $c->item);

        $durations = [];

        foreach ($comments as $comment) {
            foreach ($mentions[$comment->key] ?? [] as $handle) {
                $userId = $users[$handle] ?? null;

                if ($userId === null) {
                    continue;
                }

                $reply = ($byItem[$comment->item] ?? collect())->first(
                    fn (object $c): bool => (int) $c->author_id === (int) $userId && $c->created_at->greaterThan($comment->created_at),
                );

                if ($reply !== null) {
                    $durations[] = $comment->created_at->diffInMinutes($reply->created_at);
                }
            }
        }

        return $durations === [] ? 0 : (int) round(array_sum($durations) / count($durations));
    }

    /**
     * Both threads of both subjects inside the report window, in one shape: key, item, author, body and time.
     *
     * @return Collection<int, object>
     */
    private function commentsInRange(ReportFilters $f): Collection
    {
        $tickets = TicketComment::query()
            ->whereBetween('created_at', [$f->from, $f->to])
            ->when($f->teamId !== null, fn (Builder $q) => $q->whereIn('ticket_id', Ticket::query()->where('team_id', $f->teamId)->select('id')))
            ->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (TicketComment $c): object => (object) [
                'key' => 'ticket-'.$c->getKey(), 'item' => 'ticket:'.$c->ticket_id,
                'author_id' => $c->author_id, 'body' => $c->body, 'created_at' => $c->created_at,
            ]);

        $tasks = TaskComment::query()
            ->whereBetween('created_at', [$f->from, $f->to])
            ->when($f->teamId !== null, fn (Builder $q) => $q->whereIn('task_id', Task::query()->where('team_id', $f->teamId)->select('id')))
            ->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (TaskComment $c): object => (object) [
                'key' => 'task-'.$c->getKey(), 'item' => 'task:'.$c->task_id,
                'author_id' => $c->author_id, 'body' => $c->body, 'created_at' => $c->created_at,
            ]);

        /** @var Collection<int, object> $comments both threads, in one stream */
        $comments = $tickets->concat($tasks)->sortBy('created_at')->values();

        return $comments;
    }

    /**
     * The tickets created in the period, counted by company, with the general tickets as their own labelled bucket.
     * A general ticket is a case of its own, so it is never a blank cell and never a dropped row (phase 1).
     *
     * @return array{total: int, items: list<array{company_id: ?int, name: string, count: int, percent: float}>}
     */
    public function byCompany(ReportFilters $f, ?User $viewer = null): array
    {
        $rows = $this->created($f, $viewer)->toBase()->selectRaw('company_id, count(*) as total')->groupBy('company_id')->get();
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

    /**
     * The created tickets in the two real kinds (phase 7): a company ticket, and a general one that belongs to no
     * customer. Both buckets are always listed, so the general ticket is a named row in both languages and never a
     * blank cell. The kind is an independent dimension: it says nothing about the cluster a ticket sits on.
     *
     * @return array{total: int, items: list<array{kind: string, label: string, count: int, percent: float}>}
     */
    public function byKind(ReportFilters $f, ?User $viewer = null): array
    {
        $counts = $this->created($f, $viewer)->toBase()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $total = (int) $counts->sum();

        $items = [];

        foreach (ReportFilters::KINDS as $kind) {
            $count = (int) ($counts[$kind] ?? 0);
            $items[] = [
                'kind' => $kind,
                'label' => __('reports.kind.'.$kind),
                'count' => $count,
                'percent' => Percent::of($count, $total),
            ];
        }

        return ['total' => $total, 'items' => $items];
    }

    /**
     * The created tickets by recurrence cluster (phase 7): a third, independent dimension. A company ticket on a
     * system-wide cluster counts once as a company ticket in byKind() and once under that system cluster here; the two
     * answers are never merged into one "effective scope".
     *
     * @return array{total: int, items: list<array{cluster_id: ?int, name: string, scope: ?string, count: int, percent: float}>}
     */
    public function byCluster(ReportFilters $f, ?User $viewer = null): array
    {
        $rows = $this->created($f, $viewer)->toBase()->selectRaw('cluster_id, count(*) as total')->groupBy('cluster_id')->get();
        $total = (int) $rows->sum('total');

        $clusters = IssueCluster::query()->withTrashed()
            ->whereIn('id', $rows->pluck('cluster_id')->filter()->all())
            ->get()
            ->keyBy(fn (IssueCluster $cluster): int => (int) $cluster->getKey());

        $items = $rows->map(function (object $row) use ($clusters): array {
            $id = $row->cluster_id === null ? null : (int) $row->cluster_id;
            $cluster = $id === null ? null : $clusters->get($id);

            return [
                'cluster_id' => $id,
                'name' => $cluster instanceof IssueCluster ? (string) $cluster->title : __('reports.by_cluster.none'),
                'scope' => $cluster instanceof IssueCluster ? $cluster->scope->label() : null,
                'count' => (int) $row->total,
            ];
        })->sortByDesc('count')->values();

        return [
            'total' => $total,
            'items' => $items->map(fn (array $item): array => $item + ['percent' => Percent::of($item['count'], $total)])->all(),
        ];
    }

    /**
     * The two closure rows phase 7 adds: tickets closed in the period with open tasks on them (the owner override of
     * paper 4.8.6), and tickets closed in the period whose company had ended.
     *
     * @return array{closed_with_open_tasks: int, company_ended: int}
     */
    public function closures(ReportFilters $f, ?User $viewer = null): array
    {
        return [
            'closed_with_open_tasks' => $this->resolved($f, $viewer)->whereNotNull('tickets.closed_with_open_tasks_by')->count(),
            'company_ended' => $this->resolved($f, $viewer)
                ->whereHas('company', fn (Builder $company) => $company->where('status', CompanyStatus::Ended->value))
                ->count(),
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
