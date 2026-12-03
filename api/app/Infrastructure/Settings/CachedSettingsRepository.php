<?php

namespace App\Infrastructure\Settings;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;

/**
 * Decorator : ajoute un cache permanent devant n'importe quel SettingsRepository.
 * Les paramètres sont lus à chaque requête (marque, fuseau…) mais modifiés rarement :
 * zéro requête SQL en lecture courante.
 *
 * Invalidation : immédiate ET après le commit. Sans la seconde, une requête concurrente
 * pourrait relire l'ancien état (transaction pas encore validée) et le remettre en cache.
 */
class CachedSettingsRepository implements SettingsRepository
{
    public const CACHE_KEY = 'crm:settings:v1';

    public function __construct(
        private readonly SettingsRepository $inner,
        private readonly Cache $cache,
    ) {}

    /**
     * Auto-réparation : un cache écrit par une version qui ne connaissait pas tous les paramètres
     * (ex. délais SLA ajoutés en phase 2) ou corrompu est ignoré puis réécrit. Sans cela, le
     * cache permanent masquerait les nouveaux paramètres jusqu'à un vidage manuel.
     */
    public function all(): array
    {
        $cached = $this->cache->get(self::CACHE_KEY);

        if (is_array($cached) && self::isComplete($cached)) {
            /** @var array<string, mixed> $cached */
            return $cached;
        }

        $fresh = $this->inner->all();
        $this->cache->forever(self::CACHE_KEY, $fresh);

        return $fresh;
    }

    public function get(Setting $setting): mixed
    {
        return $this->all()[$setting->value];
    }

    public function put(array $values, ?User $actor): void
    {
        $this->inner->put($values, $actor);

        $this->forget();
        DB::afterCommit(fn () => $this->forget());
    }

    /**
     * @param  array<mixed>  $values
     */
    private static function isComplete(array $values): bool
    {
        foreach (Setting::cases() as $setting) {
            if (! array_key_exists($setting->value, $values)) {
                return false;
            }
        }

        return true;
    }

    private function forget(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }
}
