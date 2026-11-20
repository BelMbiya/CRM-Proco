<?php

namespace App\Enums;

/**
 * Rôles applicatifs. La valeur est le nom stocké par spatie/laravel-permission.
 */
enum Role: string
{
    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Supervisor = 'supervisor';
    case Agent = 'agent';
    case Quality = 'quality';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super administrateur',
            self::Admin => 'Administrateur',
            self::Supervisor => 'Superviseur',
            self::Agent => 'Agent',
            self::Quality => 'Qualité',
        };
    }

    /**
     * Rang hiérarchique : un utilisateur ne peut attribuer qu'un rôle de rang inférieur ou égal au sien.
     */
    public function rank(): int
    {
        return match ($this) {
            self::SuperAdmin => 100,
            self::Admin => 80,
            self::Supervisor => 60,
            self::Quality => 40,
            self::Agent => 20,
        };
    }

    public function requiresTwoFactor(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::Supervisor], true);
    }

    /**
     * @return list<Permission>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::SuperAdmin => Permission::cases(),
            self::Admin => array_values(array_filter(
                Permission::cases(),
                fn (Permission $p) => $p !== Permission::RolesManage,
            )),
            self::Supervisor => [
                Permission::UsersView,
                Permission::AuditView,
                ...self::agentPermissions(),
                Permission::TicketsAssign,
                Permission::TicketsExport,
            ],
            self::Quality => [...Permission::readOnly(), Permission::TicketsExport],
            self::Agent => self::agentPermissions(),
        };
    }

    /**
     * Socle du travail d'agent : clients et tickets de son équipe.
     *
     * @return list<Permission>
     */
    private static function agentPermissions(): array
    {
        return [
            Permission::CustomersView,
            Permission::CustomersCreate,
            Permission::CustomersUpdate,
            Permission::TicketsView,
            Permission::TicketsCreate,
            Permission::TicketsComment,
            Permission::TicketsTransition,
        ];
    }
}
