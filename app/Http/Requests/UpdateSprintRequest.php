<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Sprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('sprint')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $sprint = $this->route('sprint');

        return [
            'name' => ['required', 'string', 'min:5', 'max:120', Rule::unique('sprints', 'name')->where('team_id', $sprint->team_id)->ignore($sprint->id)],
            'goal' => ['required', 'string', 'min:15', 'max:1000'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    /** Dates of an open sprint must not overlap another open sprint of the same team (itself excluded). */
    public function after(): array
    {
        return [function ($validator): void {
            $sprint = $this->route('sprint');

            if ($sprint->status->isClosed() || $validator->errors()->hasAny(['start_date', 'end_date'])) {
                return;
            }

            // Dates the sprint already has are not re-checked, so a legacy overlap never blocks an unrelated edit.
            if ($sprint->start_date->toDateString() === $this->input('start_date') && $sprint->end_date->toDateString() === $this->input('end_date')) {
                return;
            }

            $overlap = Sprint::query()
                ->where('team_id', $sprint->team_id)
                ->whereKeyNot($sprint->getKey())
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
