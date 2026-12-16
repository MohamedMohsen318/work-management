<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Sprint;
use Illuminate\Foundation\Http\FormRequest;

/** Destination of a stalled task: a sprint id, or an empty value for "back to the backlog". */
class MoveStalledTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('moveStalled', $this->route('task')) ?? false;
    }

    /** The sprint the task goes to, or null for "back to the backlog". The id was validated with exists:sprints,id. */
    public function destination(): ?Sprint
    {
        $id = $this->validated('sprint_id');

        return $id === null ? null : Sprint::query()->findOrFail($id);
    }

    protected function prepareForValidation(): void
    {
        // Only normalise a field that was sent: a missing field must fail "present" instead of silently meaning "backlog".
        if ($this->has('sprint_id')) {
            $this->merge(['sprint_id' => $this->input('sprint_id') ?: null]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sprint_id' => ['present', 'nullable', 'integer', 'exists:sprints,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sprint_id.present' => __('task_area.request.sprint_present'),
            'sprint_id.exists' => __('task_area.request.sprint_invalid'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
