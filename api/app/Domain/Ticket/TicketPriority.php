<?php

namespace App\Domain\Ticket;

use App\Domain\Shared\HasLabel;

enum TicketPriority: string implements HasLabel
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Basse',
            self::Normal => 'Normale',
            self::High => 'Haute',
            self::Critical => 'Critique',
        };
    }
}
