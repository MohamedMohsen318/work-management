<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use Illuminate\Validation\Rule;

class TicketFilterRequest extends BaseFilterRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'category' => ['nullable', Rule::enum(TicketCategory::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'customer' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', Rule::in(TicketType::values())],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
