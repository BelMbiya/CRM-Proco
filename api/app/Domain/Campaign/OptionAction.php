<?php

namespace App\Domain\Campaign;

/**
 * Effet d'une réponse sur le déroulé de l'appel (comportements observés sur la campagne papier) :
 * « Non » termine l'entretien, « Me rappeler » planifie un rappel, « Autre préoccupation : Oui »
 * propose un ticket, « J'ai participé au sondage » marque le contact hors cible.
 */
enum OptionAction: string
{
    case EndCall = 'end_call';
    case Callback = 'callback';
    case CreateTicket = 'create_ticket';
    case OutOfTarget = 'out_of_target';

    public function label(): string
    {
        return match ($this) {
            self::EndCall => 'Terminer l\'appel',
            self::Callback => 'Planifier un rappel',
            self::CreateTicket => 'Proposer de créer un ticket',
            self::OutOfTarget => 'Marquer le contact hors cible',
        };
    }
}
