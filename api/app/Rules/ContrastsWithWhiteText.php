<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * La couleur primaire sert de fond aux boutons à texte blanc : le contraste doit atteindre
 * 4,5:1 (WCAG 2.2 AA, texte normal), sinon le texte devient illisible pour une partie des agents.
 */
final class ContrastsWithWhiteText implements ValidationRule
{
    public const MINIMUM_RATIO = 4.5;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^#[0-9A-Fa-f]{6}$/', $value) !== 1) {
            return; // le format est vérifié par une autre règle
        }

        $ratio = self::contrastWithWhite($value);

        if ($ratio < self::MINIMUM_RATIO) {
            $fail(sprintf(
                'Cette couleur est trop claire pour du texte blanc (contraste %.2f:1, minimum %.1f:1).',
                $ratio,
                self::MINIMUM_RATIO,
            ));
        }
    }

    /**
     * Rapport de contraste WCAG entre la couleur et le blanc (luminance relative du blanc = 1).
     */
    public static function contrastWithWhite(string $hex): float
    {
        return (1.0 + 0.05) / (self::relativeLuminance($hex) + 0.05);
    }

    private static function relativeLuminance(string $hex): float
    {
        [$r, $g, $b] = array_map(
            function (string $channel): float {
                $c = hexdec($channel) / 255;

                return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            },
            str_split(substr($hex, 1), 2),
        );

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
