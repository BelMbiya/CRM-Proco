<?php

namespace App\Domain\Ticket;

use App\Domain\Shared\HasLabel;

/**
 * Actions qui font évoluer le statut d'un ticket. L'assignation n'en fait pas partie :
 * c'est une opération distincte (elle ne fait passer que « nouveau » à « assigné »).
 */
enum TicketTransition: string implements HasLabel
{
    case Start = 'start';
    case WaitForCustomer = 'wait_for_customer';
    case WaitForThirdParty = 'wait_for_third_party';
    case Resume = 'resume';
    case Resolve = 'resolve';
    case Reopen = 'reopen';
    case Close = 'close';
    case Cancel = 'cancel';

    public function label(): string
    {
        return match ($this) {
            self::Start => 'Démarrer le traitement',
            self::WaitForCustomer => 'Mettre en attente du client',
            self::WaitForThirdParty => 'Mettre en attente d\'un tiers',
            self::Resume => 'Reprendre le traitement',
            self::Resolve => 'Résoudre',
            self::Reopen => 'Rouvrir',
            self::Close => 'Clore',
            self::Cancel => 'Annuler',
        };
    }

    /**
     * Motif obligatoire (ou note de résolution pour Resolve) : trace écrite des décisions.
     */
    public function requiresReason(): bool
    {
        return in_array($this, [self::Cancel, self::WaitForCustomer, self::WaitForThirdParty, self::Reopen, self::Resolve], true);
    }
}
