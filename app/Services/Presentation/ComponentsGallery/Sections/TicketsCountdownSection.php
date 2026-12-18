<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use App\Services\Presentation\ComponentsGallery\Samples;

final class TicketsCountdownSection extends AbstractSection
{
    public function key(): string
    {
        return 'tickets.countdown';
    }

    public function usage(): string
    {
        return '<x-tickets.countdown :ticket="$ticket" />';
    }

    public function empty(): Demo
    {
        $tickets = Samples::countdownTickets();

        return $this->demo(
            'tickets.countdown.nothing',
            '<x-tickets.countdown :ticket="$resolved" /><x-tickets.countdown :ticket="$draft" />',
            ['resolved' => $tickets['resolved'], 'draft' => $tickets['draft']],
        );
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $tickets = Samples::countdownTickets();

        return [
            $this->demo(
                'tickets.countdown.states',
                $this->rows(['cd_overdue' => 'overdue', 'cd_soon' => 'soon', 'cd_on_time' => 'on_time']),
                $tickets,
            ),
            $this->demo('tickets.countdown.date_only', $this->rows(['cd_date_only' => 'date_only']), $tickets),
            $this->demo('tickets.countdown.closed_and_draft', $this->rows(['cd_resolved' => 'resolved', 'cd_draft' => 'draft']), $tickets),
        ];
    }

    /** @param array<string, string> $rows sample label token => the variable that holds the ticket */
    private function rows(array $rows): string
    {
        $html = '';

        foreach ($rows as $label => $variable) {
            $html .= '<li class="flex items-center justify-between gap-3 py-2 text-sm"><span>{t:'.$label.'}</span><x-tickets.countdown :ticket="$'.$variable.'" /></li>';
        }

        return '<ul class="divide-y rounded-lg border border-gray-200 px-3">'.$html.'</ul>';
    }
}
