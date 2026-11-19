<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Rules\PasswordPolicy;
use App\Rules\Username;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Amorçage : crée le premier Super Admin (aucune inscription publique n'existe).
 *
 * Sécurité :
 *  - refusé dès qu'un Super Admin actif existe (pas une porte dérobée pour en ajouter) ;
 *  - mot de passe saisi de façon masquée, jamais en argument (historique du shell, liste des processus) ;
 *  - même politique de mot de passe que l'API ; création tracée dans l'audit.
 * À la première connexion, l'activation de la 2FA est exigée.
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'crm:create-super-admin';

    protected $description = 'Crée le premier Super Admin du CRM (amorçage)';

    public function handle(AuditLogger $audit): int
    {
        if (User::query()->role(Role::SuperAdmin->value)->where('is_active', true)->exists()) {
            $this->components->error('Un Super Admin actif existe déjà. Utilisez l\'interface d\'administration pour inviter des utilisateurs.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->components->error('Cette commande est interactive : le mot de passe ne doit jamais être passé en argument.');

            return self::FAILURE;
        }

        $data = [
            'name' => trim(text('Nom complet', required: true)),
            'username' => mb_strtolower(trim(text('Identifiant (username)', required: true))),
            'email' => mb_strtolower(trim(text('Adresse e-mail', required: true))),
            'password' => password('Mot de passe', required: true),
            'password_confirmation' => password('Confirmez le mot de passe', required: true),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'username' => ['required', 'string', new Username, Rule::unique('users', 'username')],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')],
            'password' => PasswordPolicy::rules($data['name'], $data['email']),
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($data, $audit): User {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => $data['password'],
                'password_changed_at' => now(),
                'email_verified_at' => now(),
                'is_active' => true,
            ])->save();

            $user->assignRole(Role::SuperAdmin->value);

            $audit->record('user.super_admin_bootstrapped', target: $user, metadata: ['channel' => 'cli']);

            return $user;
        });

        $this->components->info("Super Admin « {$user->username} » créé. La double authentification sera exigée à la première connexion.");

        return self::SUCCESS;
    }
}
