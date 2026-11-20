<?php

/*
 * US-2.3 — Notifications dans l'application : ce qui me concerne, sans surveiller la file.
 */

use App\Domain\Ticket\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Tickets\SlaAlertNotification;
use App\Notifications\Tickets\TicketActivityNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
    enableTwoFactor($this->agent);
});

function actAs(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

describe('déclencheurs', function () {
    it('prévient l\'agent quand un superviseur lui assigne un ticket', function () {
        Notification::fake();
        $supervisor = signedInMember($this->team, 'supervisor');
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/assign", ['assignee_id' => $this->agent->ulid, 'version' => 1])->assertOk();

        Notification::assertSentTo($this->agent, TicketActivityNotification::class, fn ($n) => $n->kind === 'assigned');
        Notification::assertNotSentTo($supervisor, TicketActivityNotification::class);
    });

    it('ne prévient pas l\'agent qui prend lui-même un ticket', function () {
        Notification::fake();
        actAs($this->agent);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->postJson("/v1/tickets/{$ticket->ulid}/claim", ['version' => 1])->assertOk();

        Notification::assertNothingSent();
    });

    it('prévient l\'assigné d\'un commentaire d\'un collègue, pas de son propre commentaire', function () {
        Notification::fake();
        $ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

        signedInMember($this->team, 'supervisor');
        $this->postJson("/v1/tickets/{$ticket->ulid}/comments", ['body' => 'Rappelle le client.', 'is_internal' => true])->assertCreated();
        Notification::assertSentTo($this->agent, TicketActivityNotification::class, fn ($n) => $n->kind === 'commented');

        actAs($this->agent);
        $this->postJson("/v1/tickets/{$ticket->ulid}/comments", ['body' => 'Fait.'])->assertCreated();
        Notification::assertSentToTimes($this->agent, TicketActivityNotification::class, 1);
    });

    it('prévient l\'assigné quand son ticket est rouvert par un autre', function () {
        Notification::fake();
        $ticket = Ticket::factory()->inStatus(TicketStatus::Resolved)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);

        signedInMember($this->team, 'supervisor');
        $this->postJson("/v1/tickets/{$ticket->ulid}/transitions", ['transition' => 'reopen', 'reason' => 'Le client rappelle.', 'version' => 1])->assertOk();

        Notification::assertSentTo($this->agent, TicketActivityNotification::class, fn ($n) => $n->kind === 'reopened');
    });

    it('n\'envoie l\'alerte SLA par e-mail qu\'à ceux qui l\'acceptent', function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
        $notification = new SlaAlertNotification($ticket, 'breach', 'resolution');

        expect($notification->via($this->agent))->toContain('database', 'mail');

        $this->agent->forceFill(['notification_preferences' => ['sla_email' => false]])->save();
        expect($notification->via($this->agent->fresh()))->toBe(['database']);
        expect((new TicketActivityNotification($ticket, 'assigned', null))->via($this->agent))->toBe(['database']);
    });
});

describe('centre de notifications', function () {
    beforeEach(function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'PRC-2026-000042', 'subject' => 'Facture']);
        $this->agent->notifyNow(new TicketActivityNotification($ticket, 'assigned', 'Grâce Ilunga'));
        $this->travel(1)->seconds();
        $this->agent->notifyNow(new SlaAlertNotification($ticket, 'warning', 'first_response'), ['database']);
        actAs($this->agent);
    });

    it('liste mes notifications, les plus récentes d\'abord, avec un message lisible', function () {
        $this->getJson('/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.kind', 'sla_warning')
            ->assertJsonPath('data.1.kind', 'assigned')
            ->assertJsonPath('data.1.ticket.reference', 'PRC-2026-000042')
            ->assertJsonPath('data.1.message', 'Grâce Ilunga vous a assigné le ticket PRC-2026-000042.')
            ->assertJsonPath('data.1.read_at', null);

        $this->getJson('/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.count', 2);
    });

    it('marque une notification puis toutes comme lues', function () {
        $id = $this->getJson('/v1/notifications')->json('data.0.id');

        $this->postJson("/v1/notifications/{$id}/read")->assertNoContent();
        $this->getJson('/v1/notifications/unread-count')->assertJsonPath('data.count', 1);
        $this->getJson('/v1/notifications?filter[unread]=1')->assertJsonCount(1, 'data');

        $this->postJson('/v1/notifications/read-all')->assertNoContent();
        $this->getJson('/v1/notifications/unread-count')->assertJsonPath('data.count', 0);
    });

    it('🛡️ ne donne jamais accès aux notifications d\'un autre', function () {
        $id = $this->getJson('/v1/notifications')->json('data.0.id');

        actAs(userWithRole('agent'));
        $this->getJson('/v1/notifications')->assertJsonCount(0, 'data');
        $this->postJson("/v1/notifications/{$id}/read")->assertNotFound();
    });

    it('enregistre la préférence d\'e-mail pour les alertes SLA', function () {
        $this->patchJson('/v1/auth/notification-preferences', ['sla_email' => false])
            ->assertOk()
            ->assertJsonPath('data.sla_email', false);

        $this->getJson('/v1/auth/me')
            ->assertJsonPath('data.notification_preferences.sla_email', false)
            ->assertJsonPath('data.team.id', $this->team->ulid);
        $this->patchJson('/v1/auth/notification-preferences', ['sla_email' => 'peut-être'])->assertUnprocessable();
    });
});
