<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use App\Services\Activity\LegacyActivityRecorder;
use BackedEnum;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Eloquent\Model;

/**
 * The one way a domain service writes an audit row (document 5.4). Phase 1 binds the legacy adapter, which writes the
 * activity_logs row exactly as ActivityLogService does today; phase 4 binds the four new recorders behind the same
 * interface, and no caller changes.
 *
 * The action is a BackedEnum rather than the document's ActivityAction interface: every action enum in the plan is a
 * string-backed enum, and typing it this way needs no method on the enum (a method called value() on a backed enum is
 * a name collision waiting to happen). The legacy adapter requires an App\Enums\ActivityEvent case, which is what
 * phases 1 to 3 pass.
 */
#[Bind(LegacyActivityRecorder::class)]
interface ActivityRecorder
{
    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void;
}
