<?php

/*
 * US-3.1 — Catégories rattachées aux équipes (plusieurs-à-plusieurs), décision « choix filtré » :
 * l'agent ne voit et n'utilise que les catégories de son équipe ; aucun routage automatique.
 *
 * Règles :
 * - une catégorie sans aucun rattachement (ni propre, ni hérité) reste ouverte à toutes les équipes ;
 * - une sous-catégorie sans rattachement propre hérite des équipes de sa catégorie parente.
 */

use App\Domain\Ticket\TicketStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->support = Team::factory()->create(['name' => 'Support']);
    $this->billing = Team::factory()->create(['name' => 'Facturation']);
});

function linkTeams(TicketCategory $category, Team ...$teams): void
{
    $category->teams()->sync(array_map(fn (Team $team) => $team->id, $teams));
}

function createTicketWith(TicketCategory $category, array $overrides = []): TestResponse
{
    return test()->postJson('/v1/tickets', array_merge([
        'customer_id' => Customer::factory()->withPhone()->create()->ulid,
        'category_id' => $category->ulid,
        'channel' => 'phone',
        'priority' => 'normal',
        'subject' => 'Coupure internet',
        'description' => 'Plus de connexion depuis hier.',
    ], $overrides));
}

describe('administration', function () {
    it('rattache une catégorie à plusieurs équipes, puis modifie et retire les rattachements', function () {
        signedInAdmin();
        $category = TicketCategory::factory()->create();

        $this->putJson("/v1/admin/ticket-categories/{$category->ulid}/teams", ['team_ids' => [$this->support->ulid, $this->billing->ulid]])
            ->assertOk()
            ->assertJsonCount(2, 'data.teams');

        $this->putJson("/v1/admin/ticket-categories/{$category->ulid}/teams", ['team_ids' => [$this->billing->ulid]])
            ->assertOk()
            ->assertJsonPath('data.teams.0.id', $this->billing->ulid);

        $this->putJson("/v1/admin/ticket-categories/{$category->ulid}/teams", ['team_ids' => []])->assertOk()->assertJsonCount(0, 'data.teams');

        $audit = AuditLog::query()->where('action', 'category.teams-updated')->latest('id')->first();
        expect($audit?->metadata['removed'])->toEqual([$this->billing->ulid]);
    });

    it('rattache plusieurs catégories (et sous-catégories) à une équipe depuis l\'écran Équipes', function () {
        signedInAdmin();
        $root = TicketCategory::factory()->create();
        $child = TicketCategory::factory()->create(['parent_id' => $root->id]);
        $other = TicketCategory::factory()->create();

        $this->putJson("/v1/admin/teams/{$this->support->ulid}/categories", ['category_ids' => [$root->ulid, $child->ulid, $other->ulid]])
            ->assertOk()
            ->assertJsonCount(3, 'data.categories');

        expect($this->support->categories()->pluck('ticket_categories.id')->all())->toEqualCanonicalizing([$root->id, $child->id, $other->id]);
        $this->getJson('/v1/admin/ticket-categories')->assertJsonPath('data.0.teams.0.id', $this->support->ulid);
    });

    it('supprimer une équipe ou une catégorie retire ses rattachements (aucune ligne orpheline)', function () {
        $category = TicketCategory::factory()->create();
        linkTeams($category, $this->support);

        $category->delete();

        expect(DB::table('team_ticket_category')->count())->toBe(0);
    });

    it('🛡️ réservé aux permissions de gestion des référentiels', function () {
        signedInAdmin('agent');
        $category = TicketCategory::factory()->create();

        $this->putJson("/v1/admin/ticket-categories/{$category->ulid}/teams", ['team_ids' => [$this->support->ulid]])->assertForbidden();
        $this->putJson("/v1/admin/teams/{$this->support->ulid}/categories", ['category_ids' => [$category->ulid]])->assertForbidden();
    });

    it('🛡️ refuse des identifiants inconnus, en double ou mal formés', function () {
        signedInAdmin();
        $category = TicketCategory::factory()->create();

        $this->putJson("/v1/admin/ticket-categories/{$category->ulid}/teams", ['team_ids' => ['01JZZZZZZZZZZZZZZZZZZZZZZZ']])
            ->assertUnprocessable()->assertJsonValidationErrors('team_ids.0');
        $this->putJson("/v1/admin/ticket-categories/{$category->ulid}/teams", ['team_ids' => [$this->support->ulid, $this->support->ulid]])
            ->assertUnprocessable();
        $this->putJson("/v1/admin/teams/{$this->support->ulid}/categories", ['category_ids' => "1' OR '1'='1"])
            ->assertUnprocessable()->assertJsonValidationErrors('category_ids');
    });
});

