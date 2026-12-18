<?php

declare(strict_types=1);

namespace App\Services\Reports\Exports;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;

final class TicketExportSubject implements ExportSubject
{
    private ?int $rows = null;

    /** @param Builder<Ticket> $query */
    public function __construct(public readonly Builder $query) {}

    public function report(): string
    {
        return 'tickets';
    }

    public function rowCount(): int
    {
        return $this->rows ??= (clone $this->query)->reorder()->count();
    }
}
