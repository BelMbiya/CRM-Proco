<?php

/*
 * Bases d'appel par agent (US-B3, US-B4) — importer une base Excel/CSV déjà constituée en
 * l'attribuant, et ajouter à une campagne des clients déjà connus du CRM.
 */

use App\Domain\Ticket\TicketStatus;
use App\Models\CampaignContact;
use App\Models\Customer;
use App\Models\CustomerPhone;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->supervisor = signedInMember($this->team, 'supervisor');
    $this->campaign = importCampaign($this->supervisor, $this->team);
    $this->awa = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Awa Diallo', 'username' => 'awa.diallo', 'email' => 'awa@proco.test']);
    $this->fatou = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Fatou Konaté', 'username' => 'fatou.konate']);
});

function importWith(array $options, string $csv): array
{
    $campaign = test()->campaign;
    $id = test()->post("/v1/campaigns/{$campaign->ulid}/contact-imports", array_merge(['file' => csvUpload($csv)], $options), ['Accept' => 'application/json'])
        ->assertStatus(202)->json('data.id');

    return test()->getJson("/v1/campaigns/{$campaign->ulid}/contact-imports/{$id}")->assertOk()->json('data');
}

function assignedTo(string $phone): ?int
{
    return CampaignContact::query()->where('phone', $phone)->sole()->assigned_to;
}

describe('US-B3 — import attribué', function () {
    it('sans option : comme avant, les numéros arrivent non attribués', function () {
        $report = importWith([], "Téléphone\n0815698378\n");

        expect(assignedTo('+243815698378'))->toBeNull()
            ->and($report['assigned'])->toBe([])
            ->and($report['unassigned_count'])->toBe(1);
    });

    it('« Attribuer à » un agent : toute la liste rejoint sa base', function () {
        $report = importWith(['assignment_mode' => 'agent', 'agents' => [$this->awa->ulid]], "Téléphone\n0815698378\n0816205323\n");

        expect(assignedTo('+243815698378'))->toBe($this->awa->id)
            ->and(assignedTo('+243816205323'))->toBe($this->awa->id)
            ->and($report['assigned'])->toBe([['agent_id' => $this->awa->ulid, 'name' => 'Awa Diallo', 'count' => 2]]);
    });

    it('« Répartir entre » des agents : parts égales', function () {
        $report = importWith(['assignment_mode' => 'distribute', 'agents' => [$this->awa->ulid, $this->fatou->ulid]], "Téléphone\n0815698378\n0816205323\n0822241932\n");

        expect(collect($report['assigned'])->pluck('count', 'agent_id')->all())->toBe([$this->awa->ulid => 2, $this->fatou->ulid => 1]);
    });

    it('colonne « Agent » (identifiant ou e-mail) : prioritaire sur le choix de l\'écran', function () {
        $csv = "Téléphone;Nom;Agent\n0815698378;Kale;fatou.konate\n0816205323;Mado;AWA@proco.test\n0822241932;Dorcas;\n";

        importWith(['assignment_mode' => 'agent', 'agents' => [$this->awa->ulid]], $csv);

        expect(assignedTo('+243815698378'))->toBe($this->fatou->id)
            ->and(assignedTo('+243816205323'))->toBe($this->awa->id)
            ->and(assignedTo('+243822241932'))->toBe($this->awa->id);
    });

    it('agent inconnu ou hors campagne dans le fichier : numéro importé non attribué et signalé', function () {
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id, 'username' => 'hors.equipe']);
        $csv = "Téléphone;Agent\n0815698378;inconnu.total\n0816205323;hors.equipe\n";

        $report = importWith([], $csv);

        expect(assignedTo('+243815698378'))->toBeNull()
            ->and(assignedTo('+243816205323'))->toBeNull()
            ->and($report['unassigned_count'])->toBe(2)
            ->and($report['errors'])->toBe([
                ['line' => 2, 'reason' => 'Agent « inconnu.total » inconnu ou hors des équipes de la campagne : numéro importé sans attribution.'],
                ['line' => 3, 'reason' => 'Agent « hors.equipe » inconnu ou hors des équipes de la campagne : numéro importé sans attribution.'],
            ]);
        expect($outsider->id)->toBeInt();
    });

    it('un numéro déjà dans la campagne n\'est ni dupliqué ni déplacé', function () {
        CampaignContact::query()->create(['campaign_id' => $this->campaign->id, 'phone' => '+243815698378', 'assigned_to' => $this->fatou->id]);

        $report = importWith(['assignment_mode' => 'agent', 'agents' => [$this->awa->ulid]], "Téléphone\n0815698378\n");

        expect(assignedTo('+243815698378'))->toBe($this->fatou->id)
            ->and($report['duplicate_count'])->toBe(1);
    });

    it('🛡️ options d\'attribution validées : mode connu, agents éligibles, un seul agent pour « Attribuer à »', function () {
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        $url = "/v1/campaigns/{$this->campaign->ulid}/contact-imports";
        $post = fn (array $data) => $this->post($url, array_merge(['file' => csvUpload("0815698378\n")], $data), ['Accept' => 'application/json']);

        $post(['assignment_mode' => 'tous'])->assertJsonValidationErrors('assignment_mode');
        $post(['assignment_mode' => 'agent'])->assertJsonValidationErrors('agents');
        $post(['assignment_mode' => 'agent', 'agents' => [$this->awa->ulid, $this->fatou->ulid]])->assertJsonValidationErrors('agents');
        $post(['assignment_mode' => 'distribute', 'agents' => [$outsider->ulid]])->assertJsonValidationErrors('agents.0');
        expect(CampaignContact::query()->count())->toBe(0);
    });
});

