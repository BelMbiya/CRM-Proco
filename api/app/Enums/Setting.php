<?php

namespace App\Enums;

use App\Domain\Customer\CustomerLanguages;
use App\Rules\ContrastsWithWhiteText;
use App\Rules\SlaSettingRules;

/**
 * Paramètres de l'instance : clé publique, valeur par défaut, règles de validation et normalisation.
 * Ajouter un paramètre = ajouter un cas ici (aucune autre modification de schéma).
 */
enum Setting: string
{
    case CompanyName = 'company_name';
    case PrimaryColor = 'primary_color';
    /** Couleur d'accent (halo des boutons) ; à défaut, la couleur principale. */
    case AccentColor = 'accent_color';
    case Timezone = 'timezone';
    case TicketReferencePrefix = 'ticket_reference_prefix';
    case LogoPath = 'logo_path';
    /** Logo du thème sombre (texte clair) ; à défaut, le logo principal. */
    case LogoDarkPath = 'logo_dark_path';
    /** Icône de l'onglet du navigateur (carrée) ; à défaut, l'icône neutre de l'application. */
    case FaviconPath = 'favicon_path';
    case BusinessHours = 'business_hours';
    case Holidays = 'holidays';
    case SlaTargets = 'sla_targets';
    case CustomerLanguages = 'customer_languages';

    public function default(): mixed
    {
        return match ($this) {
            self::CompanyName => (string) config('app.name', 'CRM'),
            self::PrimaryColor => '#1D4ED8',
            self::AccentColor => null,
            self::Timezone => 'UTC',
            self::TicketReferencePrefix => 'PRC',
            self::LogoPath => null,
            self::LogoDarkPath => null,
            self::FaviconPath => null,
            // Lun.–ven. 08:00–17:00, sam. 08:00–12:00, dim. fermé (validé avec le client).
            self::BusinessHours => [
                '1' => [['08:00', '17:00']], '2' => [['08:00', '17:00']], '3' => [['08:00', '17:00']],
                '4' => [['08:00', '17:00']], '5' => [['08:00', '17:00']], '6' => [['08:00', '12:00']], '7' => [],
            ],
            // Jours fériés légaux de la RDC (récurrents, « MM-JJ ») : modifiables par l'administration.
            self::Holidays => ['01-01', '01-04', '01-16', '01-17', '04-06', '05-01', '05-17', '06-30', '08-01', '08-02', '12-25'],
            // Minutes ouvrées : première réponse / résolution.
            self::SlaTargets => [
                'critical' => ['first_response' => 60, 'resolution' => 240],
                'high' => ['first_response' => 120, 'resolution' => 480],
                'normal' => ['first_response' => 240, 'resolution' => 1440],
                'low' => ['first_response' => 480, 'resolution' => 4320],
            ],
            self::CustomerLanguages => CustomerLanguages::defaults(),
        };
    }

    /**
     * Modifiable par PATCH /v1/settings (le logo a son propre point d'entrée).
     */
    public function isEditable(): bool
    {
        return ! in_array($this, [self::LogoPath, self::LogoDarkPath, self::FaviconPath], true);
    }

    /**
     * @return list<mixed>
     */
    public function rules(): array
    {
        return match ($this) {
            self::CompanyName => ['string', 'min:2', 'max:120'],
            self::PrimaryColor => ['string', 'regex:/^#[0-9A-Fa-f]{6}$/', new ContrastsWithWhiteText],
            self::AccentColor => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            self::Timezone => ['string', 'timezone:all'],
            self::TicketReferencePrefix => ['string', 'regex:/^[A-Z]{2,5}$/'],
            self::LogoPath, self::LogoDarkPath, self::FaviconPath => ['nullable', 'string'],
            self::BusinessHours => ['array', SlaSettingRules::businessHours()],
            self::Holidays => ['array', SlaSettingRules::holidays()],
            self::SlaTargets => ['array', SlaSettingRules::targets()],
            self::CustomerLanguages => ['array', CustomerLanguages::settingRule()],
        };
    }

    /**
     * Règles des éléments d'une liste structurée (clé relative => règles). Elles décrivent la forme
     * exacte du corps dans le contrat OpenAPI ; la règle qui fait foi reste celle de `rules()`.
     *
     * @return array<string, list<string>>
     */
    public function itemRules(): array
    {
        return match ($this) {
            self::CustomerLanguages => ['*' => ['array'], '*.code' => ['required', 'string'], '*.label' => ['required', 'string']],
            default => [],
        };
    }

    public function normalize(mixed $value): mixed
    {
        return match ($this) {
            self::CompanyName => trim((string) $value),
            self::PrimaryColor => strtoupper((string) $value),
            self::Holidays => array_values(array_unique(array_map('strval', (array) $value))),
            self::CustomerLanguages => CustomerLanguages::normalize($value),
            default => $value,
        };
    }

    /** Une valeur vide est légitime : aucun jour férié, ou pas de couleur d'accent (la principale sert alors). */
    public function allowsEmpty(): bool
    {
        return in_array($this, [self::Holidays, self::AccentColor], true);
    }

    /**
     * @return list<self>
     */
    public static function editable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isEditable()));
    }
}
