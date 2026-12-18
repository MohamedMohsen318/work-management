<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Sprint;
use Illuminate\Foundation\Http\FormRequest;

class MoveStalledTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('moveStalled', $this->route('task')) ?? false;
    }

    public function destination(): ?Sprint
    {
        $id = $this->validated('sprint_id');

        return $id === null ? null : Sprint::query()->findOrFail($id);
    }

    protected function prepareForValidation(): void
    {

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
