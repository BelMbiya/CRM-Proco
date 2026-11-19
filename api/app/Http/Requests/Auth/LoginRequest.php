<?php

namespace App\Http\Requests\Auth;

use App\Data\Auth\LoginCredentials;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // E-mail ou username.
            'login' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    public function toCredentials(): LoginCredentials
    {
        return new LoginCredentials(
            login: $this->string('login')->toString(),
            password: $this->string('password')->toString(),
            ip: (string) $this->ip(),
        );
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('login'))) {
            $this->merge(['login' => mb_strtolower(trim($this->input('login')))]);
        }
    }
}
