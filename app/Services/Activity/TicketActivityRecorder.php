<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

final class TicketActivityRecorder
{
    /** @param array<string, mixed> $meta */
    public function record(Model $subject, BackedEnum $action, ?User $actor, array $meta = []): void
    {
        if (! $subject instanceof Ticket) {
            throw new InvalidArgumentException('The ticket recorder only writes ticket activity, not ['.$subject::class.'].');
        }

        $case = $action instanceof TicketActivityAction ? $action : TicketActivityAction::tryFrom((string) $action->value);

        if ($case === null) {
            throw new InvalidArgumentException('ticket_activities has no action called ['.$action->value.'].');
        }

        $actor ??= Auth::user();

        TicketActivity::query()->create([
            'ticket_id' => $subject->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $case,
            'from_status' => $case->carriesStatus() ? $this->status($meta['from'] ?? null) : null,
            'to_status' => $case->carriesStatus() ? $this->status($meta['to'] ?? null) : null,
            'from_workflow_owner' => $meta['from_owner'] ?? null,
            'to_workflow_owner' => $meta['to_owner'] ?? null,
            'from_team_id' => $meta['from_team_id'] ?? null,
            'to_team_id' => $meta['to_team_id'] ?? null,
            'meta' => $meta === [] ? null : $meta,
            'created_at' => now(),
        ]);
    }

    private function status(mixed $value): ?string
    {
        return is_string($value) && TicketStatus::tryFrom($value) !== null ? $value : null;
    }
}
