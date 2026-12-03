<?php

namespace App\Exceptions\Http;

use App\Domain\Campaign\CampaignStatus;
use App\Domain\Campaign\CampaignTransition;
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

    public static function questionnaireModified(int $currentLockVersion): self
    {
        return new self(
            412,
            'questionnaire-modified',
            'Le questionnaire a été modifié entre-temps.',
            'Quelqu\'un vient d\'enregistrer ou de publier ce brouillon. Rechargez-le avant de recommencer.',
            ['current_lock_version' => $currentLockVersion],
        );
    }

    public static function questionnaireNoDraft(): self
    {
        return new self(409, 'questionnaire-no-draft', 'Aucun brouillon en cours.', 'Ce questionnaire n\'a pas de brouillon : créez-en un pour le modifier.');
    }

    public static function questionnaireDraftExists(): self
    {
        return new self(409, 'questionnaire-draft-exists', 'Un brouillon existe déjà.', 'Modifiez le brouillon en cours ou abandonnez-le.');
    }

    public static function questionnaireNeverPublished(): self
    {
        return new self(409, 'questionnaire-never-published', 'Aucune version publiée.', 'Ce brouillon est la seule version : publiez-le ou archivez le questionnaire.');
    }

    public static function campaignModified(int $currentVersion): self
    {
        return new self(
            412,
            'campaign-modified',
            'La campagne a été modifiée entre-temps.',
            'Quelqu\'un vient de modifier cette campagne. Rechargez-la avant de recommencer.',
            ['current_version' => $currentVersion],
        );
    }

    public static function invalidCampaignTransition(CampaignStatus $from, CampaignTransition $transition): self
    {
        return new self(
            409,
            'invalid-campaign-transition',
            'Action impossible dans l\'état actuel.',
            "« {$transition->label()} » n'est pas possible pour une campagne « {$from->label()} ».",
        );
    }

    /**
     * @param  list<string>  $missing
     */
    public static function campaignNotReady(array $missing): self
    {
        $labels = ['questionnaire' => 'une version publiée du questionnaire', 'teams' => 'au moins une équipe'];

        return new self(
            409,
            'campaign-not-ready',
            'Campagne incomplète.',
            'Pour lancer la campagne, il manque : '.implode(', ', array_map(fn ($m) => $labels[$m] ?? $m, $missing)).'.',
            ['missing' => $missing],
        );
    }

    public static function campaignClosed(): self
    {
        return new self(409, 'campaign-closed', 'Campagne terminée.', 'Une campagne terminée ou archivée ne se modifie plus.');
    }

    public static function campaignAlreadyLaunched(): self
    {
        return new self(409, 'campaign-already-launched', 'Campagne déjà lancée.', 'Seul un brouillon peut être supprimé : terminez puis archivez la campagne.');
    }

    public static function campaignNotRunning(): self
    {
        return new self(409, 'campaign-not-running', 'Campagne à l\'arrêt.', 'Cette campagne n\'est pas active : aucun appel n\'est proposé.');
    }

    public static function outsideCallWindow(string $start, string $end): self
    {
        return new self(
            409,
            'outside-call-window',
            'Hors de la plage d\'appel.',
            "Les appels de cette campagne se passent de {$start} à {$end}, pendant ses dates.",
            ['window' => ['start' => $start, 'end' => $end]],
        );
    }

    public static function callNotReserved(): self
    {
        return new self(
            409,
            'call-not-reserved',
            'Appel non réservé.',
            'Cet appel n\'est plus à votre nom (déjà enregistré, rendu ou repris après expiration). Passez à l\'appel suivant.',
        );
    }

    public static function callInProgress(): self
    {
        return new self(409, 'call-in-progress', 'Un appel est déjà ouvert.', 'Concluez ou rendez l\'appel en cours avant d\'en ouvrir un autre.');
    }

    public static function contactInProgress(): self
    {
        return new self(409, 'contact-in-progress', 'Numéro en cours d\'appel.', 'Un collègue appelle déjà ce numéro.');
    }

    public static function contactClosed(string $status): self
    {
        return new self(409, 'contact-closed', 'Numéro déjà traité.', "Ce numéro est clos dans cette campagne ({$status}) : il n'est plus rappelé.");
    }

    public static function contactExists(): self
    {
        return new self(409, 'contact-exists', 'Numéro déjà dans la liste.', 'Ce numéro figure déjà dans la liste de cette campagne.');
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

    public static function passwordChangeRequired(): self
    {
        return new self(
            403,
            'password-change-required',
            'Mot de passe à changer.',
            'Choisissez votre mot de passe personnel avant d\'accéder au CRM.',
        );
    }

    public static function passwordChangeNotRequired(): self
    {
        return new self(
            409,
            'password-change-not-required',
            'Aucun changement requis.',
            'Votre compte n\'utilise pas de mot de passe temporaire.',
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
