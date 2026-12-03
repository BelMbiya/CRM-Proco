<?php

/*
 * US-3.12 — Tout numéro appelé pendant une campagne rejoint les clients, en arrière-plan (file),
 * sans bloquer la fin d'appel. Sans nom connu : fiche à nom provisoire, complétée plus tard.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Domain\Shared\PhoneNumber;
use App\Jobs\RegisterCalledCustomer;
use App\Models\AuditLog;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\CalledCustomerRegistrar;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use App\Services\Customers\CustomerPhoneBook;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

const CALLED_PHONE = '+243812345678';

function calledCampaign(User $owner, Team $team): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Q '.Str::random(6), null);
    $draft = $questionnaire->draft()->sole();
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray(['questions' => [
        ['key' => 'langue', 'type' => 'single_choice', 'label' => 'Langue ?', 'profile_field' => 'preferred_language', 'options' => [
            ['key' => 'francais', 'label' => 'Français', 'profile_value' => 'fr'],
            ['key' => 'lingala', 'label' => 'Lingala', 'profile_value' => 'ln'],
        ]],
    ]]), $draft->lock_version);
    $manager->publish($owner, $questionnaire, $draft->lock_version + 1);
    $campaign = app(CampaignManager::class)->create($owner, [
        'name' => 'C '.Str::random(6), 'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
        'max_attempts' => 3, 'retry_delay_minutes' => 15,
    ], [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

function calledLogin(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function calledDial(?string $name = null): array
{
    return test()->postJson('/v1/campaigns/'.test()->campaign->ulid.'/calls/dial', ['phone' => CALLED_PHONE, 'name' => $name])->assertOk()->json('data');
}

function calledFinish(string $contact, string $outcome = 'no_answer', array $answers = []): CallAttempt
{
    $id = test()->postJson('/v1/campaigns/'.test()->campaign->ulid."/calls/{$contact}/outcome", [
        'outcome' => $outcome, 'answers' => $answers, 'started_at' => now()->subMinute()->toIso8601String(),
    ])->assertCreated()->json('data.call.id');

    return CallAttempt::query()->where('ulid', $id)->sole();
}

function calledCustomer(): ?Customer
{
    return app(CustomerPhoneBook::class)->find(PhoneNumber::fromE164(CALLED_PHONE));
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    enableTwoFactor($this->supervisor);
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
    $this->campaign = calledCampaign($this->supervisor, $this->team);
    calledLogin($this->agent);
});

describe('création en arrière-plan', function () {
    it('⚡ la fin d\'appel ne crée rien elle-même : elle met un job en file', function () {
        Queue::fake([RegisterCalledCustomer::class]);
        $call = calledFinish(calledDial('Kale Mbuyi')['contact']['id'], 'refused');

        Queue::assertPushed(RegisterCalledCustomer::class, fn (RegisterCalledCustomer $job) => $job->attemptId === $call->id && $job->afterCommit === true);
        expect(calledCustomer())->toBeNull();
    });

    it('numéro inconnu appelé : fiche créée, numéro principal, contact lié, audit sourcé', function () {
        $call = calledFinish(calledDial('Kale Mbuyi')['contact']['id'], 'refused');
        $customer = calledCustomer();

        expect($customer?->name)->toBe('Kale Mbuyi')
            ->and($customer->name_pending)->toBeFalse()
            ->and($customer->created_by)->toBe($this->agent->id)
            ->and($customer->primaryPhone->phone)->toBe(CALLED_PHONE)
            ->and(CampaignContact::query()->sole()->customer_id)->toBe($customer->id);
        $audit = AuditLog::query()->where('action', 'customer.created')->sole();
        expect($audit->actor_id)->toBe($this->agent->id)->and($audit->metadata)->toMatchArray(['source' => 'campaign-call', 'call' => $call->ulid]);
    });

    it('la fiche est ensuite retrouvée par son numéro (nouveau ticket) et reconnue en recomposant', function () {
        calledFinish(calledDial('Kale Mbuyi')['contact']['id']);

        $this->postJson('/v1/customers/lookup', ['phone' => '0812345678'])->assertOk()->assertJsonPath('data.name', 'Kale Mbuyi');
        $this->travel(16)->minutes();
        expect(calledDial()['customer']['name'])->toBe('Kale Mbuyi');
    });

    it('enregistre la langue répondue par un client qui n\'avait pas de fiche', function () {
        calledFinish(calledDial()['contact']['id'], 'completed', ['langue' => 'lingala']);

        expect(calledCustomer()?->preferred_language)->toBe('ln');
    });

    it('client déjà connu : aucun job, aucune fiche de plus', function () {
        $known = Customer::factory()->create(['name' => 'Dorcas']);
        CustomerPhone::query()->create(['customer_id' => $known->id, 'phone' => CALLED_PHONE, 'is_primary' => true]);
        Queue::fake([RegisterCalledCustomer::class]);
        calledFinish(calledDial()['contact']['id']);

        Queue::assertNotPushed(RegisterCalledCustomer::class);
        expect(Customer::query()->count())->toBe(1);
    });

    it('faux numéro ou contact rendu sans appel : aucune fiche', function () {
        $contact = calledDial()['contact']['id'];
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$contact}/release")->assertSuccessful();
        expect(Customer::query()->count())->toBe(0);

        calledFinish(calledDial()['contact']['id'], 'wrong_number');
        expect(Customer::query()->count())->toBe(0);
    });
});

describe('nom provisoire', function () {
    it('sans nom : fiche à compléter, dont le nom provisoire n\'est jamais lu au téléphone', function () {
        calledFinish(calledDial()['contact']['id']);
        expect(calledCustomer()->name)->toBe('Client +243 812 345 678')->and(calledCustomer()->name_pending)->toBeTrue();

        $this->travel(16)->minutes();
        $session = calledDial();
        expect($session['variables']['client']['nom'])->toBeNull()
            ->and($session['contact']['name'])->toBeNull()
            ->and($session['customer']['name_pending'])->toBeTrue();
        $this->postJson('/v1/customers/lookup', ['phone' => '0812345678'])->assertJsonPath('data.name_pending', true);
    });

    it('le vrai nom saisi plus tard au poste d\'appel remplace le nom provisoire', function () {
        calledFinish(calledDial()['contact']['id']);
        $this->travel(16)->minutes();
        calledFinish(calledDial('Kale Mbuyi')['contact']['id']);

        expect(calledCustomer()->name)->toBe('Kale Mbuyi')->and(calledCustomer()->name_pending)->toBeFalse()
            ->and(Customer::query()->count())->toBe(1)
            ->and(AuditLog::query()->where('action', 'customer.updated')->sole()->changes['after']['name'])->toBe('Kale Mbuyi');
    });

    it('renommer la fiche à la main lève le provisoire ; modifier autre chose non', function () {
        calledFinish(calledDial()['contact']['id']);
        $id = calledCustomer()->ulid;

        $this->patchJson("/v1/customers/{$id}", ['notes' => 'Rappeler le soir'])->assertOk()->assertJsonPath('data.name_pending', true);
        $this->patchJson("/v1/customers/{$id}", ['name' => 'Kale Mbuyi'])->assertOk()->assertJsonPath('data.name_pending', false);
    });

    it('un fichier importé garde le nom du fichier face à une fiche provisoire', function () {
        calledFinish(calledDial()['contact']['id']);
        $other = calledCampaign($this->supervisor, $this->team);
        calledLogin($this->supervisor);
        $this->postJson("/v1/campaigns/{$other->ulid}/contact-imports", ['file' => UploadedFile::fake()->createWithContent('liste.csv', "Numéro;Nom\n0812345678;Kale Mbuyi\n")])->assertStatus(202);

        $contact = CampaignContact::query()->where('campaign_id', $other->id)->sole();
        expect($contact->name)->toBe('Kale Mbuyi')->and($contact->customer_id)->toBe(calledCustomer()->id);
    });
});

describe('⚡🛡️ robustesse', function () {
    it('rejoué (reprise de la file), le job ne crée pas de doublon', function () {
        $call = calledFinish(calledDial('Kale Mbuyi')['contact']['id']);
        $registrar = app(CalledCustomerRegistrar::class);
        $registrar->register($call->fresh());
        $registrar->register($call->fresh());

        expect(Customer::query()->count())->toBe(1)
            ->and(AuditLog::query()->where('action', 'customer.created')->count())->toBe(1);
    });

    it('fiche créée à la main avant le passage du job : elle est liée, son nom fait foi', function () {
        Queue::fake([RegisterCalledCustomer::class]);
        $call = calledFinish(calledDial('Nom tapé')['contact']['id'], 'completed', ['langue' => 'francais']);
        $manual = Customer::factory()->create(['name' => 'Dorcas', 'preferred_language' => null]);
        CustomerPhone::query()->create(['customer_id' => $manual->id, 'phone' => CALLED_PHONE, 'is_primary' => true]);

        app(CalledCustomerRegistrar::class)->register($call->fresh());

        expect(Customer::query()->count())->toBe(1)
            ->and(CampaignContact::query()->sole()->customer_id)->toBe($manual->id)
            ->and($manual->fresh()->name)->toBe('Dorcas')
            ->and($manual->fresh()->preferred_language)->toBe('fr');
    });

    it('un job en retard n\'écrase pas la langue donnée lors d\'un appel plus récent', function () {
        Queue::fake([RegisterCalledCustomer::class]);
        $first = calledFinish(calledDial()['contact']['id'], 'refused', ['langue' => 'francais']);
        CampaignContact::query()->update(['status' => 'pending']);
        $second = calledFinish(calledDial()['contact']['id'], 'completed', ['langue' => 'lingala']);

        $registrar = app(CalledCustomerRegistrar::class);
        $registrar->register($second->fresh());
        $registrar->register($first->fresh());

        expect(calledCustomer()->preferred_language)->toBe('ln');
    });

    it('un appel disparu entre-temps ne fait pas échouer la file', function () {
        (new RegisterCalledCustomer(999999))->handle(app(CalledCustomerRegistrar::class));
        expect(Customer::query()->count())->toBe(0);
    });

    it('la base refuse deux fiches pour le même numéro, même hors application', function () {
        calledFinish(calledDial()['contact']['id']);
        $other = Customer::factory()->create();

        expect(fn () => CustomerPhone::query()->create(['customer_id' => $other->id, 'phone' => CALLED_PHONE]))->toThrow(QueryException::class);
    });

    it('un nom piégé est stocké tel quel (texte), jamais interprété', function () {
        calledFinish(calledDial('<script>alert(1)</script>')['contact']['id']);
        expect(calledCustomer()->name)->toBe('<script>alert(1)</script>');
    });

    it('name_pending ne s\'impose pas par la requête (mass assignment)', function () {
        $this->postJson('/v1/customers', ['name' => 'A B', 'phones' => ['0899999999'], 'name_pending' => true])->assertCreated()->assertJsonPath('data.name_pending', false);
    });
});
