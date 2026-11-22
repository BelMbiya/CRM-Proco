<?php

/*
 * US-2.8 — Activité des agents : ce que chacun a résolu, clos, créé et répondu, par période.
 * Attribution : l'auteur de la transition (historique des statuts), pas l'assigné.
 * Périmètre : soi-même ; superviseur → son équipe ; qualité et administrateurs → tous.
 */

use App\Contracts\SettingsRepository;
use App\Domain\Ticket\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(SettingsRepository::class)->put(['timezone' => 'Africa/Kinshasa'], null);
    $this->travelTo(CarbonImmutable::parse('2026-11-20 15:00', 'Africa/Kinshasa'));
    $this->team = Team::factory()->create();
    $this->agent = userWithRole('agent', ['team_id' => $this->team->id]);
    enableTwoFactor($this->agent);
});

/** Transition enregistrée à une heure locale précise (Kinshasa). */
function transitionBy(User $actor, string $to, string $localTime, ?Ticket $ticket = null): Ticket
{
    $ticket ??= Ticket::factory()->inStatus(TicketStatus::from($to))->create([
        'team_id' => $actor->team_id,
        'created_at' => CarbonImmutable::parse($localTime, 'Africa/Kinshasa')->subHours(3),
    ]);

    DB::table('ticket_status_histories')->insert([
        'ticket_id' => $ticket->id,
        'from_status' => 'in_progress',
        'to_status' => $to,
        'actor_id' => $actor->id,
        'created_at' => CarbonImmutable::parse($localTime, 'Africa/Kinshasa')->utc(),
    ]);

    return $ticket;
}

function loginAs(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

describe('mes compteurs', function () {
    it('compte résolus et clos du jour, en heure locale de l\'entreprise', function () {
        transitionBy($this->agent, 'resolved', '2026-11-20 08:00');
        transitionBy($this->agent, 'resolved', '2026-11-20 00:30');  // aujourd'hui à Kinshasa, hier en UTC
        transitionBy($this->agent, 'resolved', '2026-11-19 23:30');  // hier
        transitionBy($this->agent, 'closed', '2026-11-20 10:00');
        loginAs($this->agent);

        $this->getJson('/v1/activity')
            ->assertOk()
            ->assertJsonPath('data.agent.id', $this->agent->ulid)
            ->assertJsonPath('data.period', ['from' => '2026-11-20', 'to' => '2026-11-20'])
            ->assertJsonPath('data.totals.resolved', 2)
            ->assertJsonPath('data.totals.closed', 1);
    });

    it('filtre par période et fournit la tendance jour par jour', function () {
        transitionBy($this->agent, 'resolved', '2026-11-18 09:00');
        transitionBy($this->agent, 'resolved', '2026-11-20 09:00');
        transitionBy($this->agent, 'closed', '2026-11-20 11:00');
        loginAs($this->agent);

        $data = $this->getJson('/v1/activity?from=2026-11-18&to=2026-11-20')->assertOk()->json('data');

        expect($data['totals']['resolved'])->toBe(2)
            ->and($data['daily'])->toBe([
                ['date' => '2026-11-18', 'resolved' => 1, 'closed' => 0],
                ['date' => '2026-11-19', 'resolved' => 0, 'closed' => 0],
                ['date' => '2026-11-20', 'resolved' => 1, 'closed' => 1],
            ]);
    });

    it('attribue à l\'auteur de l\'action, pas à l\'assigné', function () {
        $supervisor = userWithRole('supervisor', ['team_id' => $this->team->id]);
        $ticket = Ticket::factory()->inStatus(TicketStatus::Resolved)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);
        transitionBy($supervisor, 'resolved', '2026-11-20 09:00', $ticket);
        loginAs($this->agent);

        $this->getJson('/v1/activity')->assertJsonPath('data.totals.resolved', 0);
    });

    it('un ticket rouvert puis re-résolu dans la période compte une fois', function () {
        $ticket = transitionBy($this->agent, 'resolved', '2026-11-20 08:00');
        transitionBy($this->agent, 'resolved', '2026-11-20 11:00', $ticket);
        loginAs($this->agent);

        $this->getJson('/v1/activity')->assertJsonPath('data.totals.resolved', 1);
    });

    it('compte aussi tickets créés, réponses au client et tickets en cours', function () {
        Ticket::factory()->count(2)->create(['team_id' => $this->team->id, 'created_by' => $this->agent->id, 'created_at' => now()]);
        $mine = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);
        TicketComment::query()->create(['ticket_id' => $mine->id, 'author_id' => $this->agent->id, 'body' => 'Rappelé', 'is_internal' => false, 'created_at' => now()]);
        TicketComment::query()->create(['ticket_id' => $mine->id, 'author_id' => $this->agent->id, 'body' => 'Note', 'is_internal' => true, 'created_at' => now()]);
        loginAs($this->agent);

        $this->getJson('/v1/activity')
            ->assertJsonPath('data.totals.created', 2)
            ->assertJsonPath('data.totals.replies', 1)
            ->assertJsonPath('data.totals.open_now', 1);
    });

    it('donne le délai médian de résolution et le respect du délai', function () {
        $fast = transitionBy($this->agent, 'resolved', '2026-11-20 09:00');
        $fast->forceFill(['created_at' => CarbonImmutable::parse('2026-11-20 08:00', 'Africa/Kinshasa'), 'resolution_due_at' => now()->addDay()])->save();
        $slow = transitionBy($this->agent, 'resolved', '2026-11-20 11:00');
        $slow->forceFill(['created_at' => CarbonImmutable::parse('2026-11-20 08:00', 'Africa/Kinshasa'), 'resolution_due_at' => now()->subDay()])->save();
        loginAs($this->agent);

        $this->getJson('/v1/activity')
            ->assertJsonPath('data.resolution.median_minutes', 120)
            ->assertJsonPath('data.resolution.sla_rate', 50);
    });
});

