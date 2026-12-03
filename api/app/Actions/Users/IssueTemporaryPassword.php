<?php

namespace App\Actions\Users;

use App\Data\Users\TemporaryPassword;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionRevoker;
use App\Services\Users\TemporaryPasswordGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Réinitialisation par un administrateur : nouveau mot de passe temporaire, à changer à la
 * prochaine connexion. Les sessions du compte sont fermées et une invitation encore en attente
 * est supprimée (un seul moyen d'accès valable). Le mot de passe en clair n'est rendu qu'une fois,
 * jamais stocké ni journalisé.
 */
class IssueTemporaryPassword
{
    public const VALIDITY_HOURS = 72;

    public function __construct(
        private readonly TemporaryPasswordGenerator $generator,
        private readonly SessionRevoker $sessions,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, User $user): TemporaryPassword
    {
        return DB::transaction(function () use ($actor, $user): TemporaryPassword {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $temporary = $this->apply($locked);

            // Lien d'invitation encore en attente : supprimé, il ne doit plus ouvrir le compte.
            UserInvitation::query()->where('user_id', $locked->id)->whereNull('accepted_at')->delete();
            $revoked = $this->sessions->revokeAll($locked);

            $this->audit->record('user.password.reset', target: $locked, metadata: ['revoked_sessions' => $revoked], actor: $actor);

            return $temporary;
        }, attempts: 3);
    }

    /**
     * Pose un mot de passe temporaire sur le compte (sans l'enregistrer : l'appelant sauvegarde
     * dans sa transaction).
     */
    public function apply(User $user): TemporaryPassword
    {
        $temporary = new TemporaryPassword($this->generator->generate(), now()->addHours(self::VALIDITY_HOURS)->toImmutable());

        $user->forceFill([
            'password' => $temporary->password,
            'must_change_password' => true,
            'temporary_password_expires_at' => $temporary->expiresAt,
        ])->save();

        return $temporary;
    }
}
