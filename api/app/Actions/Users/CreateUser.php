<?php

namespace App\Actions\Users;

use App\Data\Users\InviteUserData;
use App\Data\Users\TemporaryPassword;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Crée un compte avec un mot de passe temporaire, à changer à la première connexion (aucun
 * e-mail). Tout ou rien : compte, rôle et audit dans une seule transaction. Le mot de passe en
 * clair n'est rendu qu'une fois à l'administrateur, jamais stocké ni journalisé.
 */
class CreateUser
{
    public function __construct(
        private readonly IssueTemporaryPassword $passwords,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{0: User, 1: TemporaryPassword}
     */
    public function handle(User $actor, InviteUserData $data): array
    {
        return DB::transaction(function () use ($actor, $data): array {
            $user = new User;
            $user->forceFill([
                'name' => $data->name,
                'username' => $data->username,
                'email' => $data->email,
                'is_active' => true,
            ]);
            $temporary = $this->passwords->apply($user);
            $user->assignRole($data->role->value);

            $this->audit->record(
                'user.created',
                target: $user,
                changes: ['after' => ['name' => $user->name, 'username' => $user->username, 'email' => $user->email, 'role' => $data->role->value]],
                actor: $actor,
            );

            return [$user, $temporary];
        }, attempts: 3);
    }
}
