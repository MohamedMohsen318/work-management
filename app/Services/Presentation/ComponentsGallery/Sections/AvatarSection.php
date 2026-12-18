<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;

final class AvatarSection extends AbstractSection
{
    public function key(): string
    {
        return 'avatar';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-avatar :user="$ticket->creator" />
            <x-avatar :user="$ticket->creator" size="xl" tone="brand" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('avatar.empty', '<x-avatar />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $vars = ['users' => Samples::users()];

        return [
            $this->demo('avatar.sizes', '<div class="flex items-center gap-2"><x-avatar :user="$users[0]" size="xs" /><x-avatar :user="$users[0]" /><x-avatar :user="$users[0]" size="xl" /></div>', $vars),
            $this->demo('avatar.tones', '<div class="flex items-center gap-2"><x-avatar :user="$users[1]" /><x-avatar :user="$users[1]" tone="brand" /><x-avatar :user="$users[1]" tone="auto" /></div>', $vars),
        ];
    }
}
