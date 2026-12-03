<?php

/*
 * Décision du 2026-11-20 : superviseur et qualité ne voient ni les rôles et permissions ni le
 * journal d'audit ; en revanche ils consultent, créent et modifient équipes et catégories.
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\Team;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

dataset('pilotes', ['supervisor', 'quality']);

it('n\'accorde plus rôles ni audit, mais les référentiels', function (string $role) {
    $names = Role::findByName($role)->permissions()->pluck('name')->all();

    expect($names)->not->toContain(PermissionEnum::RolesView->value)
        ->not->toContain(PermissionEnum::RolesManage->value)
        ->not->toContain(PermissionEnum::AuditView->value)
        ->toContain(PermissionEnum::TeamsManage->value)
        ->toContain(PermissionEnum::CategoriesManage->value);
})->with('pilotes');

it('🛡️ refuse le journal d\'audit et la matrice des rôles (403)', function (string $role) {
    signedInAdmin($role);

    $this->getJson('/v1/audit-logs')->assertForbidden();
    $this->getJson('/v1/roles')->assertForbidden();
    $this->getJson('/v1/permissions')->assertForbidden();
    $this->putJson('/v1/roles/agent/permissions', ['permissions' => ['audit.view']])->assertForbidden();
})->with('pilotes');

it('crée et modifie équipes et catégories', function (string $role) {
    signedInAdmin($role);

    $team = $this->postJson('/v1/admin/teams', ['name' => 'Facturation'])->assertCreated()->json('data.id');
    $this->patchJson("/v1/admin/teams/{$team}", ['name' => 'Facturation & litiges'])->assertOk();

    $category = $this->postJson('/v1/admin/ticket-categories', ['name' => 'Roaming'])->assertCreated()->json('data.id');
    $this->patchJson("/v1/admin/ticket-categories/{$category}", ['name' => 'Itinérance'])->assertOk();
})->with('pilotes');

it('l\'agent reste sans accès aux référentiels', function () {
    signedInAdmin('agent');

    $this->getJson('/v1/admin/teams')->assertForbidden();
    $this->postJson('/v1/admin/ticket-categories', ['name' => 'Pirate'])->assertForbidden();
});

describe('🛡️ hiérarchie dans la gestion des équipes', function () {
    it('un superviseur ne déplace pas un administrateur', function () {
        signedInAdmin('supervisor');
        $team = Team::factory()->create();
        $admin = userWithRole('admin');

        $this->putJson("/v1/admin/teams/{$team->ulid}/members", ['user_ids' => [$admin->ulid]])
            ->assertUnprocessable()->assertJsonValidationErrors('user_ids');
        expect($admin->fresh()->team_id)->toBeNull();
    });

    it('un superviseur ne retire pas un administrateur d\'une équipe', function () {
        signedInAdmin('supervisor');
        $team = Team::factory()->create();
        $admin = userWithRole('admin', ['team_id' => $team->id]);

        $this->putJson("/v1/admin/teams/{$team->ulid}/members", ['user_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('user_ids');
        expect($admin->fresh()->team_id)->toBe($team->id);
    });

    it('un superviseur gère librement agents et qualité', function () {
        signedInAdmin('supervisor');
        $team = Team::factory()->create();
        $agent = userWithRole('agent');
        $quality = userWithRole('quality');

        $this->putJson("/v1/admin/teams/{$team->ulid}/members", ['user_ids' => [$agent->ulid, $quality->ulid]])->assertOk();
        expect($agent->fresh()->team_id)->toBe($team->id);
    });

    it('la qualité ne désigne pas un superviseur de rang supérieur au sien', function () {
        signedInAdmin('quality');
        $supervisor = userWithRole('supervisor');

        $this->postJson('/v1/admin/teams', ['name' => 'Recouvrement', 'supervisor_id' => $supervisor->ulid])
            ->assertUnprocessable()->assertJsonValidationErrors('supervisor_id');
    });

    it('un administrateur garde tous les droits sur les équipes', function () {
        signedInAdmin('admin');
        $team = Team::factory()->create();
        $other = userWithRole('admin');

        $this->putJson("/v1/admin/teams/{$team->ulid}/members", ['user_ids' => [$other->ulid]])->assertOk();
    });
});

it('la migration applique la décision aux rôles déjà en base', function () {
    // Simule une base antérieure : anciennes permissions par défaut.
    $supervisor = Role::findByName(RoleEnum::Supervisor->value);
    $supervisor->givePermissionTo(PermissionEnum::AuditView->value);
    $supervisor->revokePermissionTo(PermissionEnum::TeamsManage->value);

    $migration = require database_path('migrations/2026_11_20_110000_restrict_supervisor_and_quality_roles.php');
    $migration->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $names = $supervisor->fresh()->permissions()->pluck('name')->all();
    expect($names)->not->toContain(PermissionEnum::AuditView->value)->toContain(PermissionEnum::TeamsManage->value);
});
