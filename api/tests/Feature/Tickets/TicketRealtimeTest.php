<?php

/*
 * US-2.4 — Temps réel : chaque changement de ticket est diffusé sur des canaux PRIVÉS dont
 * l'accès suit exactement la règle de visibilité de l'API. Le message ne contient que des
 * identifiants : la donnée est relue par l'API avec les droits du destinataire.
 */

use App\Broadcasting\TicketChannels;
use App\Domain\Ticket\TicketStatus;
use App\Events\TicketChanged;
use App\Models\Team;
use App\Models\Ticket;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->team = Team::factory()->create();
});

describe('diffusion', function () {
    it('diffuse les actions sur un ticket, avec l\'auteur', function (Closure $act, string $action) {
        Event::fake([TicketChanged::class]);
        $agent = signedInMember($this->team);
        $ticket = Ticket::factory()->inStatus(TicketStatus::Assigned)->create(['team_id' => $this->team->id, 'assignee_id' => $agent->id]);

        $act($this, $ticket);

        Event::assertDispatched(TicketChanged::class, fn (TicketChanged $e) => $e->action === $action && $e->actorId === $agent->ulid);
    })->with([
        'transition' => [fn ($t, Ticket $ticket) => $t->postJson("/v1/tickets/{$ticket->ulid}/transitions", ['transition' => 'start', 'version' => 1])->assertOk(), 'transitioned'],
        'commentaire' => [fn ($t, Ticket $ticket) => $t->postJson("/v1/tickets/{$ticket->ulid}/comments", ['body' => 'Vu.'])->assertCreated(), 'commented'],
        'reclassement' => [fn ($t, Ticket $ticket) => $t->patchJson("/v1/tickets/{$ticket->ulid}", ['priority' => 'high', 'version' => 1])->assertOk(), 'updated'],
    ]);

    it('diffuse vers la file de l\'équipe, le ticket, la vue globale et les personnes concernées', function () {
        $agent = userWithRole('agent', ['team_id' => $this->team->id]);
        $creator = userWithRole('agent');
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'assignee_id' => $agent->id, 'created_by' => $creator->id]);

        $channels = collect((new TicketChanged($ticket, 'updated', null))->broadcastOn())->map->name->all();

        expect($channels)->toEqualCanonicalizing([
            "private-teams.{$this->team->ulid}",
            'private-tickets',
            "private-users.{$agent->ulid}",
            "private-users.{$creator->ulid}",
        ]);
    });

    it('🛡️ ne diffuse aucun contenu métier (ni objet, ni description, ni client)', function () {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'subject' => 'Secret', 'description' => 'Très secret']);

        $payload = json_encode((new TicketChanged($ticket, 'updated', userWithRole('agent')))->broadcastWith());

        expect($payload)->not->toContain('Secret')->and($payload)->toContain($ticket->ulid);
    });
});

describe('autorisation des canaux', function () {
    it('ouvre le canal d\'équipe aux membres et aux profils « voir tout », pas aux autres', function () {
        $member = userWithRole('agent', ['team_id' => $this->team->id]);
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        $quality = userWithRole('quality');

        expect(TicketChannels::team($member, $this->team->ulid))->toBeTrue()
            ->and(TicketChannels::team($quality, $this->team->ulid))->toBeTrue()
            ->and(TicketChannels::team($outsider, $this->team->ulid))->toBeFalse();
    });

    it('n\'ouvre le canal global qu\'aux profils « voir tout »', function () {
        expect(TicketChannels::all(userWithRole('quality')))->toBeTrue()
            ->and(TicketChannels::all(userWithRole('agent')))->toBeFalse();
    });

    it('🛡️ réserve le canal personnel à son propriétaire, et refuse un compte désactivé', function () {
        $user = userWithRole('agent');

        expect(TicketChannels::user($user, $user->ulid))->toBeTrue()
            ->and(TicketChannels::user(userWithRole('agent'), $user->ulid))->toBeFalse()
            ->and(TicketChannels::user(userWithRole('agent', ['is_active' => false]), $user->ulid))->toBeFalse();
    });

    it('expose le point d\'authentification des canaux sous /v1, protégé par la session', function () {
        $this->postJson('/v1/broadcasting/auth', ['channel_name' => 'private-tickets', 'socket_id' => '1.1'])->assertUnauthorized();
    });
});
