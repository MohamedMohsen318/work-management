<?php

declare(strict_types=1);

namespace App\Models\Traits;

trait SprintState
{
    public function durationInDays(): int
    {
        return (int) $this->start_date->diffInDays($this->end_date) + 1;
    }
}
