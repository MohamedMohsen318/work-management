<?php

declare(strict_types=1);

namespace App\Services\Rules;

use BackedEnum;

final class InvalidStatusTransitionException extends BusinessRuleException
{
    public function __construct(public readonly BackedEnum $from, public readonly BackedEnum $to, ?string $message = null)
    {
        parent::__construct($message ?? __('exceptions.invalid_transition', [
            'from' => method_exists($from, 'label') ? $from->label() : $from->value,
            'to' => method_exists($to, 'label') ? $to->label() : $to->value,
        ]));
    }

    public function context(): array
    {
        return ['from' => $this->from->value, 'to' => $this->to->value];
    }
}
