<?php

namespace App\Data\Users;

use Carbon\CarbonImmutable;
use SensitiveParameter;

/**
 * Mot de passe temporaire en clair, rendu une seule fois à l'administrateur.
 */
final readonly class TemporaryPassword
{
    public function __construct(
        #[SensitiveParameter] public string $password,
        public CarbonImmutable $expiresAt,
    ) {}

    /**
     * @return array{temporary_password: string, temporary_password_expires_at: string}
     */
    public function toMeta(): array
    {
        return ['temporary_password' => $this->password, 'temporary_password_expires_at' => $this->expiresAt->toIso8601String()];
    }
}
