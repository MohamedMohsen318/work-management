<?php

declare(strict_types=1);

namespace App\Models\Traits;

trait TaskActivityBehavior
{
    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }
}
