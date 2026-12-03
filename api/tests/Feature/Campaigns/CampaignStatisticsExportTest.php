<?php

/*
 * US-3.11 — Export des statistiques de campagnes : Excel (généré par l'API) et trace du PDF (généré
 * dans le navigateur). Pilotage : `campaigns.export` ; agent : uniquement ses propres chiffres.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\CampaignTransition;
use App\Domain\Campaign\QuestionnaireDefinition;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Team;
use App\Models\User;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\QuestionnaireManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;

function statsExportCampaign(User $owner, Team $team, string $name): Campaign
{
    $manager = app(QuestionnaireManager::class);
    $questionnaire = $manager->create($owner, 'Q '.Str::random(6), null);
    $manager->saveDraft($owner, $questionnaire, QuestionnaireDefinition::fromArray(['questions' => [
        ['key' => 'note', 'type' => 'nps', 'label' => 'Note', 'required' => false],
    ]]), 1);
    $manager->publish($owner, $questionnaire, 2);
    $campaign = app(CampaignManager::class)->create($owner, [
        'name' => $name, 'questionnaire_version_id' => $questionnaire->versions()->sole()->id,
    ], [$team->ulid]);

    return app(CampaignManager::class)->transition($owner, $campaign, CampaignTransition::Activate, 1);
}

function statsExportCall(Campaign $campaign, User $agent, CallOutcome $outcome, int $seconds): void
{
    static $number = 816000000;
    $contact = CampaignContact::query()->create(['campaign_id' => $campaign->id, 'phone' => '+243'.(++$number)]);
    DB::table('call_attempts')->insert([
        'ulid' => strtolower((string) Str::ulid()), 'campaign_id' => $campaign->id, 'campaign_contact_id' => $contact->id,
        'agent_id' => $agent->id, 'questionnaire_version_id' => $campaign->questionnaire_version_id, 'outcome' => $outcome->value,
        'started_at' => now()->subSeconds($seconds), 'ended_at' => now(), 'duration_seconds' => $seconds,
    ]);
}

function statsExportLogin(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function statsExport(array $query = []): TestResponse
{
    return test()->getJson('/v1/campaigns/statistics/export?'.http_build_query($query));
}

/** @return array<string, list<list<mixed>>> lignes par feuille */
function statsSheets(TestResponse $response): array
{
    $file = tempnam(sys_get_temp_dir(), 'stats').'.xlsx';
    file_put_contents($file, $response->streamedContent());
    $reader = new Reader;
    $reader->open($file);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }
    $reader->close();
    @unlink($file);

    return $sheets;
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create(['name' => 'Nord']);
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id, 'name' => 'Sarah Mukendi']);
    enableTwoFactor($this->supervisor);
    $this->esther = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Esther Lemande']);
    $this->laure = userWithRole('agent', ['team_id' => $this->team->id, 'name' => '=HYPERLINK("http://mal")']);
    $this->rnps = statsExportCampaign($this->supervisor, $this->team, 'RNPS');
    $this->csat = statsExportCampaign($this->supervisor, $this->team, 'CSAT');

    statsExportCall($this->rnps, $this->esther, CallOutcome::Completed, 120);
    statsExportCall($this->rnps, $this->esther, CallOutcome::NoAnswer, 60);
    statsExportCall($this->csat, $this->laure, CallOutcome::Refused, 30);

    statsExportLogin($this->supervisor);
});

