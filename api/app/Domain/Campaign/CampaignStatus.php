<?php

namespace App\Domain\Campaign;

enum CampaignStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Active => 'Active',
            self::Paused => 'En pause',
            self::Completed => 'Terminée',
            self::Archived => 'Archivée',
        };
    }

    /** Statuts où la campagne est visible des agents (elle a été lancée et n'est pas close). */
    public function isRunning(): bool
    {
        return in_array($this, [self::Active, self::Paused], true);
    }

    /** Réglages modifiables (nom, relances, équipes…) : avant la clôture. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Active, self::Paused], true);
    }

    /** Le questionnaire n'est interchangeable qu'avant le premier appel. */
    public function allowsQuestionnaireChange(): bool
    {
        return $this === self::Draft;
    }
}
