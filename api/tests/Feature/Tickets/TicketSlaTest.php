<?php

/*
 * US-2.1 — Délais de traitement (SLA) en heures ouvrées : échéances à la création, suspension en
 * « attente client », recalcul au changement de priorité, état exposé à l'interface.
 * Horaires par défaut : lun.–ven. 08:00–17:00, sam. 08:00–12:00 ; fuseau Africa/Kinshasa.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Ticket\TicketStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Carbon\CarbonImmutable;

function kin(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'Africa/Kinshasa');
}

function kinTime(?string $iso): ?string
{
    return $iso === null ? null : CarbonImmutable::parse($iso)->setTimezone('Africa/Kinshasa')->format('Y-m-d H:i');
}

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->team = Team::factory()->create();
    $this->agent = signedInMember($this->team);
});

/** Par e-mail par défaut : aucun échange n'a encore eu lieu, l'horloge de première réponse tourne. */
function createTicket(string $priority, string $channel = 'email'): string
{
    return test()->postJson('/v1/tickets', [
        'customer_id' => Customer::factory()->withPhone()->create()->ulid,
        'category_id' => TicketCategory::factory()->create()->ulid,
        'channel' => $channel, 'priority' => $priority, 'subject' => 'Facture', 'description' => 'Montant contesté.',
    ])->assertCreated()->json('data.id');
}

it('fixe les échéances en heures ouvrées selon la priorité', function (string $priority, string $firstResponse, string $resolution) {
    $this->travelTo(kin('2026-11-18 09:00')); // mercredi

    $sla = $this->getJson('/v1/tickets/'.createTicket($priority))->assertOk()->json('data.sla');

    expect(kinTime($sla['first_response']['due_at']))->toBe($firstResponse)
        ->and(kinTime($sla['resolution']['due_at']))->toBe($resolution)
        ->and($sla['first_response']['state'])->toBe('ok');
})->with([
    'critique : 1 h / 4 h' => ['critical', '2026-11-18 10:00', '2026-11-18 13:00'],
    'normale : 4 h / 24 h ouvrées' => ['normal', '2026-11-18 13:00', '2026-11-20 15:00'],
]);

it('signale l\'approche (80 %) puis le dépassement de l\'échéance', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = createTicket('critical');

    $this->travelTo(kin('2026-11-18 09:50'));
    expect($this->getJson("/v1/tickets/{$id}")->json('data.sla.first_response.state'))->toBe('warning');

    $this->travelTo(kin('2026-11-18 10:05'));
    expect($this->getJson("/v1/tickets/{$id}")->json('data.sla.first_response.state'))->toBe('breached');
});

it('ticket ouvert par téléphone : l\'agent parle déjà au client, la première réponse est tenue dès la création', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = createTicket('critical', 'phone');

    $data = $this->getJson("/v1/tickets/{$id}")->json('data');
    expect($data['first_response_at'])->toBe($data['created_at'])
        ->and($data['sla']['first_response']['state'])->toBe('met');

    // Un échange noté plus tard ne déplace pas la première réponse ; la résolution, elle, court toujours.
    $this->travelTo(kin('2026-11-18 13:30'));
    $this->postJson("/v1/tickets/{$id}/comments", ['body' => 'Rappelé.'])->assertCreated();
    $later = $this->getJson("/v1/tickets/{$id}")->json('data');
    expect($later['first_response_at'])->toBe($data['first_response_at'])
        ->and($later['sla']['first_response']['state'])->toBe('met')
        ->and($later['sla']['resolution']['state'])->toBe('breached');
});

it('ticket ouvert par téléphone hors heures ouvrées : tenue aussi', function () {
    $this->travelTo(kin('2026-11-22 03:00')); // dimanche, la nuit

    expect($this->getJson('/v1/tickets/'.createTicket('critical', 'phone'))->json('data.sla.first_response.state'))->toBe('met');
});

it('les autres canaux attendent toujours un premier échange', function (string $channel) {
    $this->travelTo(kin('2026-11-18 09:00'));
    $data = $this->getJson('/v1/tickets/'.createTicket('critical', $channel))->json('data');

    expect($data['first_response_at'])->toBeNull()->and($data['sla']['first_response']['state'])->toBe('ok');
})->with(['email', 'whatsapp', 'walk_in', 'other']);

it('aucune alerte de première réponse pour un ticket ouvert par téléphone', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $phone = createTicket('critical', 'phone');
    $email = createTicket('critical');

    $this->travelTo(kin('2026-11-18 10:30'));
    $this->artisan('crm:sla-escalate')->assertSuccessful();

    expect(Ticket::query()->where('ulid', $phone)->sole()->first_response_breached_at)->toBeNull()
        ->and(Ticket::query()->where('ulid', $email)->sole()->first_response_breached_at)->not->toBeNull();
});

it('🛡️ la date de première réponse ne s\'impose pas par la requête', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = $this->postJson('/v1/tickets', [
        'customer_id' => Customer::factory()->withPhone()->create()->ulid,
        'category_id' => TicketCategory::factory()->create()->ulid,
        'channel' => 'email', 'priority' => 'critical', 'subject' => 'Facture', 'description' => 'Montant contesté.',
        'first_response_at' => now()->toIso8601String(),
    ])->assertCreated()->json('data.id');

    expect(Ticket::query()->where('ulid', $id)->sole()->first_response_at)->toBeNull();
});

