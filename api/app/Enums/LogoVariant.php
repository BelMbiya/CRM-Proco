<?php

namespace App\Enums;

/**
 * Images de marque de l'instance : logo de chaque thème, et icône de l'onglet du navigateur (favicon).
 */
enum LogoVariant: string
{
    case Light = 'light';
    case Dark = 'dark';
    case Icon = 'icon';

    public function setting(): Setting
    {
        return match ($this) {
            self::Light => Setting::LogoPath,
            self::Dark => Setting::LogoDarkPath,
            self::Icon => Setting::FaviconPath,
        };
    }

    public function filePrefix(): string
    {
        return match ($this) {
            self::Light => 'logo-',
            self::Dark => 'logo-dark-',
            self::Icon => 'icon-',
        };
    }
}
