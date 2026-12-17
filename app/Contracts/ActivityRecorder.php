<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use App\Services\Activity\ActivityRecorderResolver;
use BackedEnum;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Eloquent\Model;

/**
 * The one way a domain service writes an audit row (document 5.4). Phases 1 to 3 bound the legacy adapter, which wrote
 * the activity_logs row; phase 4 binds the four new recorders behind this same interface, keyed by subject type, and no
 * caller changed. The action is a BackedEnum whose value names the action in that subject's table.
 *
 * The action is a BackedEnum rather than the document's ActivityAction interface: every action enum in the plan is a
 * string-backed enum, and typing it this way needs no method on the enum (a method called value() on a backed enum is
 * a name collision waiting to happen). Each recorder accepts its own action enum and also converts any other backed
 * enum by value, so a service that serves tickets and tasks can name the action once.
 */
#[Bind(ActivityRecorderResolver::class)]
interface ActivityRecorder
{
    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void;
}
