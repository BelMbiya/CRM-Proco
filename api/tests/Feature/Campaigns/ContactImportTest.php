<?php

/*
 * US-3.4 — Liste d'appels : import CSV / Excel en file d'attente, numéros normalisés (+243…),
 * doublons fusionnés, clients existants reconnus par leur numéro.
 */

use App\Domain\Campaign\CampaignTransition;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\Team;
use App\Services\Campaigns\CampaignManager;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->supervisor = signedInMember($this->team, 'supervisor');
    $this->campaign = importCampaign($this->supervisor, $this->team);
});

it('importe un CSV : numéros normalisés, doublons et lignes invalides comptés, clients reconnus', function () {
    $known = Customer::factory()->create(['name' => 'Dorcas Mbuyi']);
    CustomerPhone::query()->create(['customer_id' => $known->id, 'phone' => '+243822241932', 'is_primary' => true]);

    $csv = "Numéro de téléphone;Nom\n815698378;Kale\n0815698378;Doublon\nx;Invalide\n+243 82 224 19 32;Dorcas\n";

    $import = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => csvUpload($csv)])
        ->assertStatus(202)->json('data');

    $this->getJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports/{$import['id']}")
        ->assertOk()
        ->assertJsonPath('data.status', 'done')
        ->assertJsonPath('data.total_rows', 4)
        ->assertJsonPath('data.created_count', 2)
        ->assertJsonPath('data.duplicate_count', 1)
        ->assertJsonPath('data.invalid_count', 1)
        ->assertJsonPath('data.recognized_count', 1)
        ->assertJsonPath('data.errors.0', ['line' => 4, 'reason' => 'Numéro de téléphone invalide.']);

    expect(CampaignContact::query()->where('phone', '+243815698378')->sole()->name)->toBe('Kale')
        ->and(CampaignContact::query()->where('phone', '+243822241932')->sole()->customer_id)->toBe($known->id)
        // Numéro connu : l'identité de la fiche client fait foi sur le nom du fichier (« Dorcas »).
        ->and(CampaignContact::query()->where('phone', '+243822241932')->sole()->name)->toBe('Dorcas Mbuyi');
});

// Régression : sans le drapeau /u, « é » (2 octets en UTF-8) ne correspondait pas à [ée] ; l'en-tête
// « Numéro » passait pour un numéro invalide et les noms étaient perdus.
it('reconnaît un en-tête accentué, en minuscules comme en majuscules', function (string $header) {
    $csv = "{$header};Nom\n815698378;Kale\n";

    $import = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => csvUpload($csv)])
        ->assertStatus(202)->json('data');

    $this->getJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports/{$import['id']}")
        ->assertJsonPath('data.total_rows', 1)
        ->assertJsonPath('data.created_count', 1)
        ->assertJsonPath('data.invalid_count', 0);

    expect(CampaignContact::query()->where('phone', '+243815698378')->sole()->name)->toBe('Kale');
})->with(['Numéro', 'NUMÉRO', 'Téléphone', 'Numero']);

it('importe un fichier Excel, avec ou sans ligne d\'en-tête', function () {
    $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['815698378', 'Kale']));
    $writer->addRow(Row::fromValues(['816205323', 'Jessica']));
    $writer->close();

    $import = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", [
        'file' => new UploadedFile($path, 'liste.xlsx', null, null, true),
    ])->assertStatus(202)->json('data');

    $this->getJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports/{$import['id']}")
        ->assertJsonPath('data.created_count', 2);
});

it('réimporter la même liste ne crée aucun doublon (unicité en base)', function () {
    $csv = "Téléphone\n815698378\n816205323\n";
    $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => csvUpload($csv)]);
    $second = $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => csvUpload($csv)])->json('data');

    $this->getJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports/{$second['id']}")
        ->assertJsonPath('data.created_count', 0)->assertJsonPath('data.duplicate_count', 2);
    expect(CampaignContact::query()->count())->toBe(2);
});

it('ajoute un contact à la main et donne l\'avancement de la liste', function () {
    $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contacts", ['phone' => '0815698378', 'name' => 'Kale'])
        ->assertCreated()->assertJsonPath('data.phone', '+243815698378');
    $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contacts", ['phone' => '+243815698378'])->assertStatus(409);

    $this->getJson("/v1/campaigns/{$this->campaign->ulid}/progress")
        ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.by_status.pending', 1);
});

describe('🛡️ attaques', function () {
    it('l\'agent ne peut pas importer ni ajouter de contacts', function () {
        $this->flushSession();
        app('auth')->forgetGuards();
        signedInMember($this->team, 'agent');

        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => csvUpload("815698378\n")])->assertForbidden();
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contacts", ['phone' => '815698378'])->assertForbidden();
    });

    it('refuse un type de fichier non prévu (ex. exécutable déguisé) ou trop lourd', function () {
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => UploadedFile::fake()->create('liste.exe', 10)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => UploadedFile::fake()->create('liste.csv', 6000)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    });

    it('n\'importe pas dans une campagne terminée', function () {
        $running = importCampaign($this->supervisor, $this->team, launch: true);
        app(CampaignManager::class)->transition($this->supervisor, $running, CampaignTransition::Complete, $running->version);

        $this->postJson("/v1/campaigns/{$running->ulid}/contact-imports", ['file' => csvUpload("815698378\n")])->assertStatus(409);
    });

    it('un import d\'une autre campagne répond 404', function () {
        $other = importCampaign($this->supervisor, $this->team);
        $import = $this->postJson("/v1/campaigns/{$other->ulid}/contact-imports", ['file' => csvUpload("815698378\n")])->json('data');

        $this->getJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports/{$import['id']}")->assertNotFound();
    });

    it('un nom piégé (formule) est stocké comme simple texte, tronqué', function () {
        $csv = "Téléphone;Nom\n815698378;=HYPERLINK(\"http://evil\")".str_repeat('a', 200)."\n";
        $this->postJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports", ['file' => csvUpload($csv)]);

        $name = CampaignContact::query()->sole()->name;
        expect($name)->toStartWith('=HYPERLINK')->and(mb_strlen((string) $name))->toBe(120);
    });
});
