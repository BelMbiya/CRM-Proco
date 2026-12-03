<?php

/*
 * US-1.4 — Assigner / réassigner, prendre un ticket. Historique d'assignation, concurrence.
 */

use App\Domain\Ticket\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\TicketStatusHistory;

describe('assignation par un superviseur', function () {
    beforeEach(function () {
        $this->team = Team::factory()->create();
        $this->supervisor = signedInMember($this->team, 'supervisor');
        $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
    });

    it('assigne un ticket nouveau : il passe à « assigné » et l\'historique est écrit', function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/assign", ['assignee_id' => $this->agent->ulid, 'version' => 1])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $this->agent->ulid)
            ->assertJsonPath('data.status.value', 'assigned')
            ->assertJsonPath('data.version', 2);

        $assignment = TicketAssignment::query()->sole();
        expect($assignment->from_assignee_id)->toBeNull()
            ->and($assignment->to_assignee_id)->toBe($this->agent->id)
            ->and($assignment->actor_id)->toBe($this->supervisor->id);

        $history = TicketStatusHistory::query()->where('ticket_id', $ticket->id)->sole();
        expect($history->from_status)->toBe(TicketStatus::New)
            ->and($history->to_status)->toBe(TicketStatus::Assigned);
    });

    it('réassigne un ticket en cours sans changer son statut, avec motif', function () {
        $ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);
        $colleague = userWithRole('agent', ['team_id' => $this->team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/assign", ['assignee_id' => $colleague->ulid, 'reason' => 'Congé', 'version' => 1])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'in_progress')
            ->assertJsonPath('data.assignee.id', $colleague->ulid);

        expect(TicketAssignment::query()->sole()->reason)->toBe('Congé')
            ->and(TicketStatusHistory::query()->count())->toBe(0);
    });

    it('oriente le ticket vers une autre équipe et un de ses membres', function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
        $billing = Team::factory()->create();
        $billingAgent = userWithRole('agent', ['team_id' => $billing->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/assign", ['team_id' => $billing->ulid, 'assignee_id' => $billingAgent->ulid, 'version' => 1])
            ->assertOk()
            ->assertJsonPath('data.team.id', $billing->ulid);

        $assignment = TicketAssignment::query()->sole();
        expect($assignment->from_team_id)->toBe($this->team->id)
            ->and($assignment->to_team_id)->toBe($billing->id);
    });

    it('🛡️ refuse un agent désactivé ou hors de l\'équipe', function (Closure $assignee) {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/assign", ['assignee_id' => $assignee($this->team)->ulid, 'version' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignee_id');
    })->with([
        'désactivé' => [fn (Team $team) => userWithRole('agent', ['team_id' => $team->id, 'is_active' => false])],
        'autre équipe' => [fn () => userWithRole('agent', ['team_id' => Team::factory()->create()->id])],
        'sans permission de traiter' => [fn (Team $team) => userWithRole('quality', ['team_id' => $team->id])],
    ]);

    it('🛡️ refuse l\'assignation d\'un ticket clos ou annulé (409)', function (TicketStatus $status) {
        $ticket = Ticket::factory()->inStatus($status)->create(['team_id' => $this->team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/assign", ['assignee_id' => $this->agent->ulid, 'version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('type', config('crm.problem_base_uri').'/invalid-ticket-transition');
    })->with([TicketStatus::Closed, TicketStatus::Cancelled]);

    it('⚡ refuse une version périmée (412) sans rien modifier', function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'version' => 3]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/assign", ['assignee_id' => $this->agent->ulid, 'version' => 2])
            ->assertStatus(412)
            ->assertJsonPath('type', config('crm.problem_base_uri').'/ticket-modified')
            ->assertJsonPath('current_version', 3);

        expect($ticket->fresh()?->assignee_id)->toBeNull()
            ->and(TicketAssignment::query()->count())->toBe(0);
    });
});

describe('prise d\'un ticket par un agent', function () {
    it('l\'agent prend un ticket non assigné de sa file', function () {
        $team = Team::factory()->create();
        $agent = signedInMember($team);
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/claim", ['version' => 1])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $agent->ulid)
            ->assertJsonPath('data.status.value', 'assigned');
    });

    it('⚡ un ticket déjà pris ne peut pas être repris (409), même avec une version à jour', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        $ticket = Ticket::factory()->assignedTo(userWithRole('agent', ['team_id' => $team->id]))->create(['team_id' => $team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/claim", ['version' => 1])
            ->assertStatus(409)
            ->assertJsonPath('type', config('crm.problem_base_uri').'/ticket-already-assigned');
    });

    it('🛡️ l\'agent ne peut ni assigner à autrui ni prendre un ticket d\'une autre file', function () {
        $team = Team::factory()->create();
        signedInMember($team);
        $mine = Ticket::factory()->create(['team_id' => $team->id]);
        $colleague = userWithRole('agent', ['team_id' => $team->id]);

        $this->postJson("/v1/tickets/{$mine->ulid}/assign", ['assignee_id' => $colleague->ulid, 'version' => 1])->assertForbidden();

        $foreign = Ticket::factory()->create();
        $this->postJson("/v1/tickets/{$foreign->ulid}/claim", ['version' => 1])->assertNotFound();
    });
});
