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

    /** The trimmed search text, '' when none was given. */
    public function term(): string
    {
        return trim((string) ($this->filters()['q'] ?? ''));
    }

    /** The search box lives in the header of every page: errors must show on the search page, not on the page we came from. */
    protected function getRedirectUrl(): string
    {
        return route('search');
    }
}
