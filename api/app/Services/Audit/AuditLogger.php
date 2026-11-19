<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Point d'entrée unique pour écrire dans le journal d'audit.
 * Garantit le retrait des champs sensibles et le contexte réseau (IP, user-agent).
 */
class AuditLogger
{
    /**
     * Champs jamais écrits dans le journal, quel que soit le modèle.
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'token',
    ];

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Request $request,
    ) {}

    /**
     * @param  array{before?: array<string, mixed>, after?: array<string, mixed>}|null  $changes
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        ?Model $target = null,
        ?array $changes = null,
        array $metadata = [],
        ?User $actor = null,
    ): AuditLog {
        $actor ??= $this->currentUser();

        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target ? (string) $target->getRouteKey() : null,
            'changes' => $changes === null ? null : $this->sanitizeChanges($changes),
            'metadata' => $metadata === [] ? null : $this->strip($metadata),
            'ip_address' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 512) ?: null,
        ]);
    }

    private function currentUser(): ?User
    {
        $user = $this->auth->guard('web')->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function sanitizeChanges(array $changes): array
    {
        return array_map(
            fn ($side) => is_array($side) ? $this->strip($side) : $side,
            $changes,
        );
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function strip(array $values): array
    {
        return array_diff_key($values, array_flip(self::SENSITIVE_KEYS));
    }
}
