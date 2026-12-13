<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Arr;

/** Read helpers of the tickets list: the Technical / Operations tab counts and the customer suggestions. */
class TicketListService
{
    public const CUSTOMER_SUGGESTIONS = 200;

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
            ->when($viewer, fn ($q, User $v) => $q->visibleTo($v))
            ->filter(Arr::except($filters, ['type', 'page']))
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

    /**
     * Customers already used on live tickets (distinct, A-Z), offered as suggestions so one company is not spelt
     * five different ways.
     *
     * @param  ?User  $viewer  When set, only the customers of the tickets this person may see (Ticket::visibleTo); null lists every customer.
     * @return list<string>
     */
    public function customers(?User $viewer = null): array
    {
        return Ticket::query()
            ->when($viewer, fn ($q, User $v) => $q->visibleTo($v))
            ->whereNotNull('customer')
            ->where('customer', '!=', '')
            ->distinct()
            ->orderBy('customer')
            ->limit(self::CUSTOMER_SUGGESTIONS)
            ->pluck('customer')
            ->all();
    }
}
