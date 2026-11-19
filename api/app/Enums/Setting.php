<?php

namespace App\Enums;

use App\Rules\ContrastsWithWhiteText;

/**
 * Paramètres de l'instance : clé publique, valeur par défaut, règles de validation et normalisation.
 * Ajouter un paramètre = ajouter un cas ici (aucune autre modification de schéma).
 */
enum Setting: string
{
    case CompanyName = 'company_name';
    case PrimaryColor = 'primary_color';
    case Timezone = 'timezone';
    case TicketReferencePrefix = 'ticket_reference_prefix';
    case LogoPath = 'logo_path';

    public function default(): mixed
    {
        return match ($this) {
            self::CompanyName => (string) config('app.name', 'CRM'),
            self::PrimaryColor => '#1D4ED8',
            self::Timezone => 'UTC',
            self::TicketReferencePrefix => 'PRC',
            self::LogoPath => null,
        };
    }

    /**
     * Modifiable par PATCH /v1/settings (le logo a son propre point d'entrée).
     */
    public function isEditable(): bool
    {
        return $this !== self::LogoPath;
    }

    /**
     * @return list<mixed>
     */
    public function rules(): array
    {
        return match ($this) {
            self::CompanyName => ['string', 'min:2', 'max:120'],
            self::PrimaryColor => ['string', 'regex:/^#[0-9A-Fa-f]{6}$/', new ContrastsWithWhiteText],
            self::Timezone => ['string', 'timezone:all'],
            self::TicketReferencePrefix => ['string', 'regex:/^[A-Z]{2,5}$/'],
            self::LogoPath => ['nullable', 'string'],
        };
    }

    public function normalize(mixed $value): mixed
    {
        return match ($this) {
            self::CompanyName => trim((string) $value),
            self::PrimaryColor => strtoupper((string) $value),
            default => $value,
        };
    }

    /**
     * @return list<self>
     */
    public static function editable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isEditable()));
    }
}
