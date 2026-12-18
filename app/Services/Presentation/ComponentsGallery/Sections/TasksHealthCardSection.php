<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\HealthCardSection;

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
