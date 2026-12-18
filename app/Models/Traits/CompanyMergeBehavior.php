<?php

declare(strict_types=1);

namespace App\Models\Traits;

trait CompanyMergeBehavior
{
    public function usesTimestamps(): bool
    {
        return false;
    }
}