describe('choix filtré pour l\'agent', function () {
    it('l\'agent ne voit que les catégories de son équipe et celles ouvertes à tous', function () {
        $mine = TicketCategory::factory()->create(['name' => 'Internet']);
        $theirs = TicketCategory::factory()->create(['name' => 'Facture']);
        $open = TicketCategory::factory()->create(['name' => 'Autre']);
        linkTeams($mine, $this->support);
        linkTeams($theirs, $this->billing);
        signedInMember($this->support);

        $names = collect($this->getJson('/v1/ticket-categories')->assertOk()->json('data'))->pluck('name')->all();

        expect($names)->toContain('Internet', 'Autre')->not->toContain('Facture');
    });

    it('une sous-catégorie hérite des équipes de son parent, sauf rattachement propre', function () {
        $root = TicketCategory::factory()->create(['name' => 'Réseau']);
        $inherited = TicketCategory::factory()->create(['name' => 'Lenteur', 'parent_id' => $root->id]);
        $own = TicketCategory::factory()->create(['name' => 'Fibre', 'parent_id' => $root->id]);
        linkTeams($root, $this->billing);
        linkTeams($own, $this->support);
        signedInMember($this->support);

        $tree = collect($this->getJson('/v1/ticket-categories')->json('data'))->keyBy('name');

        // Le parent reste affiché comme regroupement, mais n'est pas sélectionnable pour cette équipe.
        expect($tree['Réseau']['selectable'])->toBeFalse()
            ->and(collect($tree['Réseau']['children'])->pluck('name')->all())->toBe(['Fibre']);
    });

    it('🛡️ l\'API refuse une catégorie d\'une autre équipe, même envoyée à la main', function () {
        $theirs = TicketCategory::factory()->create();
        linkTeams($theirs, $this->billing);
        signedInMember($this->support);

        createTicketWith($theirs)->assertUnprocessable()->assertJsonValidationErrors('category_id');
        createTicketWith(TicketCategory::factory()->create())->assertCreated();
    });

    it('🛡️ la modification d\'un ticket respecte aussi les catégories de son équipe', function () {
        $theirs = TicketCategory::factory()->create();
        linkTeams($theirs, $this->billing);
        $agent = signedInMember($this->support);
        $ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->support->id, 'assignee_id' => $agent->id]);

        $this->patchJson("/v1/tickets/{$ticket->ulid}", ['category_id' => $theirs->ulid, 'version' => $ticket->version])
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
    });

    it('le superviseur voit toutes les catégories, avec leurs équipes, pour orienter un ticket', function () {
        $theirs = TicketCategory::factory()->create(['name' => 'Facture']);
        linkTeams($theirs, $this->billing);
        signedInMember($this->support, 'supervisor');

        $node = collect($this->getJson('/v1/ticket-categories')->json('data'))->firstWhere('name', 'Facture');

        expect($node['teams'])->toBe([$this->billing->ulid]);
    });

    it('🛡️ un superviseur qui oriente vers une équipe doit choisir une catégorie de cette équipe', function () {
        $theirs = TicketCategory::factory()->create();
        linkTeams($theirs, $this->billing);
        signedInMember($this->support, 'supervisor');

        createTicketWith($theirs, ['team_id' => $this->support->ulid])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        createTicketWith($theirs, ['team_id' => $this->billing->ulid])->assertCreated();
    });
});

it('⚡ toutes les clés étrangères du rattachement sont indexées', function () {
    $indexes = collect(DB::select("SELECT indexdef FROM pg_indexes WHERE tablename = 'team_ticket_category'"))->pluck('indexdef')->implode("\n");

    expect($indexes)->toContain('(team_id, ticket_category_id)')->toContain('(ticket_category_id)');
});
