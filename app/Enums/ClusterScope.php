<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What a recurrence cluster belongs to (paper 4.8.1): one company's own problem, or a system-wide one that holds
 * tickets from several companies at once. A cluster's scope is a separate fact from a ticket's kind: a ticket stays a
 * company ticket in every list, filter and report even while it sits on a system cluster.
 */
enum ClusterScope: string
{
    use HasOptions;

    case Company = 'company';
    case System = 'system';

    public static function langKey(): string
    {
        return 'cluster_scope';
    }

    /** A company cluster names its company; a system cluster names none, and the CHECK in M-10 says the same. */
    public function requiresCompany(): bool
    {
        return $this === self::Company;
    }
}
