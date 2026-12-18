<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;

final class AvatarsSection extends AbstractSection
{
    public function key(): string
    {
        return 'avatars';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-avatars :users="$ticket->assignees" />
            <x-avatars :users="$ticket->assignees" :max="5" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('avatars.empty', '<x-avatars :users="[]" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $vars = ['users' => Samples::users(), 'edge' => Samples::edgeUsers()];

        return [
            $this->demo('avatars.one', '<x-avatars :users="$users->take(1)" />', $vars),
            $this->demo('avatars.three', '<x-avatars :users="$users->take(3)" />', $vars),
            $this->demo('avatars.overflow', '<x-avatars :users="$users" />', $vars),
            $this->demo('avatars.max', '<x-avatars :users="$users" :max="5" />', $vars),
            $this->demo('avatars.names', '<x-avatars :users="$edge" :max="4" />', $vars),
        ];
    }
}
