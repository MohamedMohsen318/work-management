<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SprintStatus;
use App\Models\Sprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Sprint::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:5', 'max:120', Rule::unique('sprints', 'name')->where('team_id', $this->input('team_id'))],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'goal' => ['required', 'string', 'min:15', 'max:1000'],
            'status' => ['required', Rule::in([SprintStatus::Planned->value, SprintStatus::Active->value])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /** Dates of a team's open sprints must not overlap. */
    public function after(): array
    {
        return [function ($validator): void {
            if ($validator->errors()->hasAny(['start_date', 'end_date', 'team_id'])) {
                return;
            }

            $overlap = Sprint::query()
                ->where('team_id', $this->input('team_id'))
                ->acceptingTasks()
                ->where('start_date', '<=', $this->input('end_date'))
                ->where('end_date', '>=', $this->input('start_date'))
                ->exists();

            if ($overlap) {
                $validator->errors()->add('start_date', __('requests.sprint')['start_date.overlap']);
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.sprint');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
