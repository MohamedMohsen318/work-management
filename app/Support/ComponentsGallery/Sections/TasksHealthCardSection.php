<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery\Sections;

use App\Support\ComponentsGallery\HealthCardSection;

final class TasksHealthCardSection extends HealthCardSection
{
    public function key(): string
    {
        return 'tasks.health-card';
    }

    protected function view(): string
    {
        return 'components.tasks.health-card';
    }

    protected function scope(): string
    {
        return 'tasks';
    }
}
