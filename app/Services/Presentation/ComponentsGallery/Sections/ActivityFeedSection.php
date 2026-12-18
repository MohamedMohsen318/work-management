<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;

final class ActivityFeedSection extends AbstractSection
{
    public function key(): string
    {
        return 'activity-feed';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-activity-feed :activities="$ticket->activities" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('activity-feed.empty', '<x-activity-feed :activities="[]" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('activity-feed.mixed', '<x-activity-feed :activities="$logs" />', ['logs' => Samples::logs($context->timeline)]),
            $this->demo('activity-feed.single', '<x-activity-feed :activities="$logs" />', ['logs' => Samples::oneLog($context->timeline)]),
            $this->demo('activity-feed.texts', '<x-activity-feed :activities="$logs" />', ['logs' => Samples::textLogs($context->timeline)]),
        ];
    }
}
