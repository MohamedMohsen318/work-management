<?php

declare(strict_types=1);

namespace App\Enums;

/** The two kinds of ticket the list is split into. A ticket is "technical" when it needs the tech team (needs_tech). */
enum TicketType: string
{
    case Technical = 'technical';
    case Operations = 'operations';

    public static function fromNeedsTech(bool $needsTech): self
    {
        return $needsTech ? self::Technical : self::Operations;
    }

    public function needsTech(): bool
    {
        return $this === self::Technical;
    }

    public function label(): string
    {
        return __('ticket_list.type.'.$this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
