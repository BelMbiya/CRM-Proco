<?php

/*
 * Correctif — un export ou un import ne tourne plus jamais « à l'infini ».
 *
 * Cause constatée le 13/12/2026 : aucun worker ne consommait la file `long` ; l'export restait
 * « pending » et l'interface affichait « Préparation… » sans fin. Garanties ajoutées :
 *  - prise en charge atomique (compare-and-set pending → processing) : un seul worker traite une demande ;
 *  - un job tué (délai dépassé, worker arrêté) passe la demande en échec via `failed()` ;
 *  - `crm:reap-stalled-work` (toutes les 5 min) met en échec, avec un message clair, une demande jamais
 *    prise en charge ou bloquée en traitement ; un job arrivé après coup ne la relance pas.
 */

use App\Jobs\GenerateCampaignExport;
use App\Jobs\GenerateTicketExport;
use App\Jobs\ImportCampaignContacts;
use App\Models\Campaign;
use App\Models\CampaignExport;
use App\Models\ContactImport;
use App\Models\Team;
use App\Models\TicketExport;
use App\Models\User;
use App\Services\Campaigns\CampaignExporter;
use App\Services\Campaigns\CampaignManager;
use App\Services\Campaigns\ContactListImporter;
use App\Services\Campaigns\QuestionnaireManager;
use App\Services\Tickets\TicketExporter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    $this->team = Team::factory()->create();
    $this->owner = userWithRole('admin');
    $this->campaign = stalledWorkCampaign($this->owner, $this->team);
});

function stalledWorkCampaign(User $owner, Team $team): Campaign
{
    $questionnaire = app(QuestionnaireManager::class)->create($owner, 'Q '.Str::random(6), null);
    app(QuestionnaireManager::class)->publish($owner, $questionnaire, 1);

    return app(CampaignManager::class)->create($owner, ['name' => 'Campagne '.Str::random(6), 'questionnaire_version_id' => $questionnaire->versions()->sole()->id], [$team->ulid]);
}

function stalledTicketExport(User $user, string $status, int $minutesAgo): TicketExport
{
    $export = TicketExport::query()->create(['user_id' => $user->id, 'filters' => [], 'status' => $status, 'expires_at' => now()->addDay()]);
    DB::table('ticket_exports')->where('id', $export->id)->update(['created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo)]);

    return $export->refresh();
}

function stalledCampaignExport(int $campaignId, User $user, string $status, int $minutesAgo): CampaignExport
{
    $export = CampaignExport::query()->create(['campaign_id' => $campaignId, 'user_id' => $user->id, 'filters' => [], 'status' => $status, 'expires_at' => now()->addDay()]);
    DB::table('campaign_exports')->where('id', $export->id)->update(['created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo)]);

    return $export->refresh();
}

function stalledImport(int $campaignId, User $user, string $status, int $minutesAgo): ContactImport
{
    $import = ContactImport::query()->create(['campaign_id' => $campaignId, 'user_id' => $user->id, 'original_name' => 'liste.csv', 'path' => 'imports/x.csv', 'status' => $status]);
    DB::table('contact_imports')->where('id', $import->id)->update(['created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo)]);

    return $import->refresh();
}

describe('crm:reap-stalled-work', function () {
    it('met en échec une demande jamais prise en charge, avec un message qui dit quoi faire', function () {
        $export = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::PENDING, 31);

        $this->artisan('crm:reap-stalled-work')->assertSuccessful();

        expect($export->refresh()->status)->toBe(CampaignExport::FAILED)
            ->and($export->error)->toContain('n\'a pas démarré')->toContain('administrateur');
    });

    it('met en échec un traitement interrompu (au-delà du délai maximal d\'un job)', function () {
        $export = stalledTicketExport($this->owner, TicketExport::PROCESSING, 21);

        $this->artisan('crm:reap-stalled-work')->assertSuccessful();

        expect($export->refresh()->status)->toBe(TicketExport::FAILED)
            ->and($export->error)->toContain('interrompu');
    });

    it('met en échec un import de liste bloqué, avec un rapport lisible', function () {
        $import = stalledImport($this->campaign->id, $this->owner, ContactImport::PENDING, 45);

        $this->artisan('crm:reap-stalled-work')->assertSuccessful();

        $import->refresh();
        expect($import->status)->toBe(ContactImport::FAILED)
            ->and($import->finished_at)->not->toBeNull()
            ->and($import->errors[0]['line'])->toBe(0)
            ->and($import->errors[0]['reason'])->toContain('n\'a pas démarré');
    });

    it('ne touche ni aux demandes récentes ni aux demandes terminées', function () {
        $recentPending = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::PENDING, 5);
        $recentProcessing = stalledTicketExport($this->owner, TicketExport::PROCESSING, 10);
        $ready = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::READY, 120);
        $done = stalledImport($this->campaign->id, $this->owner, ContactImport::DONE, 120);

        $this->artisan('crm:reap-stalled-work')->assertSuccessful();

        expect($recentPending->refresh()->status)->toBe(CampaignExport::PENDING)
            ->and($recentProcessing->refresh()->status)->toBe(TicketExport::PROCESSING)
            ->and($ready->refresh()->status)->toBe(CampaignExport::READY)
            ->and($done->refresh()->status)->toBe(ContactImport::DONE);
    });

    it('⚡ un job arrivé après la mise en échec ne relance pas la demande', function () {
        $export = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::PENDING, 31);
        $this->artisan('crm:reap-stalled-work')->assertSuccessful();

        (new GenerateCampaignExport($export->id))->handle(app(CampaignExporter::class));

        expect($export->refresh()->status)->toBe(CampaignExport::FAILED)
            ->and($export->path)->toBeNull();
    });
});

describe('prise en charge atomique', function () {
    it('⚡ une demande déjà prise par un autre worker n\'est pas traitée deux fois', function () {
        $export = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::PENDING, 0);

        expect(CampaignExport::claim($export->id))->not->toBeNull()
            ->and(CampaignExport::claim($export->id))->toBeNull();
    });

    it('⚡ le second job d\'un même export n\'écrit aucun fichier', function () {
        $export = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::PENDING, 0);
        CampaignExport::claim($export->id);

        (new GenerateCampaignExport($export->id))->handle(app(CampaignExporter::class));

        expect($export->refresh()->status)->toBe(CampaignExport::PROCESSING)
            ->and($export->path)->toBeNull();
    });
});

