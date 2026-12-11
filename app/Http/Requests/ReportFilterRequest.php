<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Support\ReportFilters;
use Illuminate\Validation\Rule;

class ReportFilterRequest extends BaseFilterRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'status' => ['nullable', 'string', 'max:40'],
            'sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
            'compare_sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.report');
    }

    public function toFilters(): ReportFilters
    {
        return ReportFilters::fromArray($this->filters());
    }
}
