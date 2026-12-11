<?php

declare(strict_types=1);

namespace App\Enums\Concerns;

/**
 * Shared helpers for string-backed enums that are translated through lang/{locale}/enums.php.
 *
 * Every enum using this trait must implement `langKey()` which returns the
 * translation group (e.g. "priority" => enums.priority.high).
 */
trait HasOptions
{
    abstract public static function langKey(): string;

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /** @return array<string, string> value => translated label (handy for <select>) */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public function label(): string
    {
        return __('enums.'.static::langKey().'.'.$this->value);
    }
}
