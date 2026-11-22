<?php

namespace App\Domain\Campaign;

/**
 * Machine à états d'une campagne (US-3.3) — transitions et gardes CENTRALISÉES :
 *
 *   Brouillon ──lancer──▶ Active ◀──reprendre── En pause
 *                          │  └──mettre en pause──▶ ┘ │
 *                          └──terminer──▶ Terminée ◀──terminer
 *                                            └──archiver──▶ Archivée
 *
 * Variante « table de transitions » du pattern State : chaque état déclare ses transitions
 * sortantes ; les gardes (prêt à lancer) sont évaluées ici et nulle part ailleurs. L'API expose
 * les transitions permises : l'interface n'invente aucune règle.
 */
final class CampaignLifecycle
{
    /** @var array<string, array<string, CampaignStatus>> */
    private const TRANSITIONS = [
        'draft' => ['activate' => CampaignStatus::Active],
        'active' => ['pause' => CampaignStatus::Paused, 'complete' => CampaignStatus::Completed],
        'paused' => ['resume' => CampaignStatus::Active, 'complete' => CampaignStatus::Completed],
        'completed' => ['archive' => CampaignStatus::Archived],
        'archived' => [],
    ];

    public static function target(CampaignStatus $from, CampaignTransition $transition): ?CampaignStatus
    {
        return self::TRANSITIONS[$from->value][$transition->value] ?? null;
    }

    /**
     * @return list<CampaignTransition>
     */
    public static function available(CampaignStatus $from): array
    {
        return array_map(
            fn (string $transition) => CampaignTransition::from($transition),
            array_keys(self::TRANSITIONS[$from->value]),
        );
    }

    /**
     * Ce qui manque pour lancer (ou relancer) une campagne.
     *
     * @return list<'questionnaire'|'teams'>
     */
    public static function missingToRun(bool $hasPublishedQuestionnaire, int $teamsCount): array
    {
        return array_values(array_filter([
            $hasPublishedQuestionnaire ? null : 'questionnaire',
            $teamsCount > 0 ? null : 'teams',
        ]));
    }
}
