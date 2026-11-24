<?php

/*
 * US-3.5 — Poste d'appel : « Appel suivant » attribue un contact à un seul agent, le client est
 * reconnu, l'agent enregistre l'issue et les réponses ; relances et rappels suivent les règles.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Domain\Ticket\TicketStatus;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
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
    return CampaignContact::query()->create(array_merge(['campaign_id' => $campaign->id, 'phone' => $phone, 'name' => 'Kale'], $attributes));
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

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id, 'name' => 'Grâce Ilunga']);
    $this->campaign = deskCampaign($this->supervisor, $this->team);
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Esther Lemande']);
    enableTwoFactor($this->agent);
    deskAs($this->agent);
});

describe('appel suivant', function () {
    it('réserve un contact, reconnaît le client et prépare le script', function () {
        $customer = Customer::factory()->create(['name' => 'Kale Mbuyi']);
        CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => '+243815698378', 'is_primary' => true]);
        Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['customer_id' => $customer->id, 'team_id' => $this->team->id, 'subject' => 'Coupure internet']);
        deskContact($this->campaign);

        nextCall($this->campaign)
            ->assertOk()
            ->assertJsonPath('data.contact.phone', '+243815698378')
            ->assertJsonPath('data.contact.attempt', 1)
            ->assertJsonPath('data.customer.name', 'Kale Mbuyi')
            ->assertJsonPath('data.customer.tickets.0.subject', 'Coupure internet')
            ->assertJsonPath('data.variables.agent.prenom', 'Esther')
            ->assertJsonPath('data.variables.commanditaire', 'Vodacom Congo')
            ->assertJsonPath('data.variables.client.nom', 'Kale Mbuyi')
            ->assertJsonPath('data.questionnaire.definition.questions.0.key', 'consent');
    });

    it('redemander « appel suivant » reprend l\'appel en cours (rien n\'est perdu)', function () {
        deskContact($this->campaign);
        deskContact($this->campaign, '+243816205323');

        $first = nextCall($this->campaign)->json('data.contact.id');
        expect(nextCall($this->campaign)->json('data.contact.id'))->toBe($first);
    });

    it('⚡ deux agents ne reçoivent jamais le même numéro', function () {
        deskContact($this->campaign);
        deskContact($this->campaign, '+243816205323');
        $colleague = userWithRole('agent', ['team_id' => $this->team->id]);

        $mine = nextCall($this->campaign)->json('data.contact.id');
        deskAs($colleague);
        $theirs = nextCall($this->campaign)->json('data.contact.id');

        expect($theirs)->not->toBeNull()->not->toBe($mine);
        deskAs(userWithRole('agent', ['team_id' => $this->team->id]));
        nextCall($this->campaign)->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.reason', 'nothing_due');
    });

    it('une réservation abandonnée (onglet fermé) se libère après expiration', function () {
        deskContact($this->campaign);
        nextCall($this->campaign)->assertOk();

        $this->travel(31)->minutes();
        deskAs(userWithRole('agent', ['team_id' => $this->team->id]));

        nextCall($this->campaign)->assertOk()->assertJsonPath('data.contact.phone', '+243815698378');
    });

    it('hors de la plage d\'appel, rien n\'est proposé (409)', function () {
        deskContact($this->campaign);
        $this->travelTo(CarbonImmutable::parse('2026-11-23 20:00', 'Africa/Kinshasa'));

        nextCall($this->campaign)->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'outside-call-window'));
    });

    it('campagne en pause : pas d\'appel (409)', function () {
        deskContact($this->campaign);
        app(CampaignManager::class)->transition($this->supervisor, $this->campaign, CampaignTransition::Pause, $this->campaign->version);

        nextCall($this->campaign)->assertStatus(409);
    });
});

describe('fin d\'appel', function () {
    it('entretien abouti : issue, durée, agent et réponses enregistrés', function () {
        $contact = deskContact($this->campaign);
        nextCall($this->campaign);

        finishCall($this->campaign, $contact->ulid, ['outcome' => 'completed', 'answers' => ['consent' => 'yes', 'reason' => 'Pas reçu le SMS']])
            ->assertCreated()
            ->assertJsonPath('data.contact.status', 'completed');

        $attempt = CallAttempt::query()->sole();
        expect($attempt->agent_id)->toBe($this->agent->id)
            ->and($attempt->duration_seconds)->toBe(240)
            ->and($attempt->answers()->pluck('value', 'question_key')->all())->toEqual(['consent' => 'yes', 'reason' => 'Pas reçu le SMS']);
    });

    it('🛡️ réponses vérifiées contre la version figée (obligatoires, choix existants)', function () {
        $contact = deskContact($this->campaign);
        nextCall($this->campaign);

        finishCall($this->campaign, $contact->ulid, ['outcome' => 'completed', 'answers' => ['consent' => 'yes']])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.reason');
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'completed', 'answers' => ['consent' => 'peut-être']])
            ->assertJsonValidationErrors('answers.consent');
    });

    it('pas de réponse : relance après le délai, puis injoignable au bout des tentatives', function () {
        $contact = deskContact($this->campaign);

        nextCall($this->campaign);
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'no_answer'])->assertJsonPath('data.contact.status', 'pending');
        nextCall($this->campaign)->assertJsonPath('data', null)->assertJsonPath('meta.next_due_at', fn ($at) => $at !== null);

        $this->travel(61)->minutes();
        nextCall($this->campaign)->assertJsonPath('data.contact.attempt', 2);
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'busy'])->assertJsonPath('data.contact.status', 'exhausted');
    });

    it('rappel demandé : revient au même agent à l\'heure prévue, en priorité', function () {
        $contact = deskContact($this->campaign);
        deskContact($this->campaign, '+243816205323');
        nextCall($this->campaign);
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'callback', 'callback_at' => now()->addHour()->toIso8601String(), 'answers' => ['consent' => 'yes']])
            ->assertJsonPath('data.contact.status', 'callback');

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls/callbacks")->assertJsonPath('data.0.id', $contact->ulid);

        $this->travel(61)->minutes();
        nextCall($this->campaign)->assertJsonPath('data.contact.id', $contact->ulid);
    });

    it('rendre un contact sans l\'appeler ne consomme pas de tentative', function () {
        $contact = deskContact($this->campaign);
        nextCall($this->campaign);

        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$contact->ulid}/release")->assertNoContent();

        expect($contact->fresh()->status->value)->toBe('pending')->and($contact->fresh()->attempts)->toBe(0);
    });

    it('lie le ticket créé pendant l\'appel (visible de l\'agent seulement)', function () {
        $contact = deskContact($this->campaign);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
        $foreign = Ticket::factory()->create(['team_id' => Team::factory()->create()->id]);
        nextCall($this->campaign);

        finishCall($this->campaign, $contact->ulid, ['outcome' => 'refused', 'ticket_id' => $foreign->ulid])->assertJsonValidationErrors('ticket_id');
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'refused', 'ticket_id' => $ticket->ulid])->assertCreated();

        expect(CallAttempt::query()->sole()->ticket_id)->toBe($ticket->id);
    });
});

describe('🛡️ attaques', function () {
    it('seul l\'agent qui détient l\'appel peut le conclure ; pas de double envoi', function () {
        $contact = deskContact($this->campaign);
        nextCall($this->campaign);
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'refused'])->assertCreated();
        finishCall($this->campaign, $contact->ulid, ['outcome' => 'refused'])->assertStatus(409);

        $other = deskContact($this->campaign, '+243816205323');
        deskAs(userWithRole('agent', ['team_id' => $this->team->id]));
        nextCall($this->campaign);
        deskAs($this->agent);
        finishCall($this->campaign, $other->ulid, ['outcome' => 'refused'])->assertStatus(409);
    });

    it('un agent d\'une autre équipe ne voit pas la campagne (404)', function () {
        deskContact($this->campaign);
        deskAs(userWithRole('agent', ['team_id' => Team::factory()->create()->id]));

        nextCall($this->campaign)->assertNotFound();
    });

    it('la qualité ne passe pas d\'appels (403)', function () {
        deskAs(userWithRole('quality', ['team_id' => $this->team->id]));

        nextCall($this->campaign)->assertForbidden();
    });

    it('un contact d\'une autre campagne répond 404', function () {
        $other = deskCampaign($this->supervisor, $this->team);
        $contact = deskContact($other);

        finishCall($this->campaign, $contact->ulid, ['outcome' => 'refused'])->assertNotFound();
    });

    it('le statut, l\'agent ou la durée ne s\'écrivent jamais depuis le corps de la requête', function () {
        $contact = deskContact($this->campaign);
        nextCall($this->campaign);

        finishCall($this->campaign, $contact->ulid, ['outcome' => 'refused', 'agent_id' => 1, 'duration_seconds' => 99999, 'status' => 'completed'])
            ->assertUnprocessable();
    });
});
