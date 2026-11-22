<?php

namespace App\Domain\Campaign;

enum CampaignTransition: string
{
    case Activate = 'activate';
    case Pause = 'pause';
    case Resume = 'resume';
    case Complete = 'complete';
    case Archive = 'archive';

    public function label(): string
    {
        return match ($this) {
            self::Activate => 'Lancer',
            self::Pause => 'Mettre en pause',
            self::Resume => 'Reprendre',
            self::Complete => 'Terminer',
            self::Archive => 'Archiver',
        };
    }
}
