<?php

namespace App\Exceptions\Http;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Erreur métier typée RFC 9457 : un `type` dédié permet au front de réagir précisément
 * (ex. rediriger vers l'enrôlement 2FA) sans analyser un message texte.
 */
class ProblemException extends HttpException
{
    public function __construct(
        int $status,
        public readonly string $slug,
        public readonly string $title,
        ?string $detail = null,
        /** @var array<string, mixed> Membres d'extension RFC 9457 (ex. ressource en conflit). */
        public readonly array $extensions = [],
    ) {
        parent::__construct($status, $detail ?? $title);
    }

    public static function invalidQueryParameter(string $detail): self
    {
        return new self(400, 'invalid-query-parameter', 'Paramètre de requête invalide.', $detail);
    }

    public static function lastSuperAdmin(): self
    {
        return new self(
            409,
            'last-super-admin',
            'Dernier super administrateur.',
            'Cette opération retirerait le dernier super administrateur actif.',
        );
    }

    public static function ticketModified(int $currentVersion): self
    {
        return new self(
            412,
            'ticket-modified',
            'Le ticket a été modifié entre-temps.',
            'Un autre utilisateur vient de modifier ce ticket. Rechargez-le avant de recommencer.',
            ['current_version' => $currentVersion],
        );
    }

    public static function ticketAlreadyAssigned(): self
    {
        return new self(
            409,
            'ticket-already-assigned',
            'Ticket déjà pris en charge.',
            'Un autre agent vient de prendre ce ticket.',
        );
    }

    public static function twoFactorEnrollmentRequired(): self
    {
        return new self(
            403,
            'two-factor-enrollment-required',
            'Double authentification requise.',
            'Votre rôle exige l\'activation de la double authentification avant d\'accéder au CRM.',
        );
    }
}
