<?php

/*
 * US-3.3 — Campagnes d'appels : commanditaire, période, questionnaire figé, équipes affectées,
 * règles de relance et machine à états Brouillon → Active ⇄ En pause → Terminée → Archivée.
 */

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\QuestionnaireVersion;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\QuestionnaireManager;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function publishedVersion(?string $name = null): QuestionnaireVersion
{
    $author = User::query()->first() ?? userWithRole('supervisor');
    $questionnaire = app(QuestionnaireManager::class)->create($author, $name ?? 'Questionnaire '.Str::random(8), null);
    $draft = $questionnaire->draft()->sole();
    app(QuestionnaireManager::class)->publish($author, $questionnaire, $draft->lock_version);

    return $draft->fresh();
}

function campaignPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Campagne RNPS Detractor — mars 2026',
        'sponsor' => 'Vodacom Congo',
        'period_label' => 'Mars 2026',
        'starts_on' => '2026-11-23',
        'ends_on' => '2026-12-15',
        'questionnaire_version_id' => publishedVersion()->ulid,
        'team_ids' => [test()->team->ulid],
        'max_attempts' => 3,
        'retry_delay_minutes' => 120,
        'call_window' => ['start' => '08:00', 'end' => '17:00'],
    ], $overrides);
}

function campaignTransition(array $campaign, string $transition): TestResponse
{
    return test()->postJson("/v1/campaigns/{$campaign['id']}/transitions", ['transition' => $transition, 'version' => $campaign['version']]);
}

function switchTo(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

beforeEach(function () {
    $this->team = Team::factory()->create(['name' => 'Sortants']);
    $this->supervisor = signedInMember($this->team, 'supervisor');
});

describe('conception', function () {
    it('crée une campagne en brouillon avec son questionnaire figé et ses équipes', function () {
        $this->postJson('/v1/campaigns', campaignPayload())
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'draft')
            ->assertJsonPath('data.sponsor', 'Vodacom Congo')
            ->assertJsonPath('data.questionnaire.number', 1)
            ->assertJsonPath('data.teams.0.id', $this->team->ulid)
            ->assertJsonPath('data.call_window', ['start' => '08:00', 'end' => '17:00'])
            ->assertJsonPath('data.allowed_transitions.0.value', 'activate');

        expect(AuditLog::query()->where('action', 'campaign.created')->exists())->toBeTrue();
    });

    it('🛡️ refuse un brouillon de questionnaire (seule une version publiée part en campagne)', function () {
        $draft = app(QuestionnaireManager::class)->create($this->supervisor, 'Brouillon', null)->draft()->sole();

        $this->postJson('/v1/campaigns', campaignPayload(['questionnaire_version_id' => $draft->ulid]))
            ->assertUnprocessable()->assertJsonValidationErrors('questionnaire_version_id');
    });

    it('🛡️ refuse des règles incohérentes (dates, plage horaire, relances)', function () {
        $this->postJson('/v1/campaigns', campaignPayload(['starts_on' => '2026-12-20', 'ends_on' => '2026-12-01']))->assertJsonValidationErrors('ends_on');
        $this->postJson('/v1/campaigns', campaignPayload(['call_window' => ['start' => '18:00', 'end' => '08:00']]))->assertJsonValidationErrors('call_window.end');
        $this->postJson('/v1/campaigns', campaignPayload(['max_attempts' => 50]))->assertJsonValidationErrors('max_attempts');
    });

    it('🛡️ le statut ne s\'écrit jamais directement (mass assignment)', function () {
        $this->postJson('/v1/campaigns', campaignPayload(['status' => 'active']))->assertJsonValidationErrors('status');
    });
});

describe('machine à états', function () {
    it('parcourt Brouillon → Active ⇄ En pause → Terminée → Archivée', function () {
        $campaign = $this->postJson('/v1/campaigns', campaignPayload())->json('data');

        $campaign = campaignTransition($campaign, 'activate')->assertOk()->assertJsonPath('data.status.value', 'active')->json('data');
        expect(collect($campaign['allowed_transitions'])->pluck('value')->all())->toEqualCanonicalizing(['pause', 'complete']);

        $campaign = campaignTransition($campaign, 'pause')->assertOk()->assertJsonPath('data.status.value', 'paused')->json('data');
        $campaign = campaignTransition($campaign, 'resume')->assertOk()->assertJsonPath('data.status.value', 'active')->json('data');
        $campaign = campaignTransition($campaign, 'complete')->assertOk()->assertJsonPath('data.status.value', 'completed')->json('data');
        campaignTransition($campaign, 'archive')->assertOk()->assertJsonPath('data.status.value', 'archived');
    });

    it('refuse une transition impossible depuis l\'état courant (409)', function () {
        $campaign = $this->postJson('/v1/campaigns', campaignPayload())->json('data');

        campaignTransition($campaign, 'archive')->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'invalid-campaign-transition'));
    });

    it('ne lance pas une campagne incomplète et dit ce qui manque', function () {
        $campaign = $this->postJson('/v1/campaigns', campaignPayload(['team_ids' => []]))->assertCreated()->json('data');

        campaignTransition($campaign, 'activate')->assertStatus(409)->assertJsonPath('missing', ['teams']);
    });

    it('⚡ deux actions simultanées sur la même version : la seconde reçoit 412', function () {
        $campaign = $this->postJson('/v1/campaigns', campaignPayload())->json('data');

        campaignTransition($campaign, 'activate')->assertOk();
        campaignTransition($campaign, 'activate')->assertStatus(412);
    });
});

