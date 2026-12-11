<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SprintStatus;
use Illuminate\Validation\Rule;

class SprintFilterRequest extends BaseFilterRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(SprintStatus::class)],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
