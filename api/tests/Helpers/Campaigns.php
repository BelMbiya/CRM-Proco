<?php

/*
 * Aides partagées des tests de campagnes (poste d'appel, imports, bases d'appel).
 */

use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function deskCampaign(User $owner, Team $team, array $settings = []): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Q '.Str::random(6), null);
    $draft = $questionnaire->draft()->sole();
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray([
        'intro' => 'Bonjour {client.nom}, mon nom est {agent.prenom} pour {commanditaire}.',
        'questions' => [
            ['key' => 'consent', 'type' => 'single_choice', 'label' => 'Accord ?', 'required' => true,
                'options' => [['key' => 'yes', 'label' => 'Oui'], ['key' => 'no', 'label' => 'Non', 'action' => 'end_call']]],
            ['key' => 'reason', 'type' => 'short_text', 'label' => 'Raison', 'required' => true,
                'visible_if' => ['question' => 'consent', 'equals' => ['yes']]],
        ],
    ]), $draft->lock_version);
    $manager->publish($owner, $questionnaire, $draft->lock_version + 1);

    $campaign = app(CampaignManager::class)->create($owner, array_merge([
        'name' => 'Campagne '.Str::random(6),
        'sponsor' => 'Vodacom Congo',
        'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
        'max_attempts' => 2,
        'retry_delay_minutes' => 60,
    ], $settings), [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

function deskContact(Campaign $campaign, string $phone = '+243815698378', array $attributes = []): CampaignContact
{
    // Bases d'appel (US-B1) : le numéro rejoint la base de l'agent du test, s'il y en a un.
    $case = test()->target;
    $agent = property_exists($case, 'agent') && $case->agent instanceof User ? $case->agent->id : null;

    return CampaignContact::query()->create(array_merge(['campaign_id' => $campaign->id, 'phone' => $phone, 'name' => 'Kale', 'assigned_to' => $agent], $attributes));
}

function deskAs(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function nextCall(Campaign $campaign): TestResponse
{
    return test()->postJson("/v1/campaigns/{$campaign->ulid}/calls/next");
}

function finishCall(Campaign $campaign, string $contact, array $payload): TestResponse
{
    return test()->postJson("/v1/campaigns/{$campaign->ulid}/calls/{$contact}/outcome", array_merge([
        'started_at' => now()->subMinutes(4)->toIso8601String(),
        'answers' => [],
    ], $payload));
}

function importCampaign(User $owner, Team $team, bool $launch = false): Campaign
{
    $questionnaire = app(QuestionnaireManager::class)->create($owner, 'Q '.Str::random(6), null);
    app(QuestionnaireManager::class)->publish($owner, $questionnaire, 1);
    $version = $questionnaire->versions()->sole();

    $campaign = app(CampaignManager::class)->create($owner, ['name' => 'Campagne '.Str::random(6), 'questionnaire_version_id' => $version->id], [$team->ulid]);

    return $launch ? app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1) : $campaign;
}

function csvUpload(string $content, string $name = 'liste.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}
