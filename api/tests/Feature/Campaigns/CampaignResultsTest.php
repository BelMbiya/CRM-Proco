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
    CampaignContact::query()->create(['campaign_id' => $campaign->id, 'phone' => $phone, 'name' => 'Abonné '.substr($phone, -3), 'assigned_to' => $agent->id]);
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

    it('pagine par curseur : taille de page, total, page suivante puis précédente', function () {
        $url = "/v1/campaigns/{$this->campaign->ulid}/calls?per_page=10";
        foreach (range(1, 9) as $i) {
            resultsCall($this->campaign, $this->laure, '+24382000000'.$i, CallOutcome::Refused);
        }
        resultsLogin($this->supervisor);

        $first = $this->getJson($url)->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 13)->json();
        $second = $this->getJson($url.'&cursor='.$first['meta']['next_cursor'])->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.next_cursor', null)->json();
        expect(array_intersect(array_column($first['data'], 'id'), array_column($second['data'], 'id')))->toBe([]);
    });

    it('le total suit les filtres et le périmètre ; 🛡️ taille de page en liste blanche', function () {
        $url = "/v1/campaigns/{$this->campaign->ulid}/calls";
        $this->getJson("{$url}?outcome=completed")->assertJsonPath('meta.total', 2);
        foreach (['5000', '0', '-1', 'x'] as $size) {
            $this->getJson("{$url}?per_page={$size}")->assertUnprocessable();
        }
        resultsLogin($this->esther);
        $this->getJson($url)->assertJsonPath('meta.total', 2);
    });

    it('filtre par agent et par issue', function () {
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?agent={$this->laure->ulid}")->assertJsonCount(2, 'data');
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?outcome=completed")->assertJsonCount(2, 'data');
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls?outcome=nimporte")->assertUnprocessable();
    });

    it('🛡️ un agent ne liste que SES appels de la campagne (jamais ceux de ses collègues)', function () {
        resultsLogin($this->esther);

        $names = array_column(array_column($this->getJson("/v1/campaigns/{$this->campaign->ulid}/calls")->assertOk()->json('data'), 'agent'), 'name');

        expect($names)->toBe(['Esther Lemande', 'Esther Lemande']);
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

    it('distribution des notes : 0 à 10 complète pour un NPS, vide pour une question à choix', function () {
        $report = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/report")->assertOk()->json('data');
        $score = collect($report['questions'])->firstWhere('key', 'score');

        expect($score['distribution'])->toHaveCount(11)
            ->and($score['distribution'][0])->toBe(['value' => 0, 'count' => 0])
            ->and($score['distribution'][7])->toBe(['value' => 7, 'count' => 1])
            ->and($score['distribution'][9])->toBe(['value' => 9, 'count' => 1])
            ->and(collect($score['distribution'])->sum('count'))->toBe($score['answered'])
            ->and(collect($report['questions'])->firstWhere('key', 'reason')['distribution'])->toBe([]);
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

        // Disposition du fichier de référence (« CAMPAGNE RNPS DETRACTOR(1-49).xlsx ») : une ligne par appel, une colonne par question.
        expect($rows)->toHaveCount(3)
            ->and($rows[0])->toBe(['ID', 'Heure de début', 'Heure de fin', 'Durée', 'NOM DE L\'AGENT', 'Nom du client', 'Numéro de téléphone',
                'Accord ?', 'Raison', 'Note', 'Issue', 'Rappel prévu', 'Ticket', 'Notes'])
            ->and($rows[1][0])->toBe(1)
            ->and($rows[2][0])->toBe(2)
            // Vraies dates Excel, à l'heure de l'entreprise.
            ->and($rows[1][1])->toBeInstanceOf(DateTimeInterface::class)
            ->and($rows[1][1]->format('d/m/Y H:i'))->toBe('23/11/2026 09:55')
            ->and($rows[1][2]->format('d/m/Y H:i'))->toBe('23/11/2026 10:00')
            ->and(array_slice($rows[1], 4, 7))->toBe(['Esther Lemande', 'Abonné 378', '+243 815 698 378', 'Oui', 'SMS non reçu', 9, 'Entretien abouti']);
    });

    it('met en forme comme le fichier de référence : en-tête filtrable et figé', function () {
        Storage::fake(CampaignExport::DISK);
        Queue::fake();
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/exports")->assertStatus(202);
        (new GenerateCampaignExport(CampaignExport::query()->sole()->id))->handle(app(CampaignExporter::class));

        $zip = new ZipArchive;
        $zip->open(Storage::disk(CampaignExport::DISK)->path(CampaignExport::query()->sole()->path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $styles = (string) $zip->getFromName('xl/styles.xml');
        $zip->close();

        expect($sheet)->toContain('<autoFilter ref="A1:N5"')->toContain('state="frozen"')
            ->and(strtoupper($styles))->toContain('4472C4')->toContain('D9E1F2');
    });

    it('nomme le fichier d\'après la campagne et le nombre d\'appels', function () {
        Storage::fake(CampaignExport::DISK);
        $this->campaign->forceFill(['name' => 'RNPS / Détracteurs'])->save();
        $id = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/exports")->json('data.id');

        $disposition = $this->get("/v1/campaigns/{$this->campaign->ulid}/exports/{$id}/download")->assertOk()->headers->get('Content-Disposition');
        expect(rawurldecode($disposition))->toContain('RNPS - Détracteurs (1-4).xlsx')->not->toContain('/');
    });

    it('un agent exporte tous SES appels, 🛡️ jamais ceux d\'un collègue même en les demandant', function () {
        Storage::fake(CampaignExport::DISK);
        resultsLogin($this->esther);
        $id = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/exports", ['agent' => $this->laure->ulid])->assertStatus(202)->json('data.id');

        expect(CampaignExport::query()->sole()->filters['agent'])->toBe($this->esther->ulid);
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/exports/{$id}")->assertJsonPath('data.row_count', 2);
        $this->get("/v1/campaigns/{$this->campaign->ulid}/exports/{$id}/download")->assertOk();
        resultsLogin($this->laure);
        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/exports/{$id}")->assertNotFound();
    });

    it('🛡️ pilotage sans campaigns.export refusé, agent d\'une autre équipe 404, fichier privé à son auteur', function () {
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        resultsLogin($outsider);
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/exports")->assertNotFound();

        $restricted = userWithRole('agent', ['team_id' => $this->team->id]);
        $restricted->givePermissionTo('campaigns.manage');
        resultsLogin($restricted);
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