describe('US-B4 — ajouter des clients du CRM', function () {
    function crmCustomer(string $name, string $phone, array $attributes = []): Customer
    {
        $customer = Customer::factory()->create(array_merge(['name' => $name], $attributes));
        CustomerPhone::query()->create(['customer_id' => $customer->id, 'phone' => $phone, 'is_primary' => true]);

        return $customer;
    }

    function selection(array $filters, array $options = [], bool $preview = false): TestResponse
    {
        $campaign = test()->campaign;

        $url = "/v1/campaigns/{$campaign->ulid}/customer-imports".($preview ? '/preview' : '');

        return test()->postJson($url, array_merge(['filters' => $filters], $options));
    }

    it('aperçu : nombre de numéros concernés, sans rien ajouter', function () {
        crmCustomer('Kale', '+243815698378', ['preferred_language' => 'ln']);
        crmCustomer('Mado', '+243816205323', ['preferred_language' => 'fr']);

        selection(['language' => 'ln'], preview: true)->assertOk()->assertExactJson(['data' => ['count' => 1, 'already_in_campaign' => 0]]);
        expect(CampaignContact::query()->count())->toBe(0);
    });

    it('ajoute les clients filtrés, reliés à leur fiche, attribués selon l\'option choisie', function () {
        $kale = crmCustomer('Kale Mbuyi', '+243815698378', ['preferred_language' => 'ln']);
        crmCustomer('Mado', '+243816205323', ['preferred_language' => 'fr']);

        $import = selection(['language' => 'ln'], ['assignment_mode' => 'agent', 'agents' => [$this->awa->ulid]])
            ->assertStatus(202)->json('data');
        $report = $this->getJson("/v1/campaigns/{$this->campaign->ulid}/contact-imports/{$import['id']}")->json('data');

        $contact = CampaignContact::query()->sole();
        expect($contact)->phone->toBe('+243815698378')->customer_id->toBe($kale->id)->name->toBe('Kale Mbuyi')->assigned_to->toBe($this->awa->id)
            ->and($report)->toMatchArray(['status' => 'done', 'created_count' => 1, 'recognized_count' => 1, 'source' => 'customers']);
    });

    it('filtres sur les plaintes : catégorie, plainte encore ouverte, période', function () {
        $category = TicketCategory::factory()->create();
        $open = crmCustomer('Ouvert', '+243815698378');
        $closed = crmCustomer('Clos', '+243816205323');
        $other = crmCustomer('Autre catégorie', '+243822241932');
        Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['customer_id' => $open->id, 'category_id' => $category->id, 'team_id' => $this->team->id]);
        Ticket::factory()->inStatus(TicketStatus::Closed)->create(['customer_id' => $closed->id, 'category_id' => $category->id, 'team_id' => $this->team->id]);
        Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['customer_id' => $other->id, 'team_id' => $this->team->id]);

        selection(['ticket_category' => $category->ulid], preview: true)->assertJsonPath('data.count', 2);
        selection(['ticket_category' => $category->ulid, 'ticket_open' => true], preview: true)->assertJsonPath('data.count', 1);
        selection(['ticket_from' => now()->addDay()->toDateString()], preview: true)->assertJsonPath('data.count', 0);
    });

    it('une catégorie parente inclut les plaintes de ses sous-catégories', function () {
        $parent = TicketCategory::factory()->create();
        $child = TicketCategory::factory()->create(['parent_id' => $parent->id]);
        $customer = crmCustomer('Sous-catégorie', '+243815698378');
        Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['customer_id' => $customer->id, 'category_id' => $child->id, 'team_id' => $this->team->id]);

        selection(['ticket_category' => $parent->ulid], preview: true)->assertJsonPath('data.count', 1);
        selection(['ticket_category' => $child->ulid], preview: true)->assertJsonPath('data.count', 1);
    });

    it('sans doublon : un client déjà dans la campagne n\'est pas ajouté deux fois', function () {
        crmCustomer('Kale', '+243815698378');
        CampaignContact::query()->create(['campaign_id' => $this->campaign->id, 'phone' => '+243815698378']);

        selection([], preview: true)->assertExactJson(['data' => ['count' => 1, 'already_in_campaign' => 1]]);
        selection([])->assertStatus(202);

        expect(CampaignContact::query()->count())->toBe(1);
    });

    it('🛡️ filtres en liste blanche, réservé au pilotage', function () {
        selection(['language' => "fr'; DROP TABLE customers;--"], preview: true)->assertJsonValidationErrors('filters.language');
        selection(['ticket_category' => 'pas-un-ulid'], preview: true)->assertJsonValidationErrors('filters.ticket_category');
        selection(['ticket_from' => 'hier'], preview: true)->assertJsonValidationErrors('filters.ticket_from');
        selection(['is_admin' => true], preview: true)->assertJsonValidationErrors('filters');

        deskAs($this->awa);
        selection([], preview: true)->assertForbidden();
    });
});
