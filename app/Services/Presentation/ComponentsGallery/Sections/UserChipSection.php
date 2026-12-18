<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;

final class UserChipSection extends AbstractSection
{
    public function key(): string
    {
        return 'user-chip';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-user-chip :user="$ticket->creator" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('user-chip.empty', '<x-user-chip :user="null" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $vars = ['users' => Samples::users(), 'edge' => Samples::edgeUsers()];

        return [
            $this->demo('user-chip.user', '<x-user-chip :user="$users[0]" />', $vars),
            $this->demo('user-chip.names', '<div class="space-y-2">@foreach ($edge as $u)<div><x-user-chip :user="$u" /></div>@endforeach</div>', $vars),
            $this->demo('user-chip.table', '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>{t:th_name}</th><th>{t:th_status}</th></tr></thead><tbody>@foreach ($users->take(3) as $u)<tr><td><x-user-chip :user="$u" /></td><td><x-badge value="open" /></td></tr>@endforeach<tr><td><x-user-chip :user="null" /></td><td><x-badge value="blocked" /></td></tr></tbody></table></div>', $vars),
        ];
    }
}
