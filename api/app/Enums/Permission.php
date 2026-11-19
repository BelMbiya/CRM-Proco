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

    public function label(): string
    {
        return match ($this) {
            self::UsersView => 'Voir les utilisateurs',
            self::UsersCreate => 'Inviter des utilisateurs',
            self::UsersUpdate => 'Modifier les utilisateurs',
            self::UsersDeactivate => 'Activer ou désactiver des utilisateurs',
            self::UsersSessionsRevoke => 'Fermer les sessions d\'un utilisateur',
            self::RolesView => 'Voir les rôles et permissions',
            self::RolesManage => 'Modifier les permissions des rôles',
            self::AuditView => 'Consulter le journal d\'audit',
            self::SettingsView => 'Voir les paramètres',
            self::SettingsManage => 'Modifier les paramètres',
        };
    }

    public static function moduleLabel(string $module): string
    {
        return match ($module) {
            'users' => 'Utilisateurs',
            'roles' => 'Rôles et permissions',
            'audit' => 'Journal d\'audit',
            'settings' => 'Paramètres',
            default => ucfirst($module),
        };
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
