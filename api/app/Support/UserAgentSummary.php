<?php

namespace App\Support;

/**
 * Résumé lisible d'un user-agent (navigateur + système) pour l'écran « Sessions actives ».
 * Volontairement minimal et sans dépendance : il sert à reconnaître ses appareils,
 * pas à des statistiques fines. L'ordre des tests compte (Edge et Opera contiennent « Chrome »).
 */
final readonly class UserAgentSummary
{
    private const BROWSERS = [
        'Edge' => '/Edg(e|A|iOS)?\//',
        'Opera' => '/OPR\/|Opera/',
        'Firefox' => '/Firefox\/|FxiOS\//',
        'Chrome' => '/Chrome\/|CriOS\//',
        'Safari' => '/Version\/[\d.]+.*Safari\//',
    ];

    private const PLATFORMS = [
        'iOS' => '/iPhone|iPad|iPod/',
        'Android' => '/Android/',
        'Windows' => '/Windows NT/',
        'macOS' => '/Mac OS X|Macintosh/',
        'Linux' => '/Linux|X11/',
    ];

    private function __construct(
        public string $browser,
        public string $platform,
    ) {}

    public static function parse(?string $userAgent): self
    {
        $userAgent ??= '';

        return new self(
            self::match(self::BROWSERS, $userAgent),
            self::match(self::PLATFORMS, $userAgent),
        );
    }

    /**
     * @param  array<string, string>  $patterns
     */
    private static function match(array $patterns, string $userAgent): string
    {
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $name;
            }
        }

        return 'Inconnu';
    }
}
