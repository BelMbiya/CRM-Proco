<?php

/*
 * US-3.9 — Langue préférée : la réponse « Nous pouvons parler en quelle langue ? » n'est plus
 * perdue après l'appel, elle est enregistrée sur la fiche client et réutilisée aux appels suivants.
 *
 * Mécanisme : une question à choix unique peut être LIÉE à un champ de la fiche (`profile_field`),
 * chaque choix portant la valeur à enregistrer (`profile_value`). La liste des langues est un
 * paramètre de l'entreprise (réutilisable chez un autre client).
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Models\AuditLog;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

const LANGUAGE_PHONE = '+243815698378';

/** Question « Langue » liée à la fiche ; « Autre » n'enregistre rien. */
function languageQuestion(array $overrides = []): array
{
    return array_merge([
        'key' => 'langue', 'type' => 'single_choice', 'label' => 'Nous pouvons parler en quelle langue ?',
        'profile_field' => 'preferred_language',
        'options' => [
            ['key' => 'francais', 'label' => 'Français', 'profile_value' => 'fr'],
            ['key' => 'lingala', 'label' => 'Lingala', 'profile_value' => 'ln'],
            ['key' => 'swahili', 'label' => 'Swahili', 'profile_value' => 'sw'],
            ['key' => 'autre', 'label' => 'Autre'],
        ],
    ], $overrides);
}

function languageDefinition(array $questions): array
{
    return ['intro' => 'Bonjour {client.nom}.', 'questions' => $questions];
}

function languageCampaign(User $owner, Team $team): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Langue '.Str::random(6), null);
    $draft = $questionnaire->draft()->sole();
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray(languageDefinition([
        languageQuestion(),
        ['key' => 'avis', 'type' => 'short_text', 'label' => 'Votre avis ?'],
    ])), $draft->lock_version);
    $manager->publish($owner, $questionnaire, $draft->lock_version + 1);

    $campaign = app(CampaignManager::class)->create($owner, [
        'name' => 'Campagne '.Str::random(6),
        'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
        'max_attempts' => 2,
        'retry_delay_minutes' => 60,
    ], [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

function languageLogin(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

/** Réserve le contact puis enregistre l'issue avec les réponses données. */
function languageCall(Campaign $campaign, array $answers, string $outcome = 'completed'): CallAttempt
{
    CampaignContact::query()->create(['campaign_id' => $campaign->id, 'phone' => LANGUAGE_PHONE, 'assigned_to' => auth()->id()]);
    $contact = test()->postJson("/v1/campaigns/{$campaign->ulid}/calls/next")->assertOk()->json('data.contact.id');

    $call = test()->postJson("/v1/campaigns/{$campaign->ulid}/calls/{$contact}/outcome", [
        'outcome' => $outcome,
        'answers' => $answers,
        'started_at' => now()->subMinutes(3)->toIso8601String(),
    ])->assertCreated()->json('data.call.id');

    return CallAttempt::query()->where('ulid', $call)->sole();
}

function languageCustomer(?string $language = null): Customer
{
    $customer = Customer::factory()->create(['name' => 'Kale Mbuyi', 'preferred_language' => $language]);
    CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => LANGUAGE_PHONE, 'is_primary' => true]);

    return $customer;
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    enableTwoFactor($this->supervisor);
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
    enableTwoFactor($this->agent);
});

