<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ActivityEvent;
use Illuminate\Validation\Rule;

class ActivityLogFilterRequest extends BaseFilterRequest
{
    public const SUBJECT_TYPES = ['ticket', 'task', 'sprint', 'user'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'event' => ['nullable', Rule::enum(ActivityEvent::class)],
            'causer_id' => ['nullable', 'integer', 'exists:users,id'],
            'subject_type' => ['nullable', Rule::in(self::SUBJECT_TYPES)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }
}
