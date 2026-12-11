<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use BackedEnum;
use Illuminate\Support\Str;

/** Renders an audit-trail row as a localized sentence ("Ahmed changed status from Open to In Progress"). */
final class ActivityPresenter
{
    public static function describe(ActivityLog $log): string
    {
        $p = $log->properties ?? [];
        $statusEnum = $log->subject_type === 'task' ? TaskStatus::class : TicketStatus::class;

        $params = [
            'user' => $log->causer?->name ?? __('activity.system'),
            'from' => self::label($statusEnum, $p['from'] ?? null) ?? self::label(Priority::class, $p['from'] ?? null) ?? ($p['from'] ?? ''),
            'to' => self::label($statusEnum, $p['to'] ?? null) ?? self::label(Priority::class, $p['to'] ?? null) ?? ($p['to'] ?? ''),
            'result' => isset($p['result']) ? (ResolutionResult::tryFrom($p['result'])?->label() ?? $p['result']) : '',
            'excerpt' => $p['excerpt'] ?? '',
            'name' => $p['name'] ?? $p['item'] ?? $p['url'] ?? '',
            'added' => implode(', ', (array) ($p['added'] ?? [])) ?: '—',
            'removed' => implode(', ', (array) ($p['removed'] ?? [])) ?: '—',
            'sprint' => $p['to_sprint'] ?? $p['from_sprint'] ?? '',
            'fields' => isset($p['changes']) ? collect(array_keys($p['changes']))->map(fn (string $f): string => __('requests.attributes.'.$f) !== 'requests.attributes.'.$f ? __('requests.attributes.'.$f) : Str::headline($f))->implode(', ') : '',
            'completed' => $p['completed'] ?? 0,
            'unfinished' => $p['unfinished'] ?? 0,
        ];

        return __('activity.'.$log->event->value, $params);
    }

    /** @param class-string<BackedEnum> $enum */
    private static function label(string $enum, ?string $value): ?string
    {
        $case = $value === null ? null : $enum::tryFrom($value);

        return $case !== null && method_exists($case, 'label') ? $case->label() : null;
    }
}
