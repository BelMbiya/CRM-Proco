<?php

namespace App\Domain\Ticket;

use App\Domain\Shared\HasLabel;

/** Canal par lequel la plainte est arrivée. */
enum TicketChannel: string implements HasLabel
{
    case Phone = 'phone';
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case WalkIn = 'walk_in';
    case Other = 'other';

    /** Le client est en ligne avec l'agent à l'ouverture du ticket : l'ouverture vaut première réponse. */
    public function isLiveConversation(): bool
    {
        return $this === self::Phone;
    }

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Téléphone',
            self::Email => 'E-mail',
            self::Whatsapp => 'WhatsApp',
            self::WalkIn => 'Accueil physique',
            self::Other => 'Autre',
        };
    }
}
