<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Models\User;
use BackedEnum;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Eloquent\Model;

#[Bind(ActivityRecorderResolver::class)]
interface ActivityRecorder
{
    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void;
}
