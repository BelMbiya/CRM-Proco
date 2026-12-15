<?php

/*
 * US-1.3 — File de tickets : visibilité par équipe (anti-BOLA), filtres, recherche, curseur.
 */

use App\Domain\Ticket\TicketPriority;
use App\Domain\Ticket\TicketStatus;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;

/**
 * @return list<string>
 */
function queueReferences(string $query = ''): array
{
    return collect(test()->getJson('/v1/tickets'.$query)->assertOk()->json('data'))->pluck('reference')->sort()->values()->all();
}

describe('visibilité', function () {
    it('montre à l\'agent la file de son équipe, ses tickets créés et ceux qui lui sont assignés', function () {
        $team = Team::factory()->create();
        $otherTeam = Team::factory()->create();
        $agent = signedInMember($team);

        Ticket::factory()->create(['team_id' => $team->id, 'reference' => 'T-EQUIPE']);
        Ticket::factory()->create(['team_id' => $otherTeam->id, 'created_by' => $agent->id, 'reference' => 'T-CREE']);
        Ticket::factory()->assignedTo($agent)->create(['team_id' => $otherTeam->id, 'reference' => 'T-ASSIGNE']);
        Ticket::factory()->create(['team_id' => $otherTeam->id, 'reference' => 'T-INVISIBLE']);

        expect(queueReferences())->toBe(['T-ASSIGNE', 'T-CREE', 'T-EQUIPE']);
    });

    it('montre tout avec la permission « voir tous les tickets »', function () {
        signedInMember(Team::factory()->create(), 'quality');
        Ticket::factory()->count(3)->create();

        expect(queueReferences())->toHaveCount(3);
    });

    it('🛡️ répond 404 (et non 403) sur le ticket d\'une autre équipe : aucune énumération', function () {
        signedInMember(Team::factory()->create());
        $foreign = Ticket::factory()->create();

        $this->getJson("/v1/tickets/{$foreign->ulid}")->assertNotFound();
    });

    it('🛡️ un utilisateur sans équipe ni permission globale ne voit que ses propres tickets', function () {
        $agent = signedInAdmin('agent');
        Ticket::factory()->create(['created_by' => $agent->id, 'reference' => 'T-MIEN']);
        Ticket::factory()->create(['reference' => 'T-AUTRE']);

        expect(queueReferences())->toBe(['T-MIEN']);
    });

    it('🛡️ refuse la file sans la permission tickets.view', function () {
        $user = signedInAdmin('agent');
        $user->syncRoles([]);

        $this->getJson('/v1/tickets')->assertForbidden();
    });
});

describe('fiche', function () {
    it('affiche le ticket avec ses relations et la description', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id, 'description' => 'Détail complet']);

        $this->getJson("/v1/tickets/{$ticket->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $ticket->ulid)
            ->assertJsonPath('data.description', 'Détail complet')
            ->assertJsonPath('data.customer.phone', $ticket->customer->primaryPhone?->phone)
            ->assertJsonMissingPath('data.created_by_id');
    });

    it('fournit le numéro du client prêt à afficher, comme les autres écrans', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $ticket->customer->primaryPhone()->update(['phone' => '+243812345678']);

        $this->getJson("/v1/tickets/{$ticket->ulid}")
            ->assertOk()
            ->assertJsonPath('data.customer.phone', '+243812345678')
            ->assertJsonPath('data.customer.phone_display', '+243 812 345 678');

        $this->getJson('/v1/tickets')
            ->assertOk()
            ->assertJsonPath('data.0.customer.phone_display', '+243 812 345 678');
    });

    it('laisse le numéro affiché vide quand le client n\'a aucun numéro', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);
        $ticket->customer->phones()->delete();

        $customer = $this->getJson("/v1/tickets/{$ticket->ulid}")->assertOk()->json('data.customer');

        expect($customer)->toHaveKey('phone_display')
            ->and($customer['phone'])->toBeNull()
            ->and($customer['phone_display'])->toBeNull();
    });
});

