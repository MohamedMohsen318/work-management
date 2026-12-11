<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $subject = $this->route('ticket') ?? $this->route('task');

        return $subject !== null && ($this->user()?->can('attach', $subject) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:51200', 'mimes:'.StoreTicketRequest::ALLOWED_FILES],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.attachment');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
