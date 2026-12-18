<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\HealthCardSection;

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
