<?php

/*
 * Poste d'appel, retours d'usage :
 *  1. L'agent saisit un numéro (le client en donne un autre, un numéro hors liste) : il est
 *     ajouté à la campagne et ouvert pour lui, avec les mêmes garde-fous qu'« Appel suivant ».
 *  2. L'agent retrouve l'historique de SES appels de la campagne ; le gestionnaire, tous.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\ContactStatus;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function dialCampaign(User $owner, Team $team): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Saisie '.Str::random(6), null);
    $draft = $questionnaire->draft()->sole();
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray(['questions' => [
        ['key' => 'consent', 'type' => 'single_choice', 'label' => 'Accord ?', 'options' => [['key' => 'oui', 'label' => 'Oui']]],
    ]]), $draft->lock_version);
    $manager->publish($owner, $questionnaire, $draft->lock_version + 1);

    $campaign = app(CampaignManager::class)->create($owner, [
        'name' => 'Campagne '.Str::random(6),
        'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
    ], [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

function dialAs(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function dial(Campaign $campaign, string $phone, ?string $name = null): TestResponse
{
    return test()->postJson("/v1/campaigns/{$campaign->ulid}/calls/dial", array_filter(['phone' => $phone, 'name' => $name]));
}

function dialFinish(Campaign $campaign, string $contact, string $outcome = 'completed'): void
{
    test()->postJson("/v1/campaigns/{$campaign->ulid}/calls/{$contact}/outcome", [
        'outcome' => $outcome,
        'answers' => $outcome === 'completed' ? ['consent' => 'oui'] : [],
        'started_at' => now()->subMinutes(2)->toIso8601String(),
    ])->assertCreated();
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    enableTwoFactor($this->supervisor);
    $this->campaign = dialCampaign($this->supervisor, $this->team);
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Awa Diallo']);
    enableTwoFactor($this->agent);
    $this->colleague = userWithRole('agent', ['team_id' => $this->team->id]);
    enableTwoFactor($this->colleague);
    dialAs($this->agent);
});

describe('saisir un numéro au poste d\'appel', function () {
    it('un numéro hors liste, saisi dans n\'importe quel format, est ajouté et ouvert pour l\'agent', function () {
        dial($this->campaign, '081 234 56 78', 'Client spontané')
            ->assertOk()
            ->assertJsonPath('data.contact.phone', '+243812345678')
            ->assertJsonPath('data.contact.name', 'Client spontané')
            ->assertJsonPath('data.questionnaire.definition.questions.0.key', 'consent');

        $contact = CampaignContact::query()->where('phone', '+243812345678')->sole();
        expect($contact->status)->toBe(ContactStatus::InProgress)
            ->and($contact->reserved_by)->toBe($this->agent->id);
        expect(AuditLog::query()->where('action', 'campaign.contact-dialed')->sole()->metadata['phone'])->toBe('+243812345678');
    });

    it("le numéro d'un client connu reprend automatiquement son identité (fiche liée, nom de la fiche)", function () {
        $customer = Customer::factory()->create(['name' => 'Kale Mbuyi', 'preferred_language' => 'ln']);
        CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => '+243812345678', 'is_primary' => true]);

        dial($this->campaign, '0812345678', 'Nom saisi à la main')
            ->assertOk()
            ->assertJsonPath('data.customer.id', $customer->ulid)
            ->assertJsonPath('data.customer.preferred_language', 'ln')
            ->assertJsonPath('data.contact.name', 'Kale Mbuyi')
            ->assertJsonPath('data.variables.client.nom', 'Kale Mbuyi');

        expect(CampaignContact::query()->sole()->customer_id)->toBe($customer->id);
    });

    it("ajout manuel par le gestionnaire : un numéro connu prend l'identité de la fiche", function () {
        $customer = Customer::factory()->create(['name' => 'Kale Mbuyi']);
        CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => '+243812345678', 'is_primary' => true]);
        dialAs($this->supervisor);

        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contacts", ['phone' => '081 234 5678'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Kale Mbuyi');
    });

    it('un numéro déjà dans la liste est repris, jamais dupliqué', function () {
        CampaignContact::query()->create(['campaign_id' => $this->campaign->id, 'phone' => '+243812345678', 'name' => 'Kale']);

        dial($this->campaign, '+243 81 234 5678')->assertOk()->assertJsonPath('data.contact.name', 'Kale');

        expect(CampaignContact::query()->where('campaign_id', $this->campaign->id)->count())->toBe(1);
    });

    it('l\'appel saisi se conclut comme un autre et rejoint l\'historique', function () {
        $contact = dial($this->campaign, '0812345678')->json('data.contact.id');
        dialFinish($this->campaign, $contact);

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")->assertOk()->assertJsonCount(1, 'data');
    });

    it('⚡ un numéro composé par un collègue entre dans SA base ; tant qu\'il est en ligne, jamais pris à deux (409)', function () {
        dialAs($this->colleague);
        dial($this->campaign, '0812345678')->assertOk();

        dialAs($this->agent);
        dial($this->campaign, '0812345678')->assertStatus(409)
            ->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'contact-in-progress'));
    });

    it('un numéro déjà traité (entretien abouti, refus…) n\'est pas rappelé à la main', function () {
        $contact = dial($this->campaign, '0812345678')->json('data.contact.id');
        dialFinish($this->campaign, $contact);

        dial($this->campaign, '0812345678')->assertStatus(409)
            ->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'contact-closed'));
    });

    it('un appel déjà ouvert doit être conclu ou rendu avant d\'en saisir un autre', function () {
        dial($this->campaign, '0812345678')->assertOk();

        dial($this->campaign, '0991234567')->assertStatus(409)
            ->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'call-in-progress'));
    });

    it('hors plage d\'appel : même refus qu\'« Appel suivant »', function () {
        $this->travelTo(CarbonImmutable::parse('2026-11-24 20:00', 'Africa/Kinshasa'));

        dial($this->campaign, '0812345678')->assertStatus(409)
            ->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'outside-call-window'));
        expect(CampaignContact::query()->count())->toBe(0);
    });

    it('🛡️ numéro invalide refusé ; agent d\'une autre équipe sans accès (404)', function () {
        dial($this->campaign, '12<script>')->assertUnprocessable()->assertJsonValidationErrors('phone');

        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        dialAs($outsider);
        dial($this->campaign, '0812345678')->assertNotFound();
    });
});

describe('historique des appels de la campagne', function () {
    beforeEach(function () {
        dialFinish($this->campaign, dial($this->campaign, '0812345678')->json('data.contact.id'));
        dialAs($this->colleague);
        dialFinish($this->campaign, dial($this->campaign, '0991234567')->json('data.contact.id'), 'no_answer');
    });

    it('l\'agent voit SES appels de la campagne, avec l\'issue', function () {
        dialAs($this->agent);

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.agent.name', 'Awa Diallo')
            ->assertJsonPath('data.0.outcome.value', 'completed');
    });

    it('🛡️ filtrer sur un collègue ne montre jamais ses appels à un agent', function () {
        dialAs($this->agent);

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?agent={$this->colleague->ulid}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.agent.name', 'Awa Diallo');
    });

    it('le gestionnaire voit tous les appels', function () {
        dialAs($this->supervisor);

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")->assertOk()->assertJsonCount(2, 'data');
    });

    it("🛡️ un agent d'une autre équipe ne sait même pas que la campagne existe (404)", function () {
        dialAs(userWithRole('agent', ['team_id' => Team::factory()->create()->id]));

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")->assertNotFound();
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/report")->assertNotFound();
    });

    it('🛡️ le rapport de pilotage reste réservé aux gestionnaires', function () {
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/report")->assertForbidden();
    });
});
