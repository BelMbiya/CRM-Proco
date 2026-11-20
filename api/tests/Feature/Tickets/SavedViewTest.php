<?php

/*
 * US-2.6 — Vues sauvegardées : retrouver ses filtres habituels en un clic, personnels ou
 * partagés à l'équipe (superviseur). Une vue ne transporte que des filtres : elle n'élargit
 * jamais la visibilité de celui qui l'ouvre (l'API de la file l'applique toujours).
 */

use App\Models\SavedView;
use App\Models\Team;

beforeEach(function () {
    $this->team = Team::factory()->create();
});

it('enregistre une vue personnelle et la liste', function () {
    signedInMember($this->team);

    $this->postJson('/v1/saved-views', ['name' => 'Mes critiques', 'query' => 'priority=critical&assignee=me'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Mes critiques')
        ->assertJsonPath('data.query', 'priority=critical&assignee=me')
        ->assertJsonPath('data.shared', false)
        ->assertJsonPath('data.owned', true);

    $this->getJson('/v1/saved-views')->assertOk()->assertJsonCount(1, 'data');
});

it('partage une vue à l\'équipe (superviseur) : les membres la voient, sans pouvoir la supprimer', function () {
    signedInMember($this->team, 'supervisor');
    $id = $this->postJson('/v1/saved-views', ['name' => 'Critiques non assignés', 'query' => 'priority=critical&assignee=none', 'shared' => true])
        ->assertCreated()->assertJsonPath('data.shared', true)->json('data.id');

    $this->flushSession();
    app('auth')->forgetGuards();
    signedInMember($this->team);
    $this->getJson('/v1/saved-views')->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.owned', false);
    $this->deleteJson("/v1/saved-views/{$id}")->assertNotFound();

    $this->flushSession();
    app('auth')->forgetGuards();
    signedInMember(Team::factory()->create());
    $this->getJson('/v1/saved-views')->assertJsonCount(0, 'data');
});

it('🛡️ réserve le partage aux superviseurs', function () {
    signedInMember($this->team);

    $this->postJson('/v1/saved-views', ['name' => 'Équipe', 'query' => 'status=open', 'shared' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('shared');
});

it('supprime sa propre vue', function () {
    signedInMember($this->team);
    $id = $this->postJson('/v1/saved-views', ['name' => 'Temporaire', 'query' => 'status=all'])->json('data.id');

    $this->deleteJson("/v1/saved-views/{$id}")->assertNoContent();
    expect(SavedView::query()->count())->toBe(0);
});

it('🛡️ n\'accepte que des filtres connus et refuse un doublon de nom', function (array $payload, string $field) {
    signedInMember($this->team);
    $this->postJson('/v1/saved-views', ['name' => 'Existante', 'query' => 'status=open'])->assertCreated();

    $this->postJson('/v1/saved-views', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'paramètre inconnu' => [['name' => 'X', 'query' => 'status=open&admin=1'], 'query'],
    'requête trop longue' => [['name' => 'X', 'query' => 'q='.str_repeat('a', 600)], 'query'],
    'nom en double' => [['name' => 'EXISTANTE', 'query' => 'status=all'], 'name'],
    'nom vide' => [['name' => ' ', 'query' => 'status=all'], 'name'],
]);

it('🛡️ limite le nombre de vues par utilisateur', function () {
    signedInMember($this->team);
    foreach (range(1, 30) as $i) {
        $this->postJson('/v1/saved-views', ['name' => "Vue {$i}", 'query' => 'status=open'])->assertCreated();
    }

    $this->postJson('/v1/saved-views', ['name' => 'Vue 31', 'query' => 'status=open'])->assertUnprocessable();
});
