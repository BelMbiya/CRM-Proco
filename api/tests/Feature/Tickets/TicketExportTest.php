<?php

/*
 * US-1.10 — Export Excel de la file telle que filtrée : colonnes en français, visibilité respectée,
 * gros volumes en arrière-plan, fichier privé expirant après 24 h, injection de formules neutralisée.
 */

use App\Domain\Ticket\TicketPriority;
use App\Domain\Ticket\TicketStatus;
use App\Jobs\GenerateTicketExport;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketExport;
use App\Services\Tickets\TicketExporter;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;

/**
 * @return list<list<string>>
 */
function readXlsx(string $contents): array
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
    file_put_contents($path, $contents);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(fn ($value) => (string) ($value instanceof DateTimeInterface ? $value->format('c') : $value), $row->toArray());
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}

beforeEach(function () {
    Storage::fake('local');
    $this->team = Team::factory()->create(['name' => 'Support']);
    $this->supervisor = signedInMember($this->team, 'supervisor');
});

it('exporte la file filtrée en Excel, colonnes en français, et trace l\'export', function () {
    Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'PRC-1', 'priority' => TicketPriority::Critical, 'subject' => 'Coupure']);
    Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'PRC-2', 'priority' => TicketPriority::Low]);
    Ticket::factory()->create(['reference' => 'AUTRE-EQUIPE']);

    $export = $this->postJson('/v1/ticket-exports', ['filter' => ['priority' => 'critical']])
        ->assertCreated()
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.row_count', 1)
        ->json('data');

    $response = $this->get("/v1/ticket-exports/{$export['id']}/download")->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('.xlsx');

    $rows = readXlsx($response->streamedContent());
    expect($rows[0])->toContain('Référence', 'Objet', 'Statut', 'Priorité', 'Client', 'Équipe', 'Créé le')
        ->and($rows)->toHaveCount(2)
        ->and($rows[1][0])->toBe('PRC-1')
        ->and($rows[1])->toContain('Critique', 'Nouveau', 'Support');

    expect(AuditLog::query()->where('action', 'ticket.exported')->sole()->metadata)->toMatchArray(['rows' => 1]);
});

it('🛡️ respecte la visibilité : un agent n\'exporte que son périmètre', function () {
    $this->flushSession();
    app('auth')->forgetGuards();
    $agent = signedInMember($this->team);
    $agent->givePermissionTo('tickets.export');
    Ticket::factory()->create(['team_id' => $this->team->id, 'reference' => 'MON-EQUIPE']);
    Ticket::factory()->create(['reference' => 'AUTRE-EQUIPE']);

    $export = $this->postJson('/v1/ticket-exports', [])->assertCreated()->json('data');
    $rows = readXlsx($this->get("/v1/ticket-exports/{$export['id']}/download")->streamedContent());

    expect(array_column($rows, 0))->toBe(['Référence', 'MON-EQUIPE']);
});

it('🛡️ neutralise les formules (injection CSV/Excel)', function () {
    Ticket::factory()->create(['team_id' => $this->team->id, 'subject' => '=HYPERLINK("http://evil","clic")']);
    Ticket::factory()->create(['team_id' => $this->team->id, 'subject' => '+1+1', 'description' => 'x']);

    $export = $this->postJson('/v1/ticket-exports', [])->assertCreated()->json('data');
    $subjects = array_column(readXlsx($this->get("/v1/ticket-exports/{$export['id']}/download")->streamedContent()), 1);

    expect($subjects)->toContain("'=HYPERLINK(\"http://evil\",\"clic\")", "'+1+1");
});

it('prépare les gros exports en arrière-plan (202), puis le fichier devient téléchargeable', function () {
    config(['crm.tickets.export_sync_limit' => 2]);
    Queue::fake();
    Ticket::factory()->count(3)->create(['team_id' => $this->team->id]);

    $export = $this->postJson('/v1/ticket-exports', [])->assertAccepted()->assertJsonPath('data.status', 'pending')->json('data');
    Queue::assertPushed(GenerateTicketExport::class);

    $this->getJson("/v1/ticket-exports/{$export['id']}")->assertOk()->assertJsonPath('data.status', 'pending');
    $this->get("/v1/ticket-exports/{$export['id']}/download")->assertStatus(409);

    // Exécution du job (le worker en production).
    (new GenerateTicketExport(TicketExport::query()->sole()->id))->handle(app(TicketExporter::class));

    $this->getJson("/v1/ticket-exports/{$export['id']}")->assertJsonPath('data.status', 'ready')->assertJsonPath('data.row_count', 3);
    expect(readXlsx($this->get("/v1/ticket-exports/{$export['id']}/download")->streamedContent()))->toHaveCount(4);
});

it('🛡️ un export n\'est téléchargeable que par son auteur, et pas après expiration', function () {
    Ticket::factory()->create(['team_id' => $this->team->id]);
    $export = $this->postJson('/v1/ticket-exports', [])->assertCreated()->json('data');

    $this->travel(25)->hours();
    $this->get("/v1/ticket-exports/{$export['id']}/download")->assertStatus(410);
    $this->travelBack();

    $this->flushSession();
    app('auth')->forgetGuards();
    signedInMember($this->team, 'supervisor');
    $this->get("/v1/ticket-exports/{$export['id']}/download")->assertNotFound();
    $this->getJson("/v1/ticket-exports/{$export['id']}")->assertNotFound();
});

it('🛡️ exige la permission tickets.export et des filtres valides', function () {
    $this->postJson('/v1/ticket-exports', ['filter' => ['status' => 'volatilise']])->assertStatus(400);

    $this->flushSession();
    app('auth')->forgetGuards();
    signedInMember($this->team);
    $this->postJson('/v1/ticket-exports', [])->assertForbidden();
});

it('supprime les fichiers expirés', function () {
    Ticket::factory()->inStatus(TicketStatus::Closed)->create(['team_id' => $this->team->id]);
    $this->postJson('/v1/ticket-exports', [])->assertCreated();
    $path = TicketExport::query()->sole()->path;
    Storage::disk('local')->assertExists((string) $path);

    $this->travel(25)->hours();
    $this->artisan('crm:purge-ticket-exports')->assertSuccessful();

    Storage::disk('local')->assertMissing((string) $path);
    expect(TicketExport::query()->count())->toBe(0);
});
