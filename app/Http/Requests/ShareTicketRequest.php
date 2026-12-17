<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Creating (or replacing) the share link. The expiry is a day, today at the earliest; leaving it empty gives the
 * 90-day default, and "no expiry" is the owner's choice alone (Q-14b).
 */
class ShareTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('share', $this->route('ticket')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'never_expires' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('never_expires')) {
                    return;
                }

                if (! $this->user()?->can('shareWithoutExpiry', $this->route('ticket'))) {
                    $validator->errors()->add('never_expires', __('share.messages.never_expires_owner_only'));
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('share.messages');
    }
}
