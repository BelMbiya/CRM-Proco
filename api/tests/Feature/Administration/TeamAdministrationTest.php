<?php

/*
 * US-1.9 — Équipes : créer, nommer le superviseur, gérer les membres, désactiver.
 */

use App\Domain\Ticket\TicketStatus;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\Ticket;

beforeEach(fn () => signedInAdmin());

it('liste toutes les équipes avec superviseur et membres', function () {
    $team = Team::factory()->create(['name' => 'Support']);
    $supervisor = userWithRole('supervisor', ['team_id' => $team->id]);
    $team->forceFill(['supervisor_id' => $supervisor->id])->save();
    userWithRole('agent', ['team_id' => $team->id]);
    Team::factory()->create(['is_active' => false]);

    $this->getJson('/v1/admin/teams')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Support') // équipes actives d'abord
        ->assertJsonPath('data.0.supervisor.id', $supervisor->ulid)
        ->assertJsonCount(2, 'data.0.members')
        ->assertJsonPath('data.1.is_active', false);
});

it('crée une équipe et désigne son superviseur', function () {
    $supervisor = userWithRole('supervisor');

    $this->postJson('/v1/admin/teams', ['name' => 'Facturation', 'supervisor_id' => $supervisor->ulid])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Facturation')
        ->assertJsonPath('data.supervisor.id', $supervisor->ulid)
        ->assertJsonPath('data.is_active', true);

    expect(AuditLog::query()->where('action', 'team.created')->count())->toBe(1);
});

it('refuse un nom déjà pris (sans tenir compte de la casse)', function () {
    Team::factory()->create(['name' => 'Support']);

    $this->postJson('/v1/admin/teams', ['name' => 'SUPPORT'])->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('🛡️ refuse comme superviseur un compte qui ne peut pas assigner de tickets', function () {
    $agent = userWithRole('agent');

    $this->postJson('/v1/admin/teams', ['name' => 'X', 'supervisor_id' => $agent->ulid])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('supervisor_id');
});

it('remplace la liste des membres (un utilisateur n\'appartient qu\'à une équipe)', function () {
    $support = Team::factory()->create();
    $billing = Team::factory()->create();
    $stays = userWithRole('agent', ['team_id' => $support->id]);
    $leaves = userWithRole('agent', ['team_id' => $support->id]);
    $moves = userWithRole('agent', ['team_id' => $billing->id]);

    $this->putJson("/v1/admin/teams/{$support->ulid}/members", ['user_ids' => [$stays->ulid, $moves->ulid]])
        ->assertOk()
        ->assertJsonCount(2, 'data.members');

    expect($stays->fresh()?->team_id)->toBe($support->id)
        ->and($moves->fresh()?->team_id)->toBe($support->id)
        ->and($leaves->fresh()?->team_id)->toBeNull();

    $audit = AuditLog::query()->where('action', 'team.members-updated')->sole();
    expect($audit->metadata['added'])->toEqual([$moves->ulid])
        ->and($audit->metadata['removed'])->toEqual([$leaves->ulid]);
});

it('🛡️ refuse un membre inconnu ou désactivé', function () {
    $team = Team::factory()->create();
    $inactive = userWithRole('agent', ['is_active' => false]);

    $this->putJson("/v1/admin/teams/{$team->ulid}/members", ['user_ids' => [$inactive->ulid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user_ids.0');
});

it('renomme et désactive une équipe sans ticket ouvert', function () {
    $team = Team::factory()->create(['name' => 'Ancien nom']);
    Ticket::factory()->inStatus(TicketStatus::Closed)->create(['team_id' => $team->id]);

    $this->patchJson("/v1/admin/teams/{$team->ulid}", ['name' => 'Nouveau nom', 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.name', 'Nouveau nom')
        ->assertJsonPath('data.is_active', false);
});

it('🛡️ refuse de désactiver une équipe qui a encore des tickets ouverts (409)', function () {
    $team = Team::factory()->create();
    Ticket::factory()->create(['team_id' => $team->id]);

    $this->patchJson("/v1/admin/teams/{$team->ulid}", ['is_active' => false])
        ->assertStatus(409)
        ->assertJsonPath('type', config('crm.problem_base_uri').'/team-has-open-tickets')
        ->assertJsonPath('open_tickets', 1);

    expect($team->fresh()?->is_active)->toBeTrue();
});

it('🛡️ est réservée à la permission teams.manage', function () {
    $this->flushSession();
    app('auth')->forgetGuards();
    signedInAdmin('supervisor');

    $this->getJson('/v1/admin/teams')->assertForbidden();
    $this->postJson('/v1/admin/teams', ['name' => 'Pirate'])->assertForbidden();
});
