<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class DisableTwoFactorRequest extends FormRequest
{
    /**
     * Interdit pour un rôle qui exige la 2FA (contrôlé avant même le mot de passe).
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && ! $user->requiresTwoFactor();
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password:web'],
        ];
    }
}