describe('langues de l\'entreprise (paramètre)', function () {
    it('propose Français, Lingala et Swahili par défaut, exposés avec l\'identité de l\'entreprise', function () {
        $this->getJson('/v1/branding')
            ->assertOk()
            ->assertJsonPath('data.customer_languages', [
                ['code' => 'fr', 'label' => 'Français'],
                ['code' => 'ln', 'label' => 'Lingala'],
                ['code' => 'sw', 'label' => 'Swahili'],
            ]);
    });

    it('l\'administration ajoute une langue', function () {
        signedInAdmin();

        $this->patchJson('/v1/settings', ['customer_languages' => [
            ['code' => 'fr', 'label' => 'Français'], ['code' => 'ln', 'label' => 'Lingala'],
            ['code' => 'sw', 'label' => 'Swahili'], ['code' => 'kg', 'label' => 'Kikongo'],
        ]])->assertOk()->assertJsonPath('data.customer_languages.3.code', 'kg');
    });

    it('🛡️ refuse un code mal formé, un doublon, une liste vide ou un libellé vide', function (array $languages) {
        signedInAdmin();

        $this->patchJson('/v1/settings', ['customer_languages' => $languages])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_languages');
    })->with([
        'code mal formé' => [[['code' => 'FR<script>', 'label' => 'Français']]],
        'doublon' => [[['code' => 'fr', 'label' => 'Français'], ['code' => 'fr', 'label' => 'French']]],
        'liste vide' => [[]],
        'libellé vide' => [[['code' => 'fr', 'label' => ' ']]],
    ]);
});

