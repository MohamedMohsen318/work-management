<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Common behaviour of the GET filter forms: always authorised, translated attribute names, empty strings dropped. */
abstract class BaseFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('requests.attributes');
    }

    /** @return array<string, mixed> only the filters that were actually provided */
    public function filters(): array
    {
        return array_filter($this->validated(), fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);
    }
}
