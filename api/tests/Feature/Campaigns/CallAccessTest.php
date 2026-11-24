<?php

/*
 * Accès au poste d'appel, piloté par le serveur : la fiche d'une campagne dit POURQUOI on ne
 * peut pas appeler (hors équipe, campagne à l'arrêt) et QUAND les appels ouvrent (dates, plage
 * horaire). L'interface n'invente aucune règle : avant ce correctif, le bouton disparaissait
 * sans explication et un agent découvrait le refus seulement en cliquant « Appel suivant ».
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

function accessCampaign(User $owner, Team $team, array $values = []): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Accès '.Str::random(6), null);
    $draft = $questionnaire->draft()->sole();
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray(['questions' => [
        ['key' => 'consent', 'type' => 'single_choice', 'label' => 'Accord ?', 'options' => [['key' => 'oui', 'label' => 'Oui']]],
    ]]), $draft->lock_version);
    $manager->publish($owner, $questionnaire, $draft->lock_version + 1);

    $campaign = app(CampaignManager::class)->create($owner, array_merge([
        'name' => 'Campagne '.Str::random(6),
        'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
        'starts_on' => '2026-11-20',
        'ends_on' => '2026-12-31',
        'call_window_start' => '08:00',
        'call_window_end' => '17:00',
    ], $values), [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

function accessAs(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function calling(Campaign $campaign): array
{
    return test()->getJson("/v1/campaigns/{$campaign->ulid}")->assertOk()->json('data.calling');
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create(['name' => 'Service client']);
    $this->admin = userWithRole('super-admin');
    enableTwoFactor($this->admin);
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
    enableTwoFactor($this->agent);
});

describe('qui peut appeler', function () {
    it('un agent d\'une équipe affectée peut appeler, dans la plage', function () {
        $campaign = accessCampaign($this->admin, $this->team);
        accessAs($this->agent);

        expect(calling($campaign))->toBe(['access' => null, 'window' => 'open', 'opens_at' => null])
            ->and($this->getJson("/v1/campaigns/{$campaign->ulid}")->json('data.can_call'))->toBeTrue();
    });

    it('un administrateur hors des équipes de la campagne sait pourquoi il n\'a pas le poste d\'appel', function () {
        $campaign = accessCampaign($this->admin, $this->team);
        accessAs($this->admin);

        expect(calling($campaign)['access'])->toBe('not_in_team')
            ->and($this->getJson("/v1/campaigns/{$campaign->ulid}")->json('data.can_call'))->toBeFalse();
    });

    it('campagne en pause : personne n\'appelle, raison donnée', function () {
        $campaign = accessCampaign($this->admin, $this->team);
        app(CampaignManager::class)->transition($this->admin, $campaign, CampaignTransition::Pause, $campaign->version);
        accessAs($this->agent);

        expect(calling($campaign)['access'])->toBe('not_active');
    });
});

describe('quand les appels ouvrent (fuseau de l\'entreprise)', function () {
    it('avant la date de début : ouverture le premier jour à l\'heure de début', function () {
        $campaign = accessCampaign($this->admin, $this->team, ['starts_on' => '2026-11-29']);
        accessAs($this->agent);

        expect(calling($campaign))->toMatchArray(['window' => 'not_started'])
            ->and(CarbonImmutable::parse(calling($campaign)['opens_at'])->equalTo(CarbonImmutable::parse('2026-11-29 08:00', 'Africa/Kinshasa')))->toBeTrue();
    });

    it('avant l\'heure : ouverture aujourd\'hui ; après l\'heure : demain', function () {
        $campaign = accessCampaign($this->admin, $this->team);
        accessAs($this->agent);

        $this->travelTo(CarbonImmutable::parse('2026-11-24 07:15', 'Africa/Kinshasa'));
        expect(calling($campaign)['window'])->toBe('outside_hours')
            ->and(CarbonImmutable::parse(calling($campaign)['opens_at'])->equalTo(CarbonImmutable::parse('2026-11-24 08:00', 'Africa/Kinshasa')))->toBeTrue();

        $this->travelTo(CarbonImmutable::parse('2026-11-24 17:00', 'Africa/Kinshasa'));
        expect(calling($campaign)['window'])->toBe('outside_hours')
            ->and(CarbonImmutable::parse(calling($campaign)['opens_at'])->equalTo(CarbonImmutable::parse('2026-11-25 08:00', 'Africa/Kinshasa')))->toBeTrue();
    });

    it('le dernier jour après l\'heure, puis après la date de fin : terminé, plus d\'ouverture', function () {
        $campaign = accessCampaign($this->admin, $this->team, ['ends_on' => '2026-11-24']);
        accessAs($this->agent);

        $this->travelTo(CarbonImmutable::parse('2026-11-24 18:00', 'Africa/Kinshasa'));
        expect(calling($campaign))->toBe(['access' => null, 'window' => 'ended', 'opens_at' => null]);

        $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00', 'Africa/Kinshasa'));
        expect(calling($campaign)['window'])->toBe('ended');
    });

    it('même règle que le poste d\'appel : « Appel suivant » refusé hors plage, accepté dedans', function () {
        $campaign = accessCampaign($this->admin, $this->team, ['starts_on' => '2026-11-29']);
        accessAs($this->agent);

        $this->postJson("/v1/campaigns/{$campaign->ulid}/calls/next")->assertStatus(409)
            ->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'outside-call-window'));

        $this->travelTo(CarbonImmutable::parse('2026-11-30 09:00', 'Africa/Kinshasa'));
        $this->postJson("/v1/campaigns/{$campaign->ulid}/calls/next")->assertOk();
    });
});
