<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Services\Reports\ReportFilters;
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
            'category' => ['nullable', Rule::enum(TicketCategory::class)],
            'priority' => ['nullable', Rule::enum(Priority::class)],
            'status' => ['nullable', 'string', 'max:40'],
            'sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
            'compare_sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
            // Phase 7: the kind dimension and the cluster dimension, each independent of the other.
            'kind' => ['nullable', 'string', Rule::in(ReportFilters::KINDS)],
            'cluster' => ['nullable', 'string', 'max:20'],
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
