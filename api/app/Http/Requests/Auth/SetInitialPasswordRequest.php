<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Rules\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Choix du mot de passe à la première connexion : le temporaire en preuve, un nouveau conforme
 * à la politique et différent du temporaire.
 */
class SetInitialPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => [...PasswordPolicy::rules($user->name, $user->email), 'different:current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['password.different' => 'Choisissez un mot de passe différent du mot de passe temporaire.'];
    }
}