describe('modification', function () {
    it('en cours de campagne : réglages modifiables, questionnaire figé', function () {
        $campaign = campaignTransition($this->postJson('/v1/campaigns', campaignPayload())->json('data'), 'activate')->json('data');

        $campaign = $this->patchJson("/v1/campaigns/{$campaign['id']}", ['name' => 'RNPS — vague 2', 'max_attempts' => 4, 'version' => $campaign['version']])
            ->assertOk()->assertJsonPath('data.max_attempts', 4)->json('data');

        $this->patchJson("/v1/campaigns/{$campaign['id']}", ['questionnaire_version_id' => publishedVersion('Autre')->ulid, 'version' => $campaign['version']])
            ->assertUnprocessable()->assertJsonValidationErrors('questionnaire_version_id');
    });

    it('une campagne terminée ne se modifie plus (409)', function () {
        $campaign = campaignTransition(campaignTransition($this->postJson('/v1/campaigns', campaignPayload())->json('data'), 'activate')->json('data'), 'complete')->json('data');

        $this->patchJson("/v1/campaigns/{$campaign['id']}", ['name' => 'Renommée', 'version' => $campaign['version']])->assertStatus(409);
    });

    it('verrou optimiste : une modification sur une version périmée reçoit 412', function () {
        $campaign = $this->postJson('/v1/campaigns', campaignPayload())->json('data');
        $this->patchJson("/v1/campaigns/{$campaign['id']}", ['name' => 'Vague A', 'version' => $campaign['version']])->assertOk();

        $this->patchJson("/v1/campaigns/{$campaign['id']}", ['name' => 'Vague B', 'version' => $campaign['version']])->assertStatus(412);
    });

    it('supprime un brouillon, jamais une campagne lancée', function () {
        $draft = $this->postJson('/v1/campaigns', campaignPayload())->json('data');
        $this->deleteJson("/v1/campaigns/{$draft['id']}")->assertNoContent();
        expect(Campaign::query()->count())->toBe(0);

        $active = campaignTransition($this->postJson('/v1/campaigns', campaignPayload(['name' => 'Autre']))->json('data'), 'activate')->json('data');
        $this->deleteJson("/v1/campaigns/{$active['id']}")->assertStatus(409);
    });
});

describe('visibilité', function () {
    it('l\'agent ne voit que les campagnes lancées de son équipe', function () {
        $active = campaignTransition($this->postJson('/v1/campaigns', campaignPayload())->json('data'), 'activate')->json('data');
        $draft = $this->postJson('/v1/campaigns', campaignPayload(['name' => 'Brouillon']))->json('data');
        $other = Team::factory()->create();
        $foreign = campaignTransition($this->postJson('/v1/campaigns', campaignPayload(['name' => 'Autre équipe', 'team_ids' => [$other->ulid]]))->json('data'), 'activate')->json('data');

        $agent = userWithRole('agent', ['team_id' => $this->team->id]);
        switchTo($agent);

        $ids = collect($this->getJson('/v1/campaigns')->assertOk()->json('data'))->pluck('id')->all();
        expect($ids)->toBe([$active['id']]);

        $this->getJson("/v1/campaigns/{$active['id']}")->assertOk()->assertJsonPath('data.allowed_transitions', []);
        $this->getJson("/v1/campaigns/{$draft['id']}")->assertNotFound();
        $this->getJson("/v1/campaigns/{$foreign['id']}")->assertNotFound();
    });

    it('🛡️ l\'agent ne crée, ne modifie ni ne pilote aucune campagne', function () {
        $campaign = campaignTransition($this->postJson('/v1/campaigns', campaignPayload())->json('data'), 'activate')->json('data');
        switchTo(userWithRole('agent', ['team_id' => $this->team->id]));

        $this->postJson('/v1/campaigns', campaignPayload(['name' => 'Pirate']))->assertForbidden();
        $this->patchJson("/v1/campaigns/{$campaign['id']}", ['name' => 'Pirate', 'version' => $campaign['version']])->assertForbidden();
        campaignTransition($campaign, 'pause')->assertForbidden();
    });

    it('filtre par statut pour le pilotage', function () {
        campaignTransition($this->postJson('/v1/campaigns', campaignPayload())->json('data'), 'activate');
        $this->postJson('/v1/campaigns', campaignPayload(['name' => 'Brouillon']));

        $this->getJson('/v1/campaigns?filter[status]=draft')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Brouillon');
        $this->getJson('/v1/campaigns?filter[status]=nimporte')->assertUnprocessable();
    });
});