describe('par agent', function () {
    it('le superviseur voit les agents de son équipe, triés par résolus', function () {
        $colleague = userWithRole('agent', ['team_id' => $this->team->id, 'name' => 'Zoé Kanku']);
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        transitionBy($colleague, 'resolved', '2026-11-20 09:00');
        transitionBy($colleague, 'resolved', '2026-11-20 10:00');
        transitionBy($this->agent, 'resolved', '2026-11-20 09:00');
        signedInMember($this->team, 'supervisor');

        $rows = $this->getJson('/v1/activity/agents')->assertOk()->json('data');
        $ids = array_column($rows, 'id');

        expect($ids)->toContain($colleague->ulid, $this->agent->ulid)->not->toContain($outsider->ulid)
            ->and($rows[0]['id'])->toBe($colleague->ulid)
            ->and($rows[0]['resolved'])->toBe(2);
    });

    it('le superviseur voit aussi les équipes qu\'il supervise', function () {
        $other = Team::factory()->create();
        $remote = userWithRole('agent', ['team_id' => $other->id]);
        $supervisor = signedInMember($this->team, 'supervisor');
        $other->forceFill(['supervisor_id' => $supervisor->id])->save();

        expect(array_column($this->getJson('/v1/activity/agents')->json('data'), 'id'))->toContain($remote->ulid);
    });

    it('qualité et administrateur voient tous les agents', function (string $role) {
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        signedInAdmin($role);

        expect(array_column($this->getJson('/v1/activity/agents')->json('data'), 'id'))->toContain($outsider->ulid, $this->agent->ulid);
    })->with(['quality', 'admin']);

    it('le superviseur ouvre le détail d\'un agent de son équipe', function () {
        transitionBy($this->agent, 'resolved', '2026-11-20 09:00');
        signedInMember($this->team, 'supervisor');

        $this->getJson("/v1/activity?agent={$this->agent->ulid}")
            ->assertOk()
            ->assertJsonPath('data.agent.id', $this->agent->ulid)
            ->assertJsonPath('data.totals.resolved', 1);
    });
});

describe('🛡️ attaques', function () {
    it('un agent ne voit pas l\'activité d\'un collègue (404, pas d\'énumération)', function () {
        $colleague = userWithRole('agent', ['team_id' => $this->team->id]);
        loginAs($this->agent);

        $this->getJson("/v1/activity?agent={$colleague->ulid}")->assertNotFound();
        $this->getJson('/v1/activity?agent=01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    });

    it('un agent ne liste pas les autres agents (403)', function () {
        loginAs($this->agent);

        $this->getJson('/v1/activity/agents')->assertForbidden();
    });

    it('un superviseur ne voit pas un agent d\'une autre équipe (404)', function () {
        $outsider = userWithRole('agent', ['team_id' => Team::factory()->create()->id]);
        signedInMember($this->team, 'supervisor');

        $this->getJson("/v1/activity?agent={$outsider->ulid}")->assertNotFound();
    });

    it('refuse une période invalide, trop longue ou un identifiant mal formé', function () {
        loginAs($this->agent);

        $this->getJson('/v1/activity?from=2026-11-20&to=2026-11-01')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson('/v1/activity?from=2024-01-01&to=2026-11-20')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getJson("/v1/activity?agent=1' OR '1'='1")->assertUnprocessable()->assertJsonValidationErrors('agent');
    });

    it('refuse un visiteur non connecté', function () {
        $this->getJson('/v1/activity')->assertUnauthorized();
    });

    it('n\'expose aucun identifiant interne', function () {
        loginAs($this->agent);

        expect(json_encode($this->getJson('/v1/activity')->json()))->not->toContain('"id":'.$this->agent->id.',');
    });
});

it('⚡ les compteurs s\'appuient sur un index (acteur, statut cible, date)', function () {
    DB::statement('SET enable_seqscan = off');
    $plan = implode("\n", array_map(
        fn ($row) => (string) array_values((array) $row)[0],
        DB::select("EXPLAIN SELECT count(distinct ticket_id) FROM ticket_status_histories WHERE actor_id = 1 AND to_status = 'resolved' AND created_at >= now() - interval '1 day'"),
    ));

    expect($plan)->toContain('ticket_status_histories_actor_activity');
});
