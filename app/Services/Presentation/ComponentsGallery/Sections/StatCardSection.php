<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class StatCardSection extends AbstractSection
{
    private const GRID = '<div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">';

    public function key(): string
    {
        return 'stat-card';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-stat-card label="{t:stat_open}" :value="$open" icon="ticket" :delta="\App\Services\Reports\Percent::change($open, $last)" :lower-is-better="true" hint="{t:stat_hint}" tone="warn" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('stat-card.empty', '<div class="max-w-xs"><x-stat-card label="{t:stat_open}" :value="0" icon="ticket" /></div>');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('stat-card.delta', self::GRID.'<x-stat-card label="{t:stat_resolved}" :value="42" icon="check-circle" :delta="\App\Services\Reports\Percent::change(42, 36)" /><x-stat-card label="{t:stat_resolved}" :value="30" icon="check-circle" :delta="\App\Services\Reports\Percent::change(30, 36)" /><x-stat-card label="{t:stat_overdue}" :value="3" icon="clock" :delta="\App\Services\Reports\Percent::change(3, 5)" :lower-is-better="true" /><x-stat-card label="{t:stat_overdue}" :value="7" icon="clock" :delta="\App\Services\Reports\Percent::change(7, 5)" :lower-is-better="true" /></div>'),
            $this->demo('stat-card.tones', self::GRID.'<x-stat-card label="{t:stat_open}" :value="18" icon="ticket" /><x-stat-card label="{t:stat_overdue}" :value="3" icon="alert-triangle" tone="danger" /><x-stat-card label="{t:stat_open}" :value="9" icon="flame" tone="warn" /><x-stat-card label="{t:stat_resolved}" :value="42" icon="target" tone="good" hint="{t:stat_hint}" /></div>'),
            $this->demo('stat-card.slot', '<div class="max-w-xs"><x-stat-card label="{t:stat_sla}" :value="\App\Services\Reports\Percent::of(18, 24).\'%\'" icon="gauge" size="text-2xl"><div class="mt-2"><x-progress :value="\App\Services\Reports\Percent::of(18, 24)" w="w-32" /></div></x-stat-card></div>'),
            $this->demo('stat-card.long', '<div class="max-w-xs"><x-stat-card label="{t:stat_long_label}" :value="number_format(1234567)" icon="users" hint="{t:stat_hint}" /></div>'),
        ];
    }
}
