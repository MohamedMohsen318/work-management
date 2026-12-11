<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ticket;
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
     * @return array{all: int, technical: int, operations: int}
     */
    public function typeCounts(array $filters): array
    {
        $rows = Ticket::query()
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
     * @return list<string>
     */
    public function customers(): array
    {
        return Ticket::query()
            ->whereNotNull('customer')
            ->where('customer', '!=', '')
            ->distinct()
            ->orderBy('customer')
            ->limit(self::CUSTOMER_SUGGESTIONS)
            ->pluck('customer')
            ->all();
    }
}
