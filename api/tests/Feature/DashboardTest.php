<?php

/*
 * US-2.5 — Tableau de bord : indicateurs de pilotage sur le périmètre visible de l'utilisateur.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Ticket\TicketPriority;
use App\Domain\Ticket\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketStatusHistory;
use Carbon\CarbonImmutable;

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
});

function dashboard(string $query = '?from=2026-11-01&to=2026-11-20'): array
{
    return test()->getJson('/v1/dashboard'.$query)->assertOk()->json('data');
}

it('résume la file ouverte : par statut, par priorité, non assignés, hors délai', function () {
    signedInMember($this->team, 'supervisor');
    Ticket::factory()->create(['team_id' => $this->team->id, 'priority' => TicketPriority::Critical]);
    Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => userWithRole('agent')->id, 'resolution_breached_at' => now()]);
    Ticket::factory()->inStatus(TicketStatus::Closed)->create(['team_id' => $this->team->id]);

    $data = dashboard();

    expect($data['open']['total'])->toBe(2)
        ->and($data['open']['by_status'])->toMatchArray(['new' => 1, 'in_progress' => 1])
        ->and($data['open']['by_priority']['critical'])->toBe(1)
        ->and($data['open']['unassigned'])->toBe(1)
        ->and($data['open']['breached'])->toBe(1);
});

it('compte les entrées et résolutions par jour, dans le fuseau de l\'entreprise', function () {
    signedInMember($this->team, 'supervisor');
    // 18/11 à 23:30 heure de Kinshasa = 22:30 UTC : compté le 18 (et non le 19 UTC+0).
    Ticket::factory()->create(['team_id' => $this->team->id, 'created_at' => CarbonImmutable::parse('2026-11-18 23:30', 'Africa/Kinshasa')]);
    Ticket::factory()->inStatus(TicketStatus::Resolved)->create([
        'team_id' => $this->team->id,
        'created_at' => CarbonImmutable::parse('2026-11-19 09:00', 'Africa/Kinshasa'),
        'resolved_at' => CarbonImmutable::parse('2026-11-19 15:00', 'Africa/Kinshasa'),
    ]);

    $data = dashboard('?from=2026-11-18&to=2026-11-19');

    expect($data['period'])->toMatchArray(['created' => 2, 'resolved' => 1])
        ->and($data['daily'])->toBe([
            ['date' => '2026-11-18', 'created' => 1, 'resolved' => 0],
            ['date' => '2026-11-19', 'created' => 1, 'resolved' => 1],
        ]);
});

it('mesure le respect des délais et les temps moyens', function () {
    signedInMember($this->team, 'supervisor');
    $base = CarbonImmutable::parse('2026-11-10 09:00', 'Africa/Kinshasa');
    // Première réponse en 30 min (tenue), résolution en 2 h (tenue)
    Ticket::factory()->inStatus(TicketStatus::Resolved)->create([
        'team_id' => $this->team->id, 'created_at' => $base,
        'first_response_at' => $base->addMinutes(30), 'first_response_due_at' => $base->addHour(),
        'resolved_at' => $base->addHours(2), 'resolution_due_at' => $base->addHours(4),
    ]);
    // Première réponse en 90 min (manquée), résolution en 6 h (manquée)
    Ticket::factory()->inStatus(TicketStatus::Resolved)->create([
        'team_id' => $this->team->id, 'created_at' => $base,
        'first_response_at' => $base->addMinutes(90), 'first_response_due_at' => $base->addHour(),
        'resolved_at' => $base->addHours(6), 'resolution_due_at' => $base->addHours(4),
    ]);

    $sla = dashboard()['sla'];

    expect($sla['first_response_rate'])->toEqual(50)
        ->and($sla['resolution_rate'])->toEqual(50)
        ->and($sla['avg_first_response_minutes'])->toBe(60)
        ->and($sla['median_resolution_minutes'])->toBe(240);
});

it('donne le temps moyen passé dans chaque statut (tracking)', function () {
    signedInMember($this->team, 'supervisor');
    $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);
    foreach ([[600, 'new'], [1200, 'new'], [3600, 'in_progress']] as [$seconds, $from]) {
        TicketStatusHistory::query()->create(['ticket_id' => $ticket->id, 'from_status' => $from, 'to_status' => 'assigned', 'duration_seconds' => $seconds, 'created_at' => now()->subDay()]);
    }

    $byStatus = collect(dashboard()['time_in_status'])->keyBy('status');

    expect($byStatus['new']['avg_minutes'])->toBe(15)
        ->and($byStatus['in_progress']['avg_minutes'])->toBe(60);
});

it('répartit la charge par agent et les plaintes par catégorie', function () {
    signedInMember($this->team, 'supervisor');
    $agent = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Awa Diallo']);
    $billing = TicketCategory::factory()->create(['name' => 'Facturation']);
    $sub = TicketCategory::factory()->childOf($billing)->create();
    Ticket::factory()->count(2)->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $agent->id, 'category_id' => $sub->id]);

    $data = dashboard();

    expect($data['workload'][0])->toMatchArray(['name' => 'Awa Diallo', 'open' => 2])
        ->and($data['categories'][0])->toMatchArray(['name' => 'Facturation', 'created' => 2]);
});

it('🛡️ limite un agent au périmètre de son équipe, même s\'il demande une autre équipe', function () {
    signedInMember($this->team);
    $other = Team::factory()->create();
    Ticket::factory()->create(['team_id' => $this->team->id]);
    Ticket::factory()->count(3)->create(['team_id' => $other->id]);

    expect(dashboard()['open']['total'])->toBe(1)
        ->and(dashboard("?from=2026-11-01&to=2026-11-20&team={$other->ulid}")['open']['total'])->toBe(0);
});

it('la qualité voit tout et peut filtrer par équipe', function () {
    signedInMember($this->team, 'quality');
    $other = Team::factory()->create();
    Ticket::factory()->create(['team_id' => $this->team->id]);
    Ticket::factory()->count(3)->create(['team_id' => $other->id]);

    expect(dashboard()['open']['total'])->toBe(4)
        ->and(dashboard("?from=2026-11-01&to=2026-11-20&team={$other->ulid}")['open']['total'])->toBe(3);
});

it('🛡️ valide la période', function (string $query) {
    signedInMember($this->team, 'supervisor');

    $this->getJson('/v1/dashboard'.$query)->assertUnprocessable();
})->with([
    'fin avant début' => ['?from=2026-11-20&to=2026-11-01'],
    'plus d\'un an' => ['?from=2025-01-01&to=2026-11-20'],
    'date invalide' => ['?from=hier&to=2026-11-20'],
    'équipe mal formée' => ['?from=2026-11-01&to=2026-11-20&team=xyz'],
]);

it('🛡️ exige l\'accès aux tickets', function () {
    $user = signedInAdmin('agent');
    $user->syncRoles([]);

    $this->getJson('/v1/dashboard')->assertForbidden();
});
