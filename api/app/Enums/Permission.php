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

    // Clients
    case CustomersView = 'customers.view';
    case CustomersCreate = 'customers.create';
    case CustomersUpdate = 'customers.update';

    // Tickets
    case TicketsView = 'tickets.view';
    case TicketsViewAll = 'tickets.view-all';
    case TicketsCreate = 'tickets.create';
    case TicketsComment = 'tickets.comment';
    case TicketsTransition = 'tickets.transition';
    case TicketsAssign = 'tickets.assign';
    case TicketsExport = 'tickets.export';

    // Référentiels
    case CategoriesManage = 'categories.manage';
    case TeamsManage = 'teams.manage';

    // Campagnes d'appels sortants (phase 3)
    case CampaignsView = 'campaigns.view';
    case CampaignsManage = 'campaigns.manage';
    case CampaignsCall = 'campaigns.call';
    case CampaignsExport = 'campaigns.export';

    // Exploitation (phase 4)
    case SystemMonitor = 'system.monitor';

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
            self::CustomersView => 'Voir les clients',
            self::CustomersCreate => 'Créer des fiches clients',
            self::CustomersUpdate => 'Modifier les fiches clients',
            self::TicketsView => 'Voir les tickets de son équipe',
            self::TicketsViewAll => 'Voir les tickets de toutes les équipes',
            self::TicketsCreate => 'Créer des tickets',
            self::TicketsComment => 'Commenter les tickets',
            self::TicketsTransition => 'Faire évoluer le statut des tickets',
            self::TicketsAssign => 'Assigner les tickets à un autre agent',
            self::TicketsExport => 'Exporter les tickets (Excel)',
            self::CategoriesManage => 'Gérer les catégories de plaintes',
            self::TeamsManage => 'Gérer les équipes',
            self::CampaignsView => 'Voir les campagnes d\'appels',
            self::CampaignsManage => 'Concevoir les questionnaires et gérer les campagnes',
            self::CampaignsCall => 'Passer les appels d\'une campagne',
            self::CampaignsExport => 'Exporter les résultats des campagnes',
            self::SystemMonitor => 'Superviser le système (santé, métriques, sauvegardes)',
        };
    }

    public static function moduleLabel(string $module): string
    {
        return match ($module) {
            'users' => 'Utilisateurs',
            'roles' => 'Rôles et permissions',
            'audit' => 'Journal d\'audit',
            'settings' => 'Paramètres',
            'customers' => 'Clients',
            'tickets' => 'Tickets',
            'categories' => 'Catégories',
            'teams' => 'Équipes',
            'campaigns' => 'Campagnes d\'appels',
            'system' => 'Système',
            default => ucfirst($module),
        };
    }

    /**
     * Permissions de consultation (rôle Qualité) : `*.view` et la vue sur toutes les équipes.
     *
     * @return list<self>
     */
    public static function readOnly(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $p) => str_ends_with($p->value, '.view') || $p === self::TicketsViewAll,
        ));
    }
}
