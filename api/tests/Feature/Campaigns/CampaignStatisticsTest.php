<?php

/*
 * US-3.10 — Statistiques des campagnes d'appels : vue d'ensemble, par campagne, par agent, sur une
 * période. Pilotage : tout ; agent : uniquement ses propres appels.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\CampaignStatus;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\CallDesk;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function statsCampaign(User $owner, Team $team, string $name): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Q '.Str::random(6), null);
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray([
        'questions' => [
            ['key' => 'consent', 'type' => 'single_choice', 'label' => 'Accord ?', 'required' => false,
                'options' => [['key' => 'yes', 'label' => 'Oui'], ['key' => 'no', 'label' => 'Non']]],
        ],
    ]), 1);
    $manager->publish($owner, $questionnaire, 2);

    $campaign = app(CampaignManager::class)->create($owner, [
        'name' => $name,
        'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
    ], [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

/** Un appel complet, passé par le vrai poste d'appel. */
function statsCall(Campaign $campaign, User $agent, CallOutcome $outcome, int $minutes = 5): void
{
    static $number = 815000000;
    CampaignContact::query()->create(['campaign_id' => $campaign->id, 'phone' => '+243'.(++$number), 'assigned_to' => $agent->id]);
    $desk = app(CallDesk::class);
    $contact = $desk->next($agent, $campaign->fresh());
    $desk->finish($agent, $campaign->fresh()->load('questionnaireVersion'), $contact, $outcome, [], CarbonImmutable::now()->subMinutes($minutes), null, null, null);
}

function statsLogin(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function stats(array $query = []): TestResponse
{
    return test()->getJson('/v1/campaigns/statistics?'.http_build_query($query));
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-22 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create(['name' => 'Nord']);
    $this->other = Team::factory()->create(['name' => 'Sud']);
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    enableTwoFactor($this->supervisor);
    $this->esther = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Esther Lemande']);
    $this->laure = userWithRole('agent', ['team_id' => $this->other->id, 'name' => 'Laure Mbelo']);
    $this->rnps = statsCampaign($this->supervisor, $this->team, 'RNPS');
    $this->csat = statsCampaign($this->supervisor, $this->other, 'CSAT');
    $this->empty = statsCampaign($this->supervisor, $this->team, 'Vide');

    statsCall($this->rnps, $this->esther, CallOutcome::Refused, 2); // veille
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Africa/Kinshasa'));
    statsCall($this->rnps, $this->esther, CallOutcome::Completed, 6);
    statsCall($this->rnps, $this->esther, CallOutcome::Completed, 4);
    statsCall($this->rnps, $this->esther, CallOutcome::WrongNumber, 2);
    statsCall($this->csat, $this->laure, CallOutcome::Refused, 4);
    statsCall($this->csat, $this->laure, CallOutcome::NoAnswer, 2);

    statsLogin($this->supervisor);
});

