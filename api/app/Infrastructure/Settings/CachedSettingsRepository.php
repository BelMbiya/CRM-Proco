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

    public function all(): array
    {
        /** @var array<string, mixed> */
        return $this->cache->rememberForever(self::CACHE_KEY, fn () => $this->inner->all());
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

    private function forget(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }
}
