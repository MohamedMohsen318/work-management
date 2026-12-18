<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class BadgeSection extends AbstractSection
{
    private const ROW = '<div class="flex flex-wrap gap-2">';

    public function key(): string
    {
        return 'badge';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-badge :value="$ticket->status" />
            <x-badge :value="$ticket->priority" :icon="true" />
            <x-badge value="custom_key" class="ring-1 ring-brand-900" />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('badge.empty', '<x-badge value="" />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('badge.ticket_status', $this->cases(), ['cases' => TicketStatus::cases()]),
            $this->demo('badge.priority', $this->cases(' :icon="true"'), ['cases' => Priority::cases()]),
            $this->demo('badge.task_status', $this->cases(), ['cases' => TaskStatus::cases()]),
            $this->demo('badge.sprint_status', $this->cases(), ['cases' => SprintStatus::cases()]),
            $this->demo('badge.role', $this->cases(), ['cases' => UserRole::cases()]),
            $this->demo('badge.resolution', $this->cases(), ['cases' => ResolutionResult::cases()]),
            $this->demo('badge.free_string', self::ROW.'<x-badge value="custom_key" /><x-badge value="in_progress" /><x-badge value="blocked" class="ring-1 ring-brand-900" /></div>'),
        ];
    }

    private function cases(string $attributes = ''): string
    {
        return self::ROW.'@foreach ($cases as $case)<x-badge :value="$case"'.$attributes.' />@endforeach</div>';
    }
}
