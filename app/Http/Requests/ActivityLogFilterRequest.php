<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SprintActivityAction;
use App\Enums\TaskActivityAction;
use App\Enums\TicketActivityAction;
use App\Enums\UserEventAction;
use Illuminate\Validation\Rule;

class ActivityLogFilterRequest extends BaseFilterRequest
{
    public const SUBJECT_TYPES = ['ticket', 'task', 'sprint', 'user'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Every action name the four tables can hold; the value is the same in all of them (paper 2.6.1).
            'event' => ['nullable', Rule::in($this->actions())],
            'causer_id' => ['nullable', 'integer', 'exists:users,id'],
            'subject_type' => ['nullable', Rule::in(self::SUBJECT_TYPES)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    /** @return list<string> */
    private function actions(): array
    {
        return array_values(array_unique(array_merge(
            TicketActivityAction::values(),
            TaskActivityAction::values(),
            SprintActivityAction::values(),
            UserEventAction::values(),
        )));
    }
}