describe('job tué (délai dépassé, worker arrêté)', function () {
    it('passe l\'export de campagne en échec', function () {
        $export = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::PROCESSING, 0);

        (new GenerateCampaignExport($export->id))->failed(new RuntimeException('timeout'));

        expect($export->refresh()->status)->toBe(CampaignExport::FAILED)->and($export->error)->toContain('interrompu');
    });

    it('passe l\'export de tickets en échec', function () {
        $export = stalledTicketExport($this->owner, TicketExport::PENDING, 0);

        (new GenerateTicketExport($export->id))->failed(new RuntimeException('timeout'));

        expect($export->refresh()->status)->toBe(TicketExport::FAILED);
    });

    it('passe l\'import de liste en échec', function () {
        $import = stalledImport($this->campaign->id, $this->owner, ContactImport::PROCESSING, 0);

        (new ImportCampaignContacts($import->id))->failed(new RuntimeException('timeout'));

        expect($import->refresh()->status)->toBe(ContactImport::FAILED)->and($import->finished_at)->not->toBeNull();
    });

    it('ne dégrade jamais une demande déjà terminée', function () {
        $export = stalledCampaignExport($this->campaign->id, $this->owner, CampaignExport::READY, 0);

        (new GenerateCampaignExport($export->id))->failed(new RuntimeException('tardif'));

        expect($export->refresh()->status)->toBe(CampaignExport::READY);
    });
});

it('est planifiée toutes les 5 minutes, sans chevauchement', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'crm:reap-stalled-work'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('les jobs traitent toujours normalement une demande en attente', function () {
    $export = stalledTicketExport($this->owner, TicketExport::PENDING, 0);
    (new GenerateTicketExport($export->id))->handle(app(TicketExporter::class));
    expect($export->refresh()->status)->toBe(TicketExport::READY);

    $import = stalledImport($this->campaign->id, $this->owner, ContactImport::PENDING, 0);
    Storage::disk('local')->put('imports/x.csv', "telephone\n0815698378\n");
    (new ImportCampaignContacts($import->id))->handle(app(ContactListImporter::class));
    expect($import->refresh()->status)->toBe(ContactImport::DONE);
});
