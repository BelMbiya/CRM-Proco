<?php

namespace App\Domain\Ticket;

use App\Domain\Shared\HasLabel;

enum TicketStatus: string implements HasLabel
{
    case New = 'new';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case WaitingCustomer = 'waiting_customer';
    case WaitingThirdParty = 'waiting_third_party';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouveau',
            self::Assigned => 'Assigné',
            self::InProgress => 'En cours',
            self::WaitingCustomer => 'En attente du client',
            self::WaitingThirdParty => 'En attente d\'un tiers',
            self::Resolved => 'Résolu',
            self::Closed => 'Clos',
            self::Cancelled => 'Annulé',
        };
    }

    /**
     * @return list<self> statuts encore « ouverts » (dans la file de travail)
     */
    public static function open(): array
    {
        return [self::New, self::Assigned, self::InProgress, self::WaitingCustomer, self::WaitingThirdParty];
    }
}
