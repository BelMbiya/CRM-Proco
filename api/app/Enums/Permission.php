<?php

namespace App\Enums;

/**
 * Permissions fines, nommées `{module}.{action}`.
 * Toute nouvelle permission est ajoutée ici puis synchronisée par RolesAndPermissionsSeeder.
 */
enum Permission: string
{
    // Utilisateurs
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDeactivate = 'users.deactivate';
    case UsersSessionsRevoke = 'users.sessions-revoke';

    // Rôles et permissions
    case RolesView = 'roles.view';
    case RolesManage = 'roles.manage';

    // Audit
    case AuditView = 'audit.view';

    // Paramètres entreprise
    case SettingsView = 'settings.view';
    case SettingsManage = 'settings.manage';

    public function module(): string
    {
        return explode('.', $this->value)[0];
    }

    /**
     * @return list<self>
     */
    public static function readOnly(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $p) => str_ends_with($p->value, '.view'),
        ));
    }
}
