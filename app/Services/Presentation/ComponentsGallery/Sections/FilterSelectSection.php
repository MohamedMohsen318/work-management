<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class FilterSelectSection extends AbstractSection
{
    private const FORM = '<form method="GET" action="{{ $action }}" class="flex flex-wrap items-center gap-2">';

    public function key(): string
    {
        return 'filter-select';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <form method="GET" action="{{ url()->current() }}">
                <x-filter-select name="priority" label="{t:fs_priority}" :options="\App\Enums\Priority::options()" :value="request('priority')" />
            </form>
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('filter-select.empty', '<form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2"><x-filter-select name="demo_none" label="{t:fs_priority}" :options="[]" /></form>');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $vars = ['action' => $context->action, 'priorities' => Priority::options(), 'statuses' => TicketStatus::options(), 'priority' => $context->priority, 'status' => $context->status];

        return [
            $this->demo('filter-select.priority', self::FORM.'<x-filter-select name="demo_priority" label="{t:fs_priority}" :options="$priorities" :value="$priority" /></form>', $vars),
            $this->demo('filter-select.bar', self::FORM.'<x-filter-select name="demo_status" label="{t:fs_status}" :options="$statuses" :value="$status" /><x-filter-select name="demo_priority" label="{t:fs_priority}" :options="$priorities" :value="$priority" /><a href="{{ $action }}" class="link text-sm">{t:clear}</a></form>', $vars),
            $this->demo('filter-select.preselected', self::FORM.'<x-filter-select name="demo_fixed" label="{t:fs_priority}" :options="$priorities" value="high" /></form>', $vars),
            $this->demo('filter-select.long_labels', self::FORM.'<x-filter-select name="demo_long" label="{t:fs_status}" :options="$statuses" value="waiting_for_customer_response" /></form>', $vars),
        ];
    }
}
