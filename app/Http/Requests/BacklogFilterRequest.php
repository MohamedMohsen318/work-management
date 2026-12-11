<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Enums\TaskStatus;
use Illuminate\Validation\Rule;

class BacklogFilterRequest extends BaseFilterRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'assignee' => ['nullable', 'string', 'max:20'], // user id or "none"
            'due' => ['nullable', Rule::in(['overdue', 'today', 'week'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
