<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use Illuminate\Validation\Rule;

class TaskFilterRequest extends BaseFilterRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'sprint' => ['nullable', 'string', 'max:20'], // sprint id or the literal "backlog"
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['integer', 'exists:users,id'],
            'due' => ['nullable', Rule::in(['overdue', 'today', 'week'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
