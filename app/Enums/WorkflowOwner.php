<?php

declare(strict_types=1);

namespace App\Enums;

enum WorkflowOwner: string
{
    use HasOptions;

    case Tech = 'tech';
    case Operations = 'operations';
    case Customer = 'customer';

    public static function langKey(): string
    {
        return 'workflow_owner';
    }
}
