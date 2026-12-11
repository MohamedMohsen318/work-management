<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Who currently "holds the ball" on a ticket – drives the Tech / Operations / Customer time metrics. */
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
