<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function credentials(): array
    {
        return [
            'email' => $this->string('email')->lower()->toString(),
            'password' => $this->string('password')->toString(),
        ];
    }

    public function remember(): bool
    {
        return $this->boolean('remember');
    }
}
