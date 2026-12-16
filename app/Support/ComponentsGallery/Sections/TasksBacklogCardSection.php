<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery\Sections;

use App\Support\ComponentsGallery\CounterCardSection;

final class TasksBacklogCardSection extends CounterCardSection
{
    public function key(): string
    {
        return 'tasks.backlog-card';
    }

    protected function view(): string
    {
        return 'components.tasks.backlog-card';
    }
}
