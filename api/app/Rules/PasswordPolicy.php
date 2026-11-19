<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * Politique de mot de passe unique (US-0.4), utilisée partout où un mot de passe est défini.
 *  - 12 à 128 caractères (longueur > complexité, recommandations NIST SP 800-63B) ;
 *  - absent des fuites connues (HIBP, k-anonymat, délai 3 s, voir HibpPasswordVerifier) ;
 *  - ne contient ni le nom ni l'e-mail.
 */
final class PasswordPolicy
{
    /**
     * @return list<string|ValidationRule|Password>
     */
    public static function rules(?string $name = null, ?string $email = null): array
    {
        return [
            'required',
            'string',
            'confirmed',
            Password::min(12)->max(128)->uncompromised(),
            new NotSimilarToIdentity($name, $email),
        ];
    }
}
