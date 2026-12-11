<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        $subject = $this->route('ticket') ?? $this->route('task');

        return $subject !== null && ($this->user()?->can('attach', $subject) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['url' => ['required', 'url:http,https', 'max:2048'], 'title' => ['nullable', 'string', 'max:120']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('requests.link');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }
}
