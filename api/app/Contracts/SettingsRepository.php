<?php

namespace App\Contracts;

use App\Enums\Setting;
use App\Models\User;

/**
 * Accès aux paramètres de l'instance. Implémentations :
 *  - EloquentSettingsRepository (PostgreSQL) ;
 *  - CachedSettingsRepository (Decorator) — celle injectée partout.
 */
interface SettingsRepository
{
    /**
     * Toutes les valeurs (valeur par défaut pour une clé jamais modifiée).
     *
     * @return array<string, mixed>
     */
    public function all(): array;

    public function get(Setting $setting): mixed;

    /**
     * @param  array<string, mixed>  $values  clé publique => valeur normalisée
     */
    public function put(array $values, ?User $actor): void;
}
