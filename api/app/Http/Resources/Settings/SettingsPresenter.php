<?php

namespace App\Http\Resources\Settings;

use App\Enums\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Mise en forme des paramètres pour l'API (le chemin interne du logo devient une URL publique).
 */
final class SettingsPresenter
{
    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function full(array $settings): array
    {
        $public = $settings;
        unset($public[Setting::LogoPath->value]);

        return $public + ['logo_url' => self::logoUrl($settings)];
    }

    /**
     * Sous-ensemble public (page de connexion, sans authentification).
     *
     * @param  array<string, mixed>  $settings
     * @return array{company_name: mixed, primary_color: mixed, logo_url: string|null}
     */
    public static function branding(array $settings): array
    {
        return [
            'company_name' => $settings[Setting::CompanyName->value],
            'primary_color' => $settings[Setting::PrimaryColor->value],
            'logo_url' => self::logoUrl($settings),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function logoUrl(array $settings): ?string
    {
        $path = $settings[Setting::LogoPath->value] ?? null;

        return is_string($path) ? Storage::disk('public_images')->url($path) : null;
    }
}
