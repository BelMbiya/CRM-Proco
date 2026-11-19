<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuse un mot de passe qui contient l'identité de l'utilisateur (nom, e-mail, identifiant d'e-mail),
 * quelle que soit la casse ou la ponctuation : ce sont les premiers essais d'un attaquant.
 */
final class NotSimilarToIdentity implements ValidationRule
{
    private const MIN_TOKEN_LENGTH = 4;

    public function __construct(
        private readonly ?string $name,
        private readonly ?string $email,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $password = $this->normalize($value);

        foreach ($this->identityTokens() as $token) {
            if (str_contains($password, $token)) {
                $fail('Le mot de passe ne doit pas contenir votre nom ni votre adresse e-mail.');

                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function identityTokens(): array
    {
        $candidates = [$this->name, $this->email];

        $localPart = $this->email === null ? false : strstr($this->email, '@', true);

        if ($localPart !== false) {
            $candidates[] = $localPart;
        }

        return array_values(array_unique(array_filter(
            array_map(fn (?string $c) => $c === null ? '' : $this->normalize($c), $candidates),
            fn (string $token) => mb_strlen($token) >= self::MIN_TOKEN_LENGTH,
        )));
    }

    /**
     * Minuscules, sans accents ni séparateurs : « Awa.Diallo » et « awadiallo » sont équivalents.
     */
    private function normalize(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($ascii === false ? $value : $ascii));
    }
}
