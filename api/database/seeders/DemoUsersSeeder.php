<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Comptes de démonstration pour le développement local (un par rôle).
 *
 * - Refuse de s'exécuter en production.
 * - Mot de passe lu dans DEMO_USERS_PASSWORD (api/.env, non versionné) : jamais en dur dans le code.
 *
 * Usage : php artisan db:seed --class=DemoUsersSeeder
 */
class DemoUsersSeeder extends Seeder
{
    private const USERS = [
        ['username' => 'superadmin.demo', 'name' => 'Sarah Kabeya', 'role' => Role::SuperAdmin],
        ['username' => 'admin.demo', 'name' => 'Patrick Mulumba', 'role' => Role::Admin],
        ['username' => 'superviseur.demo', 'name' => 'Grâce Ilunga', 'role' => Role::Supervisor],
        ['username' => 'agent.demo', 'name' => 'Awa Diallo', 'role' => Role::Agent],
        ['username' => 'qualite.demo', 'name' => 'Jean Tshibanda', 'role' => Role::Quality],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les comptes de démonstration sont interdits en production.');
        }

        $password = (string) config('crm.demo_users_password');

        if (mb_strlen($password) < 12) {
            throw new RuntimeException('Définissez DEMO_USERS_PASSWORD (12 caractères minimum) dans api/.env.');
        }

        foreach (self::USERS as $definition) {
            $user = User::query()->firstOrNew(['username' => $definition['username']]);
            $user->forceFill([
                'name' => $definition['name'],
                'email' => $definition['username'].'@proco.test',
                'password' => $password,
                'is_active' => true,
                'email_verified_at' => now(),
                'password_changed_at' => now(),
            ])->save();

            $user->syncRoles([$definition['role']->value]);
        }

        $this->command?->info('Comptes de démonstration prêts : '.implode(', ', array_column(self::USERS, 'username')).'.');
    }
}
