<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Priority;
use App\Models\Task;
use App\Services\Operations\Work\TaskTeamGuard;
use App\Services\Content\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    public function authorize(TaskTeamGuard $guard): bool
    {
        $user = $this->user();

        if (! ($user?->can('create', Task::class) ?? false)) {
            return false;
        }

        // A member creates tasks for their own team only. A missing / non-numeric team falls through to the normal validation error.
        if (is_numeric($this->input('team_id')) && ! $guard->canUseTeam($user, (int) $this->input('team_id'))) {
            return false;
        }

        // Adding a task to a sprint is for admins and project managers; everybody else creates it in the backlog.
        return ! filled($this->input('sprint_id')) || $user->can('plan', Task::class);
    }

    /** Assignees of a member's task must belong to the task's team (managers keep their freedom). @return list<callable> */
    public function after(TaskTeamGuard $guard): array
    {
        return [function (Validator $validator) use ($guard): void {
            if ($validator->errors()->has('team_id') || $validator->errors()->has('assignee_ids') || ! is_numeric($this->input('team_id'))) {
                return;
            }

            $foreign = $guard->foreignAssignees($this->user(), (int) $this->input('team_id'), Arr::wrap($this->input('assignee_ids', [])));

            if ($foreign !== []) {
                $validator->errors()->add('assignee_ids', __('task_scope.assignees_outside_team'));
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'checklist' => array_values(array_filter((array) $this->input('checklist', []), fn ($i): bool => is_string($i) && trim($i) !== '')),
            'links' => array_values(array_filter((array) $this->input('links', []), fn ($l): bool => is_string($l) && trim($l) !== '')),
            'sprint_id' => $this->input('sprint_id') ?: null,
            'description' => RichText::sanitizeInput($this->input('description')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'priority' => ['required', Rule::enum(Priority::class)],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'sprint_id' => ['nullable', 'integer', 'exists:sprints,id'],
            'points' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_draft' => ['nullable', 'boolean'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'assignee_ids' => ['nullable', 'array'],
            'assignee_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'checklist' => ['nullable', 'array', 'max:30'],
            'checklist.*' => ['string', 'max:255'],
            'links' => ['nullable', 'array', 'max:10'],
            'links.*' => ['url:http,https', 'max:2048'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:51200', 'mimes:'.StoreTicketRequest::ALLOWED_FILES],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.task');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
