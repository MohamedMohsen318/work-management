<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\CounterCardSection;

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