describe('Excel', function () {
    it('pilotage : synthèse, campagnes, agents et jours, aux mêmes chiffres que l\'écran', function () {
        $response = statsExport()->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('statistiques-appels-2026-11-23-2026-11-23.xlsx');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        $sheets = statsSheets($response);
        $screen = $this->getJson('/v1/campaigns/statistics')->json('data');

        expect(array_keys($sheets))->toBe(['Synthèse', 'Par campagne', 'Par agent', 'Jour par jour'])
            ->and(collect($sheets['Synthèse'])->firstWhere(0, 'Appels')[1])->toBe($screen['totals']['calls'])
            ->and(collect($sheets['Synthèse'])->firstWhere(0, 'Entretien abouti')[1])->toBe(1)
            ->and($sheets['Par campagne'][0])->toContain('Campagne', 'Appels', 'Joints', 'Aboutis', 'Refus', 'Non joints', 'Contacts traités')
            ->and(array_column(array_slice($sheets['Par campagne'], 1), 2))->toBe(array_column($screen['campaigns'], 'calls'))
            ->and($sheets['Par agent'][1][0])->toBe('Esther Lemande')
            ->and($sheets['Par agent'][1][1])->toBe('Nord')
            ->and($sheets['Jour par jour'])->toHaveCount(2);
    });

    it('précise les filtres appliqués et l\'auteur', function () {
        $summary = collect(statsSheets(statsExport(['campaign' => $this->rnps->ulid, 'agent' => $this->esther->ulid, 'team' => $this->team->ulid]))['Synthèse']);

        expect($summary->firstWhere(0, 'Campagne')[1])->toBe('RNPS')
            ->and($summary->firstWhere(0, 'Agent')[1])->toBe('Esther Lemande')
            ->and($summary->firstWhere(0, 'Équipe')[1])->toBe('Nord')
            ->and($summary->firstWhere(0, 'Généré par')[1])->toBe('Sarah Mukendi')
            ->and($summary->firstWhere(0, 'Appels')[1])->toBe(2);
    });

    it('agent : ses chiffres seulement, sans feuille par agent ni avancement', function () {
        statsExportLogin($this->esther);
        $sheets = statsSheets(statsExport(['agent' => $this->laure->ulid])->assertOk());

        expect(array_keys($sheets))->toBe(['Synthèse', 'Par campagne', 'Jour par jour'])
            ->and(collect($sheets['Synthèse'])->firstWhere(0, 'Agent')[1])->toBe('Esther Lemande')
            ->and(collect($sheets['Synthèse'])->firstWhere(0, 'Appels')[1])->toBe(2)
            ->and($sheets['Par campagne'][0])->not->toContain('Contacts traités')
            ->and(json_encode($sheets))->not->toContain('CSAT')->not->toContain('HYPERLINK');
    });

    it('trace l\'export', function () {
        statsExport(['campaign' => $this->rnps->ulid])->assertOk();
        $log = AuditLog::query()->where('action', 'campaign.statistics-exported')->sole();

        expect($log->actor_id)->toBe($this->supervisor->id)
            ->and($log->metadata)->toMatchArray(['format' => 'xlsx', 'from' => '2026-11-23', 'to' => '2026-11-23'])
            ->and($log->metadata['filters']['campaign'])->toBe($this->rnps->ulid);
    });
});

describe('trace du PDF', function () {
    it('trace une génération, pour le pilotage et pour l\'agent (filtre imposé)', function () {
        $this->postJson('/v1/campaigns/statistics/pdf', ['from' => '2026-11-22', 'to' => '2026-11-23'])->assertNoContent();
        statsExportLogin($this->esther);
        $this->postJson('/v1/campaigns/statistics/pdf', ['agent' => $this->laure->ulid])->assertNoContent();

        $logs = AuditLog::query()->where('action', 'campaign.statistics-exported')->orderBy('id')->get();
        expect($logs)->toHaveCount(2)
            ->and($logs[0]->metadata)->toMatchArray(['format' => 'pdf', 'from' => '2026-11-22'])
            ->and($logs[1]->actor_id)->toBe($this->esther->id)
            ->and($logs[1]->metadata['filters']['agent'])->toBe($this->esther->ulid);
    });
});

describe('🛡️ attaques', function () {
    it('neutralise les formules', function () {
        expect(json_encode(statsSheets(statsExport())['Par agent']))->toContain("'=HYPERLINK");
    });

    it('un agent n\'apprend pas le nom d\'une campagne ou d\'une équipe hors de ses appels', function () {
        $secret = Team::factory()->create(['name' => 'Équipe secrète']);
        statsExportLogin($this->esther);
        $content = json_encode(statsSheets(statsExport(['campaign' => $this->csat->ulid, 'team' => $secret->ulid])->assertOk()), JSON_UNESCAPED_UNICODE);

        expect($content)->not->toContain('CSAT')->not->toContain('secrète');
    });

    it('pilotage sans droit d\'export : refus, et rien n\'est tracé', function () {
        $this->supervisor->roles->first()->revokePermissionTo(Permission::CampaignsExport->value);
        statsExportLogin($this->supervisor->fresh());

        statsExport()->assertForbidden();
        $this->postJson('/v1/campaigns/statistics/pdf')->assertForbidden();
        expect(AuditLog::query()->where('action', 'campaign.statistics-exported')->exists())->toBeFalse();
    });

    it('refuse sans droit sur les campagnes ou sans authentification', function () {
        statsExportLogin(User::factory()->create());
        statsExport()->assertForbidden();
        $this->postJson('/v1/campaigns/statistics/pdf')->assertForbidden();

        test()->flushSession();
        app('auth')->forgetGuards();
        statsExport()->assertUnauthorized();
    });

    it('rejette les filtres malformés et une période abusive', function () {
        statsExport(['agent' => "1' OR 1=1--"])->assertUnprocessable();
        statsExport(['from' => '2020-01-01', 'to' => '2026-01-01'])->assertUnprocessable();
        $this->postJson('/v1/campaigns/statistics/pdf', ['campaign' => ['x']])->assertUnprocessable();
    });

    it('limite le débit', function () {
        foreach (range(1, 10) as $ignored) {
            statsExport()->assertOk();
        }
        statsExport()->assertTooManyRequests();
    });
});
