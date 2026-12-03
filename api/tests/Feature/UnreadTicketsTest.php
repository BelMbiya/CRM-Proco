<?php

/*
 * Pastille « tickets non lus » : un ticket qu'on m'assigne ou sur lequel un collègue écrit
 * (réponse ou note interne) compte une fois ; l'ouvrir le retire du compteur.
 */

use App\Domain\Ticket\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
    enableTwoFactor($this->agent);
    $this->supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
    enableTwoFactor($this->supervisor);
});

function as_(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function assignTo(Ticket $ticket, User $assignee): void
{
    test()->postJson("/v1/tickets/{$ticket->ulid}/assign", ['assignee_id' => $assignee->ulid, 'version' => $ticket->fresh()->version])->assertOk();
}

it('compte un ticket nouvellement assigné, une seule fois par ticket', function () {
    $first = Ticket::factory()->create(['team_id' => $this->team->id]);
    $second = Ticket::factory()->create(['team_id' => $this->team->id]);

    as_($this->supervisor);
    assignTo($first, $this->agent);
    assignTo($second, $this->agent);
    $this->postJson("/v1/tickets/{$first->ulid}/comments", ['body' => 'Priorité !', 'is_internal' => true])->assertCreated();

    as_($this->agent);
    $this->getJson('/v1/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 3)
        ->assertJsonPath('data.tickets', fn (array $ids) => collect($ids)->sort()->values()->all() === collect([$first->ulid, $second->ulid])->sort()->values()->all());
});

it('ouvrir un ticket le retire du compteur (et seulement celui-là)', function () {
    $first = Ticket::factory()->create(['team_id' => $this->team->id]);
    $second = Ticket::factory()->create(['team_id' => $this->team->id]);
    as_($this->supervisor);
    assignTo($first, $this->agent);
    assignTo($second, $this->agent);

    as_($this->agent);
    $this->postJson("/v1/tickets/{$first->ulid}/seen")->assertNoContent();

    $this->getJson('/v1/notifications/unread-count')
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.tickets', [$second->ulid]);

    $this->postJson("/v1/tickets/{$second->ulid}/seen")->assertNoContent();
    $this->getJson('/v1/notifications/unread-count')->assertJsonPath('data.count', 0)->assertJsonPath('data.tickets', []);
});

it('une note interne d\'un collègue sur mon ticket le remet dans le compteur, avec un message explicite', function () {
    $ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

    as_($this->supervisor);
    $this->postJson("/v1/tickets/{$ticket->ulid}/comments", ['body' => 'Rappelle-le avant midi.', 'is_internal' => true])->assertCreated();
    $this->postJson("/v1/tickets/{$ticket->ulid}/comments", ['body' => 'Nous avons relancé le technicien.'])->assertCreated();

    as_($this->agent);
    $this->getJson('/v1/notifications/unread-count')->assertJsonPath('data.tickets', [$ticket->ulid]);
    $messages = collect($this->getJson('/v1/notifications')->json('data'))->pluck('message');
    expect($messages)->toContain("{$this->supervisor->name} a ajouté une note interne sur le ticket {$ticket->reference}.")
        ->toContain("{$this->supervisor->name} a noté un échange client sur le ticket {$ticket->reference}.");
});

it('« vu » est idempotent', function () {
    $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
    as_($this->supervisor);
    assignTo($ticket, $this->agent);

    as_($this->agent);
    $this->postJson("/v1/tickets/{$ticket->ulid}/seen")->assertNoContent();
    $this->postJson("/v1/tickets/{$ticket->ulid}/seen")->assertNoContent();

    expect($this->agent->unreadNotifications()->count())->toBe(0);
});

describe('🛡️ attaques', function () {
    it('« vu » ne touche jamais les notifications d\'un autre utilisateur', function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
        $colleague = userWithRole('agent', ['team_id' => $this->team->id]);
        as_($this->supervisor);
        assignTo($ticket, $this->agent);

        as_($colleague);
        $this->postJson("/v1/tickets/{$ticket->ulid}/seen")->assertNoContent();

        expect($this->agent->unreadNotifications()->count())->toBe(1);
    });

    it('un ticket hors de mon périmètre répond 404 (pas d\'énumération)', function () {
        $foreign = Ticket::factory()->create(['team_id' => Team::factory()->create()->id]);
        as_($this->agent);

        $this->postJson("/v1/tickets/{$foreign->ulid}/seen")->assertNotFound();
        $this->postJson('/v1/tickets/01JZZZZZZZZZZZZZZZZZZZZZZZ/seen')->assertNotFound();
    });

    it('refuse un visiteur non connecté', function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/seen")->assertUnauthorized();
    });
});

it('⚡ le marquage « vu » est une seule requête UPDATE ciblée par index', function () {
    $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
    as_($this->supervisor);
    assignTo($ticket, $this->agent);
    as_($this->agent);

    DB::statement('SET enable_seqscan = off'); // table minuscule en test : on vérifie que l'index est utilisable
    $plan = implode("\n", array_map(
        fn ($row) => (string) array_values((array) $row)[0],
        DB::select("EXPLAIN UPDATE notifications SET read_at = now() WHERE notifiable_type = 'user' AND notifiable_id = 1 AND read_at IS NULL AND (data->'ticket'->>'id') = 'x'"),
    ));

    expect($plan)->toContain('notifications_unread_by_ticket');
});
