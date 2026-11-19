<?php

namespace App\Data\Auth;

use SensitiveParameter;

/**
 * DTO immuable des identifiants de connexion.
 * `login` accepte l'e-mail ou le username (normalisé en minuscules).
 * Le mot de passe est marqué #[SensitiveParameter] : il n'apparaît jamais dans une trace d'erreur.
 */
final readonly class LoginCredentials
{
    public string $login;

    public function __construct(
        string $login,
        #[SensitiveParameter] public string $password,
        public string $ip,
    ) {
        $this->login = mb_strtolower(trim($login));
    }
}
