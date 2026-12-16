<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery\Sections;

use App\Support\ComponentsGallery\CounterCardSection;

final class TicketsOpenCardSection extends CounterCardSection
{
    public function key(): string
    {
        return 'tickets.open-card';
    }

    protected function view(): string
    {
        return 'components.tickets.open-card';
    }
}
