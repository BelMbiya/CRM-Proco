<?php

/*
 * US-1.5 — Faire évoluer le statut : transitions pilotées par le serveur, motifs, durées, concurrence.
 */

use App\Domain\Ticket\TicketStatus;
use App\Exceptions\ImmutableRecordException;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->agent = signedInMember($this->team);
});

function transition(Ticket $ticket, string $transition, array $extra = []): TestResponse
{
    return test()->postJson("/v1/tickets/{$ticket->ulid}/transitions", array_merge(['transition' => $transition, 'version' => $ticket->version], $extra));
}

it('démarre le traitement d\'un ticket assigné et trace la durée passée dans l\'état précédent', function () {
    $ticket = Ticket::factory()->assignedTo($this->agent)->create(['team_id' => $this->team->id, 'status_changed_at' => now()->subMinutes(30)]);

    transition($ticket, 'start')
        ->assertOk()
        ->assertJsonPath('data.status.value', 'in_progress')
        ->assertJsonPath('data.version', 2);

    $history = TicketStatusHistory::query()->sole();
    expect($history->from_status)->toBe(TicketStatus::Assigned)
        ->and($history->to_status)->toBe(TicketStatus::InProgress)
        ->and($history->actor_id)->toBe($this->agent->id)
        ->and($history->duration_seconds)->toBeBetween(1799, 1801);

    expect(AuditLog::query()->where('action', 'ticket.transitioned')->count())->toBe(1);
});

it('expose sur la fiche les seules transitions permises à l\'utilisateur', function () {
    $ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

    $this->getJson("/v1/tickets/{$ticket->ulid}")
        ->assertOk()
        ->assertJsonPath('data.allowed_transitions.*.value', ['wait_for_customer', 'wait_for_third_party', 'resolve'])
        ->assertJsonPath('data.allowed_transitions.2.requires_reason', true);

    $colleagueTicket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create([
        'team_id' => $this->team->id, 'assignee_id' => userWithRole('agent', ['team_id' => $this->team->id])->id,
    ]);
    $this->getJson("/v1/tickets/{$colleagueTicket->ulid}")->assertOk()->assertJsonPath('data.allowed_transitions', []);
});

it('résout avec une note, puis rouvre : dates et compteur tenus à jour', function () {
    $ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

    transition($ticket, 'resolve', ['reason' => 'Avoir émis sur la facture.'])->assertOk();
    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::Resolved)
        ->and($ticket->resolved_at)->not->toBeNull();

    transition($ticket, 'reopen', ['reason' => 'Le client a de nouveau été débité.'])->assertOk();
    $ticket->refresh();
    expect($ticket->status)->toBe(TicketStatus::InProgress)
        ->and($ticket->resolved_at)->toBeNull()
        ->and($ticket->reopened_count)->toBe(1);
});

it('clôt un ticket résolu', function () {
    $ticket = Ticket::factory()->inStatus(TicketStatus::Resolved)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

    transition($ticket, 'close')->assertOk()->assertJsonPath('data.status.value', 'closed');
    expect($ticket->fresh()?->closed_at)->not->toBeNull();
});

it('exige un motif pour les transitions qui le demandent', function (string $transitionName, TicketStatus $from) {
    $ticket = Ticket::factory()->inStatus($from)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

    transition($ticket, $transitionName)->assertUnprocessable()->assertJsonValidationErrors('reason');
    transition($ticket, $transitionName, ['reason' => '  '])->assertUnprocessable()->assertJsonValidationErrors('reason');
})->with([
    ['resolve', TicketStatus::InProgress],
    ['wait_for_customer', TicketStatus::InProgress],
    ['reopen', TicketStatus::Resolved],
]);

it('🛡️ refuse une transition hors circuit (409) sans rien écrire', function (TicketStatus $from, string $transitionName) {
    $ticket = Ticket::factory()->inStatus($from)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

    transition($ticket, $transitionName, ['reason' => 'Tentative'])
        ->assertStatus(409)
        ->assertJsonPath('type', config('crm.problem_base_uri').'/invalid-ticket-transition');

    expect($ticket->fresh()?->status)->toBe($from)
        ->and(TicketStatusHistory::query()->count())->toBe(0);
})->with([
    'nouveau → résolu' => [TicketStatus::Assigned, 'resolve'],
    'clos → rouvrir' => [TicketStatus::Closed, 'reopen'],
    'annulé → démarrer' => [TicketStatus::Cancelled, 'start'],
]);

it('🛡️ refuse la réouverture au-delà du délai', function () {
    $ticket = Ticket::factory()->inStatus(TicketStatus::Resolved)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);
    $ticket->forceFill(['resolved_at' => now()->subDays(8)])->save();

    transition($ticket, 'reopen', ['reason' => 'Trop tard'])->assertStatus(409);
});

it('🛡️ refuse une transition inconnue (422)', function () {
    $ticket = Ticket::factory()->assignedTo($this->agent)->create(['team_id' => $this->team->id]);

    transition($ticket, 'teleport')->assertUnprocessable()->assertJsonValidationErrors('transition');
});

it('🛡️ un agent ne fait pas évoluer le ticket d\'un collègue', function () {
    $ticket = Ticket::factory()->assignedTo(userWithRole('agent', ['team_id' => $this->team->id]))->create(['team_id' => $this->team->id]);

    transition($ticket, 'start')->assertForbidden();
});

it('le superviseur peut faire évoluer tout ticket de sa file', function () {
    $this->flushSession();
    app('auth')->forgetGuards();
    signedInMember($this->team, 'supervisor');
    $ticket = Ticket::factory()->inStatus(TicketStatus::Resolved)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

    transition($ticket, 'close')->assertOk();
});

it('le créateur peut annuler son ticket encore non assigné', function () {
    $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'created_by' => $this->agent->id]);

    transition($ticket, 'cancel', ['reason' => 'Doublon de PRC-2026-000001'])->assertOk()->assertJsonPath('data.status.value', 'cancelled');
});

it('⚡ refuse une version périmée (412)', function () {
    $ticket = Ticket::factory()->assignedTo($this->agent)->create(['team_id' => $this->team->id, 'version' => 5]);

    transition($ticket, 'start', ['version' => 4])
        ->assertStatus(412)
        ->assertJsonPath('current_version', 5);

    expect($ticket->fresh()?->status)->toBe(TicketStatus::Assigned);
});

it('🛡️ l\'historique des statuts est en ajout seul', function () {
    $ticket = Ticket::factory()->assignedTo($this->agent)->create(['team_id' => $this->team->id]);
    transition($ticket, 'start')->assertOk();

    $history = TicketStatusHistory::query()->sole();

    expect(fn () => $history->update(['reason' => 'falsifié']))->toThrow(ImmutableRecordException::class)
        ->and(fn () => DB::table('ticket_status_histories')->delete())->toThrow(QueryException::class);
});
