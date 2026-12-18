<?php

declare(strict_types=1);

namespace App\Enums;

enum Priority: string
{
    use HasOptions;

    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public static function langKey(): string
    {
        return 'priority';
    }

    public function weight(): int
    {
        return match ($this) {
            self::Critical => 4,
            self::High => 3,
            self::Medium => 2,
            self::Low => 1,
        };
    }

    public function isUrgent(): bool
    {
        return $this->weight() >= self::High->weight();
    }
}