describe('fiche client', function () {
    it('enregistre, affiche et efface la langue préférée', function () {
        languageLogin($this->agent);
        $customer = languageCustomer();

        $this->patchJson("/v1/customers/{$customer->ulid}", ['preferred_language' => 'ln'])
            ->assertOk()
            ->assertJsonPath('data.preferred_language', 'ln');
        expect(AuditLog::query()->where('action', 'customer.updated')->sole()->changes['after'])->toBe(['preferred_language' => 'ln']);

        $this->patchJson("/v1/customers/{$customer->ulid}", ['preferred_language' => null])
            ->assertOk()
            ->assertJsonPath('data.preferred_language', null);
    });

    it('🛡️ refuse une langue hors de la liste de l\'entreprise', function () {
        languageLogin($this->agent);
        $customer = languageCustomer();

        $this->patchJson("/v1/customers/{$customer->ulid}", ['preferred_language' => 'de'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('preferred_language');
    });

    it('⚡ modifier un autre champ de la fiche ne remet jamais la langue à zéro', function () {
        languageLogin($this->agent);
        $customer = languageCustomer('sw');

        $this->patchJson("/v1/customers/{$customer->ulid}", ['name' => 'Kale Mbuyi Tshala'])->assertOk();

        expect($customer->fresh()->preferred_language)->toBe('sw');
    });

    it('🛡️ la base refuse un code mal formé, même hors API', function () {
        $customer = languageCustomer();

        expect(fn () => DB::transaction(fn () => DB::table('customers')->where('id', $customer->id)->update(['preferred_language' => 'Français'])))
            ->toThrow(QueryException::class);
    });
});

describe('question liée dans le concepteur', function () {
    it('accepte une question à choix unique liée à la langue (« Autre » sans valeur)', function () {
        $definition = QuestionnaireDefinition::fromArray(languageDefinition([languageQuestion()]));

        expect($definition->questions[0]['profile_field'])->toBe('preferred_language')
            ->and(array_column($definition->questions[0]['options'], 'profile_value'))->toBe(['fr', 'ln', 'sw', null]);
    });

    it('une question ordinaire reste sans liaison', function () {
        $definition = QuestionnaireDefinition::fromArray(languageDefinition([
            ['key' => 'avis', 'type' => 'short_text', 'label' => 'Votre avis ?'],
        ]));

        expect($definition->questions[0]['profile_field'])->toBeNull();
    });

    it('🛡️ refuse les liaisons incohérentes', function (array $questions, string $field) {
        expect(fn () => QuestionnaireDefinition::fromArray(languageDefinition($questions)))
            ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey($field));
    })->with([
        'champ inconnu (mass assignment)' => [[languageQuestion(['profile_field' => 'email'])], 'questions.0.profile_field'],
        'liée sur un texte libre' => [[languageQuestion(['type' => 'short_text'])], 'questions.0.profile_field'],
        'liée sur un choix multiple' => [[languageQuestion(['type' => 'multiple_choice'])], 'questions.0.profile_field'],
        'deux questions liées au même champ' => [[languageQuestion(), languageQuestion(['key' => 'langue_bis'])], 'questions.1.profile_field'],
        'aucun choix ne porte de valeur' => [[languageQuestion(['options' => [['key' => 'autre', 'label' => 'Autre']]])], 'questions.0.options'],
        'valeur sans liaison' => [[languageQuestion(['profile_field' => null])], 'questions.0.options.0.profile_value'],
        'valeur mal formée' => [[languageQuestion(['options' => [['key' => 'fr', 'label' => 'Français', 'profile_value' => 'FR;DROP']]])], 'questions.0.options.0.profile_value'],
    ]);

    it('🛡️ refuse à l\'enregistrement une langue que l\'entreprise ne propose pas', function () {
        languageLogin($this->supervisor);
        $questionnaire = $this->postJson('/v1/questionnaires', ['name' => 'Langues'])->assertCreated()->json('data');

        $this->putJson("/v1/questionnaires/{$questionnaire['id']}/draft", [
            'definition' => languageDefinition([languageQuestion(['options' => [
                ['key' => 'francais', 'label' => 'Français', 'profile_value' => 'fr'],
                ['key' => 'allemand', 'label' => 'Allemand', 'profile_value' => 'de'],
            ]])]),
            'lock_version' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('definition.questions.0.options.1.profile_value');
    });
});

describe('fin d\'appel', function () {
    beforeEach(function () {
        $this->campaign = languageCampaign($this->supervisor, $this->team);
        languageLogin($this->agent);
    });

    it('enregistre la langue répondue sur la fiche du client reconnu, avec l\'appel pour source', function () {
        $customer = languageCustomer();

        $call = languageCall($this->campaign, ['langue' => 'lingala']);

        expect($customer->fresh()->preferred_language)->toBe('ln');
        $audit = AuditLog::query()->where('action', 'customer.language-recorded')->sole();
        expect($audit->target_id)->toBe($customer->ulid)
            ->and($audit->changes)->toEqual(['before' => ['preferred_language' => null], 'after' => ['preferred_language' => 'ln']])
            ->and($audit->metadata['call'])->toBe($call->ulid);
    });

    it('le dernier appel l\'emporte : le client vient de le dire', function () {
        $customer = languageCustomer('fr');

        languageCall($this->campaign, ['langue' => 'swahili']);

        expect($customer->fresh()->preferred_language)->toBe('sw');
    });

    it('n\'écrit rien quand la réponse ne change pas la fiche (pas d\'audit inutile)', function () {
        languageCustomer('ln');

        languageCall($this->campaign, ['langue' => 'lingala']);

        expect(AuditLog::query()->where('action', 'customer.language-recorded')->exists())->toBeFalse();
    });

    it('laisse la fiche intacte sans réponse, avec « Autre » ou pour un appel non abouti', function (array $answers, string $outcome) {
        $customer = languageCustomer('fr');

        languageCall($this->campaign, $answers, $outcome);

        expect($customer->fresh()->preferred_language)->toBe('fr');
    })->with([
        'sans réponse' => [['avis' => 'RAS'], 'completed'],
        '« Autre »' => [['langue' => 'autre'], 'completed'],
        'pas de réponse au téléphone' => [[], 'no_answer'],
    ]);

    it('sans client reconnu, la réponse reste dans l\'appel et suit la fiche créée en arrière-plan', function () {
        $call = languageCall($this->campaign, ['langue' => 'swahili']);

        expect(Customer::query()->sole()->preferred_language)->toBe('sw')
            ->and($call->answerMap()['langue'])->toBe('swahili');
    });

    it('🛡️ n\'écrit que la langue : aucun autre champ de la fiche ne bouge', function () {
        $customer = languageCustomer();
        $before = $customer->fresh()->only(['name', 'email', 'notes']);

        languageCall($this->campaign, ['langue' => 'lingala']);

        expect($customer->fresh()->only(['name', 'email', 'notes']))->toBe($before);
    });

    it('le poste d\'appel affiche la langue du client et la propose au script', function () {
        languageCustomer('sw');
        CampaignContact::query()->create(['campaign_id' => $this->campaign->id, 'phone' => LANGUAGE_PHONE, 'assigned_to' => auth()->id()]);

        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/next")
            ->assertOk()
            ->assertJsonPath('data.customer.preferred_language', 'sw')
            ->assertJsonPath('data.variables.client.langue', 'Swahili');
    });
});
