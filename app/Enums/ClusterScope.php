<?php

declare(strict_types=1);

namespace App\Enums;

enum ClusterScope: string
{
    use HasOptions;

    case Company = 'company';
    case System = 'system';

    public static function langKey(): string
    {
        return 'cluster_scope';
    }

    public function requiresCompany(): bool
    {
        return $this === self::Company;
    }
}
