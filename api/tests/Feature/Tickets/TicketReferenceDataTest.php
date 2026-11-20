<?php

/*
 * Données de référence des écrans tickets : arbre des catégories (création) et équipes avec
 * leurs agents (assignation, filtres). Lecture seule ; l'administration relève de US-1.9.
 */

use App\Models\Team;
use App\Models\TicketCategory;
use Database\Seeders\TicketCategorySeeder;

describe('catégories', function () {
    it('renvoie l\'arbre des catégories actives, triées', function () {
        signedInMember(Team::factory()->create());
        $billing = TicketCategory::factory()->create(['name' => 'Facturation', 'position' => 1]);
        TicketCategory::factory()->childOf($billing)->create(['name' => 'Remboursement', 'position' => 2]);
        TicketCategory::factory()->childOf($billing)->create(['name' => 'Double prélèvement', 'position' => 1]);
        TicketCategory::factory()->childOf($billing)->inactive()->create(['name' => 'Ancienne']);
        TicketCategory::factory()->create(['name' => 'Réseau', 'position' => 0]);
        TicketCategory::factory()->inactive()->create(['name' => 'Désactivée']);

        $this->getJson('/v1/ticket-categories')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Réseau', 'Facturation'])
            ->assertJsonPath('data.1.children.*.name', ['Double prélèvement', 'Remboursement'])
            ->assertJsonPath('data.0.children', []);
    });

    it('🛡️ exige l\'accès aux tickets', function () {
        $user = signedInAdmin('agent');
        $user->syncRoles([]);

        $this->getJson('/v1/ticket-categories')->assertForbidden();
    });

    it('le seed des catégories génériques est idempotent', function () {
        $this->seed(TicketCategorySeeder::class);
        $count = TicketCategory::query()->count();
        $this->seed(TicketCategorySeeder::class);

        expect($count)->toBeGreaterThan(10)
            ->and(TicketCategory::query()->count())->toBe($count)
            ->and(TicketCategory::query()->whereNull('parent_id')->where('name', 'Facturation')->exists())->toBeTrue();
    });
});

describe('équipes', function () {
    it('liste les équipes actives et leurs membres capables de traiter des tickets', function () {
        $support = Team::factory()->create(['name' => 'Support']);
        signedInMember($support, 'supervisor');
        $agent = userWithRole('agent', ['team_id' => $support->id, 'name' => 'Awa Diallo']);
        userWithRole('agent', ['team_id' => $support->id, 'is_active' => false]);
        userWithRole('quality', ['team_id' => $support->id]);
        Team::factory()->create(['name' => 'Archivée', 'is_active' => false]);

        $response = $this->getJson('/v1/teams')->assertOk()->assertJsonPath('data.*.name', ['Support']);

        expect(collect($response->json('data.0.members'))->pluck('id'))->toContain($agent->ulid)
            ->and($response->json('data.0.members'))->toHaveCount(2); // l'agent et le superviseur connecté
    });

    it('🛡️ n\'expose ni e-mail ni identifiant interne des membres', function () {
        $team = Team::factory()->create();
        signedInMember($team);

        $member = $this->getJson('/v1/teams')->assertOk()->json('data.0.members.0');

        expect(array_keys($member))->toBe(['id', 'name', 'username']);
    });
});
