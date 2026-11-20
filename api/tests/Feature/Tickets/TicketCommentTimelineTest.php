<?php

/*
 * US-1.6 — Commentaires et notes internes ; US-1.8 — Chronologie du ticket.
 */

use App\Domain\Ticket\TicketStatus;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->agent = signedInMember($this->team);
    $this->ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);
});

describe('commentaires', function () {
    it('ajoute un commentaire public : il horodate la première réponse', function () {
        $this->postJson("/v1/tickets/{$this->ticket->ulid}/comments", ['body' => 'Nous avons transmis au service facturation.'])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', false)
            ->assertJsonPath('data.author.id', $this->agent->ulid)
            ->assertJsonPath('data.body', 'Nous avons transmis au service facturation.');

        $first = $this->ticket->fresh()?->first_response_at;
        expect($first)->not->toBeNull();

        $this->travel(5)->minutes();
        $this->postJson("/v1/tickets/{$this->ticket->ulid}/comments", ['body' => 'Relance.'])->assertCreated();
        expect($this->ticket->fresh()?->first_response_at?->equalTo($first))->toBeTrue();
    });

    it('une note interne ne compte pas comme première réponse', function () {
        $this->postJson("/v1/tickets/{$this->ticket->ulid}/comments", ['body' => 'Client difficile.', 'is_internal' => true])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', true);

        expect($this->ticket->fresh()?->first_response_at)->toBeNull();
    });

    it('🛡️ conserve le texte tel quel (aucun HTML interprété côté API)', function () {
        $payload = '<img src=x onerror=alert(1)>';

        $this->postJson("/v1/tickets/{$this->ticket->ulid}/comments", ['body' => $payload])
            ->assertCreated()
            ->assertJsonPath('data.body', $payload);
    });

    it('valide le contenu', function (mixed $body) {
        $this->postJson("/v1/tickets/{$this->ticket->ulid}/comments", ['body' => $body])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    })->with(['', '   ', str_repeat('a', 10001), [['tableau']]]);

    it('🛡️ refuse le commentaire sur un ticket invisible (404) ou sans permission (403)', function () {
        $foreign = Ticket::factory()->create();
        $this->postJson("/v1/tickets/{$foreign->ulid}/comments", ['body' => 'Intrusion'])->assertNotFound();

        $this->flushSession();
        app('auth')->forgetGuards();
        signedInMember($this->team, 'quality');
        $this->postJson("/v1/tickets/{$this->ticket->ulid}/comments", ['body' => 'Lecture seule'])->assertForbidden();

        expect(TicketComment::query()->count())->toBe(0);
    });
});

describe('chronologie', function () {
    it('fusionne création, assignations, statuts et commentaires dans l\'ordre', function () {
        $team = Team::factory()->create();
        $this->flushSession();
        app('auth')->forgetGuards();
        $supervisor = signedInMember($team, 'supervisor');
        $agent = userWithRole('agent', ['team_id' => $team->id]);

        $id = $this->postJson('/v1/tickets', [
            'customer_id' => Customer::factory()->withPhone()->create()->ulid,
            'category_id' => TicketCategory::factory()->create()->ulid,
            'channel' => 'phone', 'priority' => 'normal', 'subject' => 'Coupure', 'description' => 'Plus de réseau.',
        ])->assertCreated()->json('data.id');

        $this->travel(1)->minutes();
        $this->postJson("/v1/tickets/{$id}/assign", ['assignee_id' => $agent->ulid, 'version' => 1])->assertOk();
        $this->travel(1)->minutes();
        $this->postJson("/v1/tickets/{$id}/comments", ['body' => 'Pris en charge.', 'is_internal' => true])->assertCreated();
        $this->travel(1)->minutes();
        $this->postJson("/v1/tickets/{$id}/transitions", ['transition' => 'start', 'version' => 2])->assertOk();

        $events = $this->getJson("/v1/tickets/{$id}/timeline")->assertOk()->json('data');

        expect(array_column($events, 'type'))->toBe(['status', 'assignment', 'status', 'comment', 'status'])
            ->and($events[0]['data']['to']['value'])->toBe('new')
            ->and($events[1]['data']['to_assignee']['id'])->toBe($agent->ulid)
            ->and($events[2]['data']['to']['value'])->toBe('assigned')
            ->and($events[3]['data']['is_internal'])->toBeTrue()
            ->and($events[4]['data']['transition']['value'])->toBe('start')
            ->and($events[4]['actor']['id'])->toBe($supervisor->ulid);
    });

    it('🛡️ la chronologie d\'un ticket invisible répond 404', function () {
        $foreign = Ticket::factory()->create();

        $this->getJson("/v1/tickets/{$foreign->ulid}/timeline")->assertNotFound();
    });
});