describe('filtres', function () {
    beforeEach(function () {
        $this->team = Team::factory()->create();
        $this->agent = signedInMember($this->team);
    });

    it('filtre par statut (plusieurs valeurs) et par « ouverts »', function () {
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'T-NEW']);
        Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'reference' => 'T-PROG']);
        Ticket::factory()->inStatus(TicketStatus::Closed)->create(['team_id' => $this->team->id, 'reference' => 'T-CLOS']);

        expect(queueReferences('?filter[status]=new,closed'))->toBe(['T-CLOS', 'T-NEW'])
            ->and(queueReferences('?filter[status]=open'))->toBe(['T-NEW', 'T-PROG']);
    });

    it('filtre par priorité', function () {
        Ticket::factory()->create(['team_id' => $this->team->id, 'priority' => TicketPriority::Critical, 'reference' => 'T-CRIT']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'priority' => TicketPriority::Low, 'reference' => 'T-LOW']);

        expect(queueReferences('?filter[priority]=critical'))->toBe(['T-CRIT']);
    });

    it('filtre par assigné : moi, non assigné', function () {
        Ticket::factory()->assignedTo($this->agent)->create(['team_id' => $this->team->id, 'reference' => 'T-MOI']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'T-LIBRE']);
        Ticket::factory()->assignedTo(userWithRole('agent'))->create(['team_id' => $this->team->id, 'reference' => 'T-COLLEGUE']);

        expect(queueReferences('?filter[assignee]=me'))->toBe(['T-MOI'])
            ->and(queueReferences('?filter[assignee]=none'))->toBe(['T-LIBRE']);
    });

    it('filtre par catégorie, sous-catégories comprises', function () {
        $billing = TicketCategory::factory()->create();
        $sub = TicketCategory::factory()->childOf($billing)->create();
        Ticket::factory()->create(['team_id' => $this->team->id, 'category_id' => $billing->id, 'reference' => 'T-RACINE']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'category_id' => $sub->id, 'reference' => 'T-SOUS']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'T-AILLEURS']);

        expect(queueReferences("?filter[category]={$billing->ulid}"))->toBe(['T-RACINE', 'T-SOUS'])
            ->and(queueReferences("?filter[category]={$sub->ulid}"))->toBe(['T-SOUS']);
    });

    it('filtre par client', function () {
        $customer = Customer::factory()->withPhone()->create();
        Ticket::factory()->create(['team_id' => $this->team->id, 'customer_id' => $customer->id, 'reference' => 'T-CLIENT']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'T-AUTRE']);

        expect(queueReferences("?filter[customer]={$customer->ulid}"))->toBe(['T-CLIENT']);
    });

    it('filtre par période de création', function () {
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'T-VIEUX', 'created_at' => '2026-01-10 10:00:00+00']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'T-RECENT', 'created_at' => '2026-06-10 10:00:00+00']);

        expect(queueReferences('?filter[created_from]=2026-06-01&filter[created_to]=2026-06-30'))->toBe(['T-RECENT']);
    });

    it('recherche par référence, objet ou téléphone', function () {
        $customer = Customer::factory()->withPhone('+243991234567')->create();
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'PRC-2026-000042', 'subject' => 'Coupure réseau']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'PRC-2026-000043', 'subject' => 'Facture double']);
        Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'PRC-2026-000044', 'customer_id' => $customer->id]);

        expect(queueReferences('?filter[search]=prc-2026-000042'))->toBe(['PRC-2026-000042'])
            ->and(queueReferences('?filter[search]=FACTURE'))->toBe(['PRC-2026-000043'])
            ->and(queueReferences('?filter[search]='.urlencode('099 123 4567')))->toBe(['PRC-2026-000044']);
    });

    it('🛡️ refuse un filtre ou une valeur inconnus (400)', function (string $query) {
        $this->getJson('/v1/tickets'.$query)->assertStatus(400);
    })->with([
        '?filter[foo]=bar',
        '?filter[status]=volatilise',
        '?filter[priority]=urgentissime',
        '?filter[assignee]=nimporte',
        '?filter[created_from]=hier',
        '?sort=reference',
    ]);

    it('🛡️ un filtre d\'équipe ne contourne pas la visibilité', function () {
        $foreign = Team::factory()->create();
        Ticket::factory()->create(['team_id' => $foreign->id]);

        expect(queueReferences("?filter[team]={$foreign->ulid}"))->toBe([]);
    });
});

describe('pagination', function () {
    it('pagine par curseur, plus récents d\'abord, sans doublon ni oubli', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        Ticket::factory()->count(5)->create(['team_id' => $team->id]);

        $seen = [];
        $url = '/v1/tickets?per_page=2';

        while ($url !== null) {
            $page = $this->getJson($url)->assertOk();
            $seen = array_merge($seen, collect($page->json('data'))->pluck('id')->all());
            $cursor = $page->json('meta.next_cursor');
            $url = $cursor === null ? null : '/v1/tickets?per_page=2&cursor='.$cursor;
        }

        $expected = Ticket::query()->orderByDesc('id')->pluck('ulid')->all();
        expect($seen)->toBe($expected);
    });

    it('🛡️ borne la taille de page', function () {
        signedInMember(Team::factory()->create());

        $this->getJson('/v1/tickets?per_page=500')->assertUnprocessable();
    });
});
