<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionRevoker;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Change le mot de passe et révoque les autres sessions (la session courante est conservée).
 */
class ChangePassword
{
    public function __construct(
        private readonly SessionRevoker $sessions,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $user, #[SensitiveParameter] string $password, ?string $currentSessionId): void
    {
        DB::transaction(function () use ($user, $password, $currentSessionId): void {
            $user->forceFill([
                'password' => $password,
                'password_changed_at' => now(),
            ])->save();

            $revoked = $this->sessions->revokeOthers($user, $currentSessionId);

            $this->audit->record(
                'auth.password.changed',
                target: $user,
                metadata: ['revoked_sessions' => $revoked],
                actor: $user,
            );
        });
    }
}
