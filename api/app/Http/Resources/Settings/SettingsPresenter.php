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
        unset($public[Setting::LogoPath->value], $public[Setting::LogoDarkPath->value], $public[Setting::FaviconPath->value]);

        return $public + [
            'logo_url' => self::url($settings, Setting::LogoPath),
            'logo_dark_url' => self::url($settings, Setting::LogoDarkPath),
            'favicon_url' => self::url($settings, Setting::FaviconPath),
        ];
    }

    /**
     * Sous-ensemble public (page de connexion, sans authentification).
     *
     * @param  array<string, mixed>  $settings
     *                                          La liste des langues y figure : non sensible, utile partout (fiche client, concepteur, poste d'appel).
     * @return array{company_name: mixed, primary_color: mixed, accent_color: mixed, logo_url: string|null, logo_dark_url: string|null, favicon_url: string|null, customer_languages: mixed}
     */
    public static function branding(array $settings): array
    {
        return [
            'company_name' => $settings[Setting::CompanyName->value],
            'primary_color' => $settings[Setting::PrimaryColor->value],
            'accent_color' => $settings[Setting::AccentColor->value] ?? null,
            'logo_url' => self::url($settings, Setting::LogoPath),
            'logo_dark_url' => self::url($settings, Setting::LogoDarkPath),
            'favicon_url' => self::url($settings, Setting::FaviconPath),
            'customer_languages' => $settings[Setting::CustomerLanguages->value],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function url(array $settings, Setting $setting): ?string
    {
        $path = $settings[$setting->value] ?? null;

        return is_string($path) ? Storage::disk('public_images')->url($path) : null;
    }
}
