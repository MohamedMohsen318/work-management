<?php

declare(strict_types=1);

namespace App\Services\Activity;

use Carbon\CarbonInterface;

/** One line of a timeline, whichever table it came from (an activity row or a comment). */
final class TimelineEntry
{
    public function __construct(
        public readonly string $kind,
        public readonly CarbonInterface $at,
        public readonly string $icon,
        public readonly string $text,
        public readonly ?string $actor = null,
        public readonly ?int $commentId = null,
        public readonly ?string $subject = null,
    ) {}

    public function isComment(): bool
    {
        return $this->kind === 'comment';
    }
}
