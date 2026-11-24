<?php

/*
 * US-3.6 / US-3.7 / US-3.8 — Résultats d'une campagne : liste des appels (filtres), détail d'un
 * appel pour son PV, rapport (issues, réponses, productivité), journal des PV, export Excel.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Jobs\GenerateCampaignExport;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\CampaignExport;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Campaigns\CallDesk;
use App\Services\Campaigns\CampaignExporter;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;

function resultsCampaign(User $owner, Team $team): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Q '.Str::random(6), null);
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray([
        'questions' => [
            ['key' => 'consent', 'type' => 'single_choice', 'label' => 'Accord ?', 'required' => true,
                'options' => [['key' => 'yes', 'label' => 'Oui'], ['key' => 'no', 'label' => 'Non', 'action' => 'end_call']]],
            ['key' => 'reason', 'type' => 'single_choice', 'label' => 'Raison', 'required' => true,
                'options' => [['key' => 'time', 'label' => 'Pas le temps'], ['key' => 'sms', 'label' => 'SMS non reçu']],
                'visible_if' => ['question' => 'consent', 'equals' => ['yes']]],
            ['key' => 'score', 'type' => 'nps', 'label' => 'Note', 'required' => false],
        ],
    ]), 1);
    $manager->publish($owner, $questionnaire, 2);

    $campaign = app(CampaignManager::class)->create($owner, [
        'name' => 'RNPS '.Str::random(6),
        'sponsor' => 'Vodacom Congo',
        'period_label' => 'Mars 2026',
        'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
    ], [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

/** Un appel complet, passé par le vrai poste d'appel. */
function resultsCall(Campaign $campaign, User $agent, string $phone, CallOutcome $outcome, array $answers = [], ?Ticket $ticket = null): void
{
    CampaignContact::query()->create(['campaign_id' => $campaign->id, 'phone' => $phone, 'name' => 'Abonné '.substr($phone, -3)]);
    $desk = app(CallDesk::class);
    $contact = $desk->next($agent, $campaign->fresh());
    $desk->finish($agent, $campaign->fresh()->load('questionnaireVersion'), $contact, $outcome, $answers, CarbonImmutable::now()->subMinutes(5), null, 'RAS', $ticket);
}

function resultsLogin(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    enableTwoFactor($this->supervisor);
    $this->esther = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Esther Lemande']);
    $this->laure = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Laure Mbelo']);
    $this->campaign = resultsCampaign($this->supervisor, $this->team);

    resultsCall($this->campaign, $this->esther, '+243815698378', CallOutcome::Completed, ['consent' => 'yes', 'reason' => 'sms', 'score' => 9]);
    resultsCall($this->campaign, $this->esther, '+243816205323', CallOutcome::Completed, ['consent' => 'yes', 'reason' => 'sms', 'score' => 7]);
    resultsCall($this->campaign, $this->laure, '+243816863790', CallOutcome::Refused, ['consent' => 'no']);
    resultsCall($this->campaign, $this->laure, '+243822241932', CallOutcome::NoAnswer);

    resultsLogin($this->supervisor);
});

describe('liste des appels', function () {
    it('liste les appels (plus récents d\'abord) avec agent, contact, issue, durée et réponses', function () {
        $rows = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")->assertOk()->json('data');

        expect($rows)->toHaveCount(4)
            ->and($rows[3])->toMatchArray([
                'outcome' => ['value' => 'completed', 'label' => 'Entretien abouti'],
                'duration_seconds' => 300,
                'notes' => 'RAS',
                'answers' => ['consent' => 'yes', 'reason' => 'sms', 'score' => 9],
            ])
            ->and($rows[3]['agent']['name'])->toBe('Esther Lemande')
            ->and($rows[3]['contact']['phone'])->toBe('+243815698378');
    });

    it('filtre par agent et par issue', function () {
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?agent={$this->laure->ulid}")->assertJsonCount(2, 'data');
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?outcome=completed")->assertJsonCount(2, 'data');
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?outcome=nimporte")->assertUnprocessable();
    });

    it('🛡️ un agent ne liste pas les appels de la campagne', function () {
        resultsLogin($this->esther);

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")->assertForbidden();
    });
});