describe('pilotage', function () {
    it('donne la vue d\'ensemble du jour par défaut', function () {
        stats()->assertOk()
            ->assertJsonPath('data.period', ['from' => '2026-11-23', 'to' => '2026-11-23'])
            ->assertJsonPath('data.totals', [
                'calls' => 5, 'reached' => 3, 'completed' => 2, 'refused' => 1, 'callbacks' => 0, 'unreached' => 1,
                'talk_seconds' => 1080, 'average_duration_seconds' => 216, 'agents' => 2, 'campaigns' => 2,
            ])
            ->assertJsonPath('data.outcomes.completed', 2)
            ->assertJsonPath('data.outcomes.wrong_number', 1)
            ->assertJsonPath('data.outcomes.voicemail', 0);
    });

    it('détaille par campagne, avec l\'avancement de la liste, campagnes ouvertes sans appel comprises', function () {
        $rows = collect(stats()->json('data.campaigns'));

        expect($rows->pluck('name')->all())->toBe(['RNPS', 'CSAT', 'Vide'])
            ->and($rows[0])->toMatchArray(['id' => $this->rnps->ulid, 'status' => ['value' => 'active', 'label' => CampaignStatus::Active->label()], 'calls' => 3, 'reached' => 2,
                'completed' => 2, 'refused' => 0, 'unreached' => 0, 'average_duration_seconds' => 240, 'agents' => 1,
                'contacts' => ['total' => 4, 'done' => 4]])
            // Sans réponse : le contact sera rappelé, il n'est pas traité.
            ->and($rows[1]['contacts'])->toBe(['total' => 2, 'done' => 1])
            ->and($rows[2])->toMatchArray(['calls' => 0, 'average_duration_seconds' => 0, 'contacts' => ['total' => 0, 'done' => 0]]);
    });

    it('détaille par agent', function () {
        $rows = collect(stats()->json('data.agents'));

        expect($rows->pluck('name')->all())->toBe(['Esther Lemande', 'Laure Mbelo'])
            ->and($rows[0])->toMatchArray(['id' => $this->esther->ulid, 'team' => ['id' => $this->team->ulid, 'name' => 'Nord'],
                'calls' => 3, 'reached' => 2, 'completed' => 2, 'campaigns' => 1, 'talk_seconds' => 720])
            ->and($rows[1])->toMatchArray(['calls' => 2, 'reached' => 1, 'completed' => 0, 'unreached' => 1]);
    });

    it('filtre par période, campagne, agent et équipe ; totaux, lignes et jours concordent', function (string $case, int $calls) {
        $filters = [
            'période' => [],
            'campagne' => ['campaign' => strtoupper($this->rnps->ulid)],
            'agent' => ['agent' => $this->laure->ulid],
            'équipe' => ['team' => $this->other->ulid],
            'croisés' => ['campaign' => $this->rnps->ulid, 'agent' => $this->laure->ulid],
        ][$case];
        $data = stats(['from' => '2026-11-22', 'to' => '2026-11-23', ...$filters])->assertOk()->json('data');

        expect($data['totals']['calls'])->toBe($calls)
            ->and(collect($data['campaigns'])->sum('calls'))->toBe($calls)
            ->and(collect($data['agents'])->sum('calls'))->toBe($calls)
            ->and(collect($data['daily'])->sum('calls'))->toBe($calls)
            ->and(array_sum($data['outcomes']))->toBe($calls);
    })->with([['période', 6], ['campagne', 4], ['agent', 2], ['équipe', 2], ['croisés', 0]]);

    it('range les appels au jour LOCAL de l\'entreprise', function () {
        // 23:30 UTC le 23 = 00:30 le 24 à Kinshasa.
        $this->travelTo(CarbonImmutable::parse('2026-11-23 23:30', 'UTC'));
        $last = (array) DB::table('call_attempts')->orderByDesc('id')->first(['campaign_id', 'campaign_contact_id', 'agent_id', 'questionnaire_version_id', 'outcome', 'duration_seconds']);
        DB::table('call_attempts')->insert([...$last, 'ulid' => strtolower((string) Str::ulid()), 'started_at' => now()->subMinute(), 'ended_at' => now()]);

        expect(stats(['from' => '2026-11-23', 'to' => '2026-11-24'])->json('data.daily'))->toBe([
            ['date' => '2026-11-23', 'calls' => 5, 'completed' => 2],
            ['date' => '2026-11-24', 'calls' => 1, 'completed' => 0],
        ]);
    });

    it('⚡ exécute un nombre de requêtes constant, quel que soit le volume', function () {
        $count = function (): int {
            statsLogin($this->supervisor->fresh());
            DB::flushQueryLog();
            DB::enableQueryLog();
            stats()->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $count(); // amorçage des caches (permissions, réglages)
        $before = $count();
        foreach (range(1, 3) as $index) {
            $campaign = statsCampaign($this->supervisor, $this->team, "C{$index}");
            statsCall($campaign, userWithRole('agent', ['team_id' => $this->team->id]), CallOutcome::Completed);
        }
        $count();

        expect($count())->toBe($before);
    });

    it('s\'appuie sur un index de période', function () {
        expect(Schema::hasIndex('call_attempts', 'call_attempts_ended_at_brin'))->toBeTrue();
    });
});

describe('🛡️ périmètre et attaques', function () {
    it('un agent ne voit que ses propres appels, même en demandant un collègue', function () {
        statsLogin($this->esther);
        $data = stats(['agent' => $this->laure->ulid])->assertOk()->json('data');

        expect($data['totals']['calls'])->toBe(3)
            ->and(collect($data['agents'])->pluck('id')->all())->toBe([$this->esther->ulid])
            ->and(collect($data['campaigns'])->pluck('name')->all())->toBe(['RNPS'])
            // L'avancement de la liste relève du pilotage.
            ->and($data['campaigns'][0]['contacts'])->toBeNull();
    });

    it('un agent n\'apprend rien d\'une campagne ou d\'une équipe hors de son périmètre', function () {
        statsLogin($this->esther);

        foreach ([['campaign' => $this->csat->ulid], ['team' => $this->other->ulid]] as $filter) {
            stats($filter)->assertOk()->assertJsonPath('data.totals.calls', 0)
                ->assertJsonPath('data.campaigns', [])->assertJsonPath('data.agents', []);
        }
    });

    it('un brouillon sans appel n\'apparaît pas', function () {
        app(CampaignManager::class)->create($this->supervisor, ['name' => 'Secret', 'questionnaire_version_id' => $this->rnps->questionnaire_version_id], []);

        expect(collect(stats()->assertOk()->json('data.campaigns'))->pluck('name'))->not->toContain('Secret');
    });

    it('refuse sans authentification', function () {
        test()->flushSession();
        app('auth')->forgetGuards();
        stats()->assertUnauthorized();
    });

    it('refuse sans droit sur les campagnes', function () {
        statsLogin(User::factory()->create());
        stats()->assertForbidden();
    });

    it('rejette les filtres malformés', function (array $query, string $field) {
        stats($query)->assertUnprocessable()->assertJsonValidationErrorFor($field);
    })->with([
        'injection' => [['agent' => "1' OR 1=1--"], 'agent'],
        'campagne' => [['campaign' => '42'], 'campaign'],
        'équipe' => [['team' => ['a']], 'team'],
        'date' => [['from' => '23/11/2026'], 'from'],
        'période inversée' => [['from' => '2026-11-23', 'to' => '2026-11-01'], 'from'],
        'période trop longue' => [['from' => '2020-01-01', 'to' => '2026-11-01'], 'from'],
    ]);
});
