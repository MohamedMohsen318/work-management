<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery\Sections;

use App\Support\ComponentsGallery\HealthCardSection;

final class TicketsHealthCardSection extends HealthCardSection
{
    public function key(): string
    {
        return 'tickets.health-card';
    }

    protected function view(): string
    {
        return 'components.tickets.health-card';
    }

    protected function scope(): string
    {
        return 'tickets';
    }
}
