<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\UserAgentSummary;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sessions actives d'un utilisateur (driver de session `database`, table indexée par user_id).
 *
 * Sécurité : l'identifiant brut d'une session EST le secret du cookie. Il n'est jamais exposé :
 * l'API manipule une empreinte HMAC (clé de l'application), inutilisable pour se connecter.
 * La recherche se fait toujours parmi les sessions de l'utilisateur courant (pas de BOLA).
 */
class UserSessions
{
    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * @return Collection<int, array{id: string, browser: string, platform: string, ip_address: string|null, last_active_at: string, is_current: bool}>
     */
    public function list(User $user, ?string $currentSessionId): Collection
    {
        return $this->rows($user)
            ->map(function (object $row) use ($currentSessionId): array {
                $agent = UserAgentSummary::parse($row->user_agent);

                return [
                    'id' => self::publicId($row->id),
                    'browser' => $agent->browser,
                    'platform' => $agent->platform,
                    'ip_address' => $row->ip_address,
                    'last_active_at' => Carbon::createFromTimestamp($row->last_activity)->toIso8601String(),
                    'is_current' => $currentSessionId !== null && hash_equals($row->id, $currentSessionId),
                ];
            })
            ->sortByDesc(fn (array $session) => [$session['is_current'], $session['last_active_at']])
            ->values();
    }

    /**
     * Identifiant brut correspondant à une empreinte publique, parmi les sessions de l'utilisateur.
     */
    public function resolve(User $user, string $publicId): ?string
    {
        return $this->rows($user)
            ->first(fn (object $row) => hash_equals(self::publicId($row->id), $publicId))
            ?->id;
    }

    public function delete(string $rawId): void
    {
        $this->table()->where('id', $rawId)->delete();
    }

    public static function publicId(string $rawId): string
    {
        return substr(hash_hmac('sha256', $rawId, (string) config('app.key')), 0, 32);
    }

    /**
     * Sessions non expirées (dernière activité dans la durée de vie configurée).
     *
     * @return Collection<int, object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int}>
     */
    private function rows(User $user): Collection
    {
        $threshold = now()->subMinutes((int) config('session.lifetime'))->getTimestamp();

        /** @var Collection<int, object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int}> */
        return $this->table()
            ->where('user_id', $user->getKey())
            ->where('last_activity', '>=', $threshold)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    private function table(): Builder
    {
        return $this->db->table((string) config('session.table', 'sessions'));
    }
}
