<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** Read helpers of the tickets list: the Technical / Operations tab counts. */
class TicketListService
{
    public const COMPANY_SUGGESTIONS = 200;

    /** @return Collection<int, Company> */
    public function companies(?User $viewer = null): Collection
    {
        $tickets = Ticket::query()->when($viewer, fn ($q, User $v) => $q->visibleTo($v))->where('kind', 'company')->select('company_id');

        return Company::query()->withTrashed()->whereIn('id', $tickets)->orderBy('name')->orderBy('id')
            ->limit(self::COMPANY_SUGGESTIONS)->get(['id', 'name']);
    }

    /**
     * Tab counts for the CURRENT filters, ignoring the tab itself (and the page), so switching tabs never changes
     * the numbers shown on the other tabs.
     *
     * @param  array<string, mixed>  $filters
     * @param  ?User  $viewer  When set, only the tickets this person may see (Ticket::visibleTo) are counted; null counts every ticket.
     * @return array{all: int, technical: int, operations: int}
     */
    public function typeCounts(array $filters, ?User $viewer = null): array
    {
        $rows = Ticket::query()
            ->filter(Arr::except($filters, ['type', 'page']), $viewer)
            ->toBase()
            ->selectRaw('needs_tech, count(*) as total')
            ->groupBy('needs_tech')
            ->get();

        $technical = 0;
        $operations = 0;

        foreach ($rows as $row) {
            if ((bool) $row->needs_tech) {
                $technical += (int) $row->total;
            } else {
                $operations += (int) $row->total;
            }
        }

        return ['all' => $technical + $operations, 'technical' => $technical, 'operations' => $operations];
    }
}
