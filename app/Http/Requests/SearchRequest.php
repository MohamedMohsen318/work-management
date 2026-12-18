<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\SearchService;

class SearchRequest extends BaseFilterRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'min:'.SearchService::MIN_LENGTH, 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return (array) __('search.messages');
    }

    public function term(): string
    {
        return trim((string) ($this->filters()['q'] ?? ''));
    }

    protected function getRedirectUrl(): string
    {
        return route('search');
    }
}