it('considère la première réponse tenue dès la première réponse publique', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = createTicket('critical');
    $ticket = Ticket::query()->where('ulid', $id)->sole();
    $ticket->forceFill(['assignee_id' => $this->agent->id, 'status' => TicketStatus::InProgress])->save();

    $this->travelTo(kin('2026-11-18 09:30'));
    $this->postJson("/v1/tickets/{$id}/comments", ['body' => 'Nous regardons.'])->assertCreated();

    $this->travelTo(kin('2026-11-18 11:00'));
    expect($this->getJson("/v1/tickets/{$id}")->json('data.sla.first_response.state'))->toBe('met');
});

it('suspend la résolution en « attente client » et décale l\'échéance du temps ouvré suspendu', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = createTicket('critical'); // résolution due à 13:00
    $ticket = Ticket::query()->where('ulid', $id)->sole();
    $ticket->forceFill(['assignee_id' => $this->agent->id, 'status' => TicketStatus::InProgress])->save();

    $this->travelTo(kin('2026-11-18 10:00'));
    $this->postJson("/v1/tickets/{$id}/transitions", ['transition' => 'wait_for_customer', 'reason' => 'Attente du relevé', 'version' => 1])->assertOk();
    expect($this->getJson("/v1/tickets/{$id}")->json('data.sla.resolution.state'))->toBe('paused');

    // Suspendu 10:00 → 16:30 (6 h 30 ouvrées) : l'échéance passe de 13:00 au lendemain 10:30.
    $this->travelTo(kin('2026-11-18 16:30'));
    $this->postJson("/v1/tickets/{$id}/transitions", ['transition' => 'resume', 'version' => 2])->assertOk();

    expect(kinTime($this->getJson("/v1/tickets/{$id}")->json('data.sla.resolution.due_at')))->toBe('2026-11-19 10:30');
});

it('l\'attente d\'un tiers ne suspend pas l\'horloge', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = createTicket('critical');
    Ticket::query()->where('ulid', $id)->update(['assignee_id' => $this->agent->id, 'status' => 'in_progress']);

    $this->postJson("/v1/tickets/{$id}/transitions", ['transition' => 'wait_for_third_party', 'reason' => 'Fournisseur', 'version' => 1])->assertOk();

    expect($this->getJson("/v1/tickets/{$id}")->json('data.sla.resolution.state'))->toBe('ok');
});

it('recalcule les échéances quand la priorité change, et trace la modification', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = createTicket('low');
    Ticket::query()->where('ulid', $id)->update(['assignee_id' => $this->agent->id, 'status' => 'in_progress']);

    $this->patchJson("/v1/tickets/{$id}", ['priority' => 'critical', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.priority.value', 'critical')
        ->assertJsonPath('data.version', 2);

    expect(kinTime($this->getJson("/v1/tickets/{$id}")->json('data.sla.first_response.due_at')))->toBe('2026-11-18 10:00');
    expect(AuditLog::query()->where('action', 'ticket.updated')->sole()->changes)
        ->toEqual(['before' => ['priority' => 'low'], 'after' => ['priority' => 'critical']]);

    $timeline = collect($this->getJson("/v1/tickets/{$id}/timeline")->json('data'));
    expect($timeline->firstWhere('type', 'update')['data']['changes']['priority'])->toEqual(['from' => 'Basse', 'to' => 'Critique']);
});

it('🛡️ la reclassification suit les droits d\'action et le verrouillage optimiste', function () {
    $this->travelTo(kin('2026-11-18 09:00'));
    $id = createTicket('low');
    $colleague = userWithRole('agent', ['team_id' => $this->team->id]);
    Ticket::query()->where('ulid', $id)->update(['assignee_id' => $colleague->id, 'status' => 'in_progress']);

    $this->patchJson("/v1/tickets/{$id}", ['priority' => 'critical', 'version' => 1])->assertForbidden();

    Ticket::query()->where('ulid', $id)->update(['assignee_id' => $this->agent->id]);
    $this->patchJson("/v1/tickets/{$id}", ['priority' => 'critical', 'version' => 9])->assertStatus(412);
    $this->patchJson("/v1/tickets/{$id}", ['status' => 'closed', 'version' => 1])->assertUnprocessable();
});

it('valide les paramètres SLA', function (array $payload, string $field) {
    $this->flushSession();
    app('auth')->forgetGuards();
    signedInAdmin();

    $this->patchJson('/v1/settings', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'horaires inversés' => [['business_hours' => ['1' => [['17:00', '08:00']]]], 'business_hours'],
    'aucune ouverture' => [['business_hours' => ['1' => [], '2' => []]], 'business_hours'],
    'jour inconnu' => [['business_hours' => ['8' => [['08:00', '17:00']]]], 'business_hours'],
    'jour férié invalide' => [['holidays' => ['31-02']], 'holidays'],
    'cible manquante' => [['sla_targets' => ['critical' => ['first_response' => 60, 'resolution' => 240]]], 'sla_targets'],
    'résolution avant réponse' => [['sla_targets' => [
        'critical' => ['first_response' => 60, 'resolution' => 30], 'high' => ['first_response' => 60, 'resolution' => 60],
        'normal' => ['first_response' => 60, 'resolution' => 60], 'low' => ['first_response' => 60, 'resolution' => 60],
    ]], 'sla_targets'],
]);

it('accepte une liste de jours fériés vide', function () {
    $this->flushSession();
    app('auth')->forgetGuards();
    signedInAdmin();

    $this->patchJson('/v1/settings', ['holidays' => []])->assertOk()->assertJsonPath('data.holidays', []);
});
