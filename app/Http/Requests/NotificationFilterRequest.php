<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\NotificationType;
use Illuminate\Validation\Rule;

class NotificationFilterRequest extends BaseFilterRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'read' => ['nullable', Rule::in(['unread', 'read'])],
            'type' => ['nullable', Rule::enum(NotificationType::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
