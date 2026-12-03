<?php

/*
 * US-2.2 — Escalade : alerte à 80 % au responsable du ticket, dépassement signalé au superviseur,
 * tracé dans la chronologie, jamais deux fois la même alerte.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Ticket\TicketPriority;
use App\Domain\Ticket\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Notifications\Tickets\SlaAlertNotification;
use App\Services\Tickets\SlaPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-18 09:00', 'Africa/Kinshasa')); // mercredi

    $this->supervisor = userWithRole('supervisor');
    $this->team = Team::factory()->create(['supervisor_id' => $this->supervisor->id]);
    $this->supervisor->forceFill(['team_id' => $this->team->id])->save();
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
});

/** Ticket critique (première réponse due à 10:00, alerte à 09:48 ; résolution due à 13:00). */
function criticalTicket(array $attributes = []): Ticket
{
    $ticket = Ticket::factory()->create(array_merge([
        'team_id' => test()->team->id,
        'priority' => TicketPriority::Critical,
        'created_at' => now(),
    ], $attributes));
    app(SlaPolicy::class)->schedule($ticket);
    $ticket->save();

    return $ticket;
}

function escalate(): void
{
    test()->artisan('crm:sla-escalate')->assertSuccessful();
}

it('alerte l\'agent assigné à 80 % du délai, une seule fois', function () {
    $ticket = criticalTicket(['assignee_id' => $this->agent->id, 'status' => TicketStatus::Assigned]);

    $this->travel(49)->minutes();
    escalate();
    escalate();

    Notification::assertSentToTimes($this->agent, SlaAlertNotification::class, 1);
    Notification::assertNotSentTo($this->supervisor, SlaAlertNotification::class);
    expect($ticket->fresh()?->first_response_warned_at)->not->toBeNull()
        ->and(TicketEvent::query()->where('type', 'sla_warning')->count())->toBe(1);
});

it('alerte le superviseur quand le ticket n\'est assigné à personne', function () {
    criticalTicket();

    $this->travel(49)->minutes();
    escalate();

    Notification::assertSentTo($this->supervisor, SlaAlertNotification::class, fn (SlaAlertNotification $n) => $n->kind === 'warning');
});

it('signale le dépassement à l\'agent ET au superviseur, et le trace dans la chronologie', function () {
    $ticket = criticalTicket(['assignee_id' => $this->agent->id, 'status' => TicketStatus::Assigned]);

    $this->travel(61)->minutes();
    escalate();

    Notification::assertSentTo($this->agent, SlaAlertNotification::class, fn (SlaAlertNotification $n) => $n->kind === 'breach' && $n->metric === 'first_response');
    Notification::assertSentTo($this->supervisor, SlaAlertNotification::class, fn (SlaAlertNotification $n) => $n->kind === 'breach');
    // Dépassement constaté directement : pas d'alerte « 80 % » envoyée après coup.
    Notification::assertNotSentTo($this->agent, SlaAlertNotification::class, fn (SlaAlertNotification $n) => $n->kind === 'warning');

    $fresh = $ticket->fresh();
    expect($fresh?->first_response_breached_at)->not->toBeNull()
        ->and($fresh?->first_response_warned_at)->not->toBeNull();

    $this->actingAs($this->supervisor, 'web');
    enableTwoFactor($this->supervisor);
    $events = collect($this->getJson("/v1/tickets/{$ticket->ulid}/timeline")->assertOk()->json('data'))->where('type', 'sla');
    expect($events->pluck('data.kind')->all())->toBe(['breach']);
});

it('ne surveille plus une première réponse donnée, ni un ticket suspendu ou terminé', function () {
    criticalTicket(['assignee_id' => $this->agent->id, 'first_response_at' => now(), 'status' => TicketStatus::InProgress]);
    criticalTicket(['assignee_id' => $this->agent->id, 'first_response_at' => now(), 'status' => TicketStatus::WaitingCustomer, 'sla_paused_at' => now()]);
    criticalTicket(['assignee_id' => $this->agent->id, 'first_response_at' => now(), 'status' => TicketStatus::Resolved, 'resolved_at' => now()]);

    // 11:00 : première réponse échue (mais donnée), résolution pas encore à 80 % (12:12).
    $this->travel(2)->hours();
    escalate();

    Notification::assertNothingSent();
});

it('⚡ traite les tickets par lots indexés, sans en oublier', function () {
    foreach (range(1, 30) as $i) {
        criticalTicket(['assignee_id' => $this->agent->id, 'status' => TicketStatus::Assigned]);
    }

    $this->travel(49)->minutes();
    escalate();

    Notification::assertSentToTimes($this->agent, SlaAlertNotification::class, 30);
});
