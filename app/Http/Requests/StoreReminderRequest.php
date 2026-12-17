<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $subject = $this->route('ticket') ?? $this->route('task');

        return $subject !== null && ($this->user()?->can('remind', $subject) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $subject = $this->route('ticket') ?? $this->route('task');

        // QA-01: a reminder must not hand an item to someone who cannot see it. The allowed list is built
        // from the submitted ids only (no scan of every user) and uses the item's own visibility rule.
        $requested = collect((array) $this->input('user_ids', []))
            ->filter(fn ($id): bool => is_numeric($id))
            ->map(fn ($id): int => (int) $id)
            ->unique()->values();

        $allowed = $subject === null || $requested->isEmpty()
            ? []
            : User::query()->active()->whereKey($requested->all())->get()
                ->filter(fn (User $user): bool => $subject->canBeSeenBy($user))
                ->map(fn (User $user): int => (int) $user->getKey())
                ->values()->all();

        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:50'],
            'user_ids.*' => ['integer', Rule::in($allowed)],
            'remind_at' => ['required', 'date', 'after:now'],
            'message' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.reminder');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
