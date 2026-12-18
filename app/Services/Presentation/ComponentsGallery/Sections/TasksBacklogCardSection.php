<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\CounterCardSection;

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
