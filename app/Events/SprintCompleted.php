<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Sprint;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class SprintCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** @param array{completed:int,cancelled:int,unfinished:int} $summary */
    public function __construct(public readonly Sprint $sprint, public readonly User $actor, public readonly array $summary) {}
}