describe('détail d\'un appel (PV)', function () {
    it('donne tout le contenu du PV : campagne, questionnaire posé, réponses, agent, client', function () {
        $id = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?outcome=refused")->json('data.0.id');

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$id}")
            ->assertOk()
            ->assertJsonPath('data.campaign.sponsor', 'Vodacom Congo')
            ->assertJsonPath('data.questionnaire.definition.questions.0.key', 'consent')
            ->assertJsonPath('data.answers', ['consent' => 'no'])
            ->assertJsonPath('data.agent.name', 'Laure Mbelo');
    });

    it('l\'agent ouvre le PV de SES appels, pas ceux d\'une collègue (404)', function () {
        $mine = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?agent={$this->esther->ulid}")->json('data.0.id');
        $theirs = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?agent={$this->laure->ulid}")->json('data.0.id');
        resultsLogin($this->esther);

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$mine}")->assertOk();
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$theirs}")->assertNotFound();
    });

    it('journalise chaque PV généré (appel ou ticket)', function () {
        $id = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")->json('data.0.id');
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/calls/{$id}/pv")->assertNoContent();
        $this->postJson("/v1/tickets/{$ticket->ulid}/pv")->assertNoContent();

        expect(AuditLog::query()->whereIn('action', ['campaign.call-pv-generated', 'ticket.pv-generated'])->count())->toBe(2);
    });

    it('🛡️ PV d\'un ticket hors périmètre : 404', function () {
        $foreign = Ticket::factory()->create(['team_id' => Team::factory()->create()->id]);
        resultsLogin($this->esther);

        $this->postJson("/v1/tickets/{$foreign->ulid}/pv")->assertNotFound();
    });
});

describe('rapport de résultats', function () {
    it('issues, répartition des réponses, note moyenne et productivité par agent', function () {
        $report = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/report")->assertOk()->json('data');

        expect($report['outcomes'])->toMatchArray(['completed' => 2, 'refused' => 1, 'no_answer' => 1])
            ->and($report['calls'])->toBe(4)
            ->and(collect($report['questions'])->firstWhere('key', 'reason')['options'])->toEqual([
                ['key' => 'time', 'label' => 'Pas le temps', 'count' => 0],
                ['key' => 'sms', 'label' => 'SMS non reçu', 'count' => 2],
            ])
            ->and(collect($report['questions'])->firstWhere('key', 'score')['average'])->toEqual(8)
            ->and(collect($report['agents'])->firstWhere('name', 'Esther Lemande'))->toMatchArray(['calls' => 2, 'completed' => 2, 'average_duration_seconds' => 300]);
    });

    it('🛡️ réservé au pilotage', function () {
        resultsLogin($this->esther);

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/report")->assertForbidden();
    });
});

describe('export Excel', function () {
    it('génère en file d\'attente un classeur au format du fichier actuel (une colonne par question)', function () {
        Storage::fake(CampaignExport::DISK);
        Queue::fake();

        $export = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/exports", ['outcome' => 'completed'])->assertStatus(202)->json('data');
        Queue::assertPushed(GenerateCampaignExport::class);

        (new GenerateCampaignExport(CampaignExport::query()->sole()->id))->handle(app(CampaignExporter::class));

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/exports/{$export['id']}")
            ->assertJsonPath('data.status', 'ready')->assertJsonPath('data.row_count', 2);

        $reader = new Reader;
        $reader->open(Storage::disk(CampaignExport::DISK)->path(CampaignExport::query()->sole()->path));
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        expect($rows[0])->toContain('Agent', 'Téléphone', 'Issue', 'Accord ?', 'Raison', 'Note')
            ->and($rows[1])->toContain('Esther Lemande', 'Entretien abouti', 'Oui', 'SMS non reçu');
    });

    it('🛡️ export réservé à campaigns.export, fichier privé à son auteur', function () {
        resultsLogin($this->esther);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/exports")->assertForbidden();

        resultsLogin($this->supervisor);
        Queue::fake();
        $export = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/exports")->json('data');

        $quality = userWithRole('quality', ['team_id' => $this->team->id]);
        resultsLogin($quality);
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/exports/{$export['id']}")->assertNotFound();
    });
});

it('purge les exports expirés et leurs fichiers (aucun numéro ne traîne sur le disque)', function () {
    Storage::fake(CampaignExport::DISK);
    Storage::disk(CampaignExport::DISK)->put('campaign-exports/vieux.xlsx', 'x');
    Storage::disk(CampaignExport::DISK)->put('campaign-exports/recent.xlsx', 'x');
    $old = $this->campaign->exports()->create(['user_id' => $this->supervisor->id, 'filters' => [], 'status' => 'ready', 'path' => 'campaign-exports/vieux.xlsx', 'expires_at' => now()->subMinute()]);
    $this->campaign->exports()->create(['user_id' => $this->supervisor->id, 'filters' => [], 'status' => 'ready', 'path' => 'campaign-exports/recent.xlsx', 'expires_at' => now()->addHour()]);

    $this->artisan('crm:purge-campaign-exports')->assertSuccessful();

    Storage::disk(CampaignExport::DISK)->assertMissing('campaign-exports/vieux.xlsx');
    Storage::disk(CampaignExport::DISK)->assertExists('campaign-exports/recent.xlsx');
    expect(CampaignExport::query()->whereKey($old->id)->exists())->toBeFalse();
});
