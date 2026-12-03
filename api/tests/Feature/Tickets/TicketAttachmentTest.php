<?php

/*
 * US-1.7 — Pièces jointes : type réel vérifié, 10 Mo, nom aléatoire, stockage privé,
 * empreinte SHA-256, téléchargement réservé à qui voit le ticket et tracé dans l'audit.
 */

use App\Domain\Ticket\TicketStatus;
use App\Exceptions\ImmutableRecordException;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const MINIMAL_PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

/** PNG 1×1 transparent, valide. */
function tinyPng(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
}

/**
 * Document OOXML minimal (docx/xlsx). `$macro` ajoute un projet VBA (fichier piégé).
 */
function ooxml(string $kind, bool $macro = false): string
{
    $path = tempnam(sys_get_temp_dir(), 'ooxml');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $main = $kind === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
    $type = $kind === 'docx'
        ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'
        : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/'.$main.'" ContentType="'.$type.'"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>');
    $zip->addFromString($main, '<?xml version="1.0"?><root/>');
    if ($macro) {
        $zip->addFromString(($kind === 'docx' ? 'word' : 'xl').'/vbaProject.bin', 'Attribute VB_Name = "Evil"');
    }
    $zip->close();
    $contents = (string) file_get_contents($path);
    unlink($path);

    return $contents;
}

function upload(string $name, string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

beforeEach(function () {
    Storage::fake('local');
    $this->team = Team::factory()->create();
    $this->agent = signedInMember($this->team);
    $this->ticket = Ticket::factory()->inStatus(TicketStatus::InProgress)->create(['team_id' => $this->team->id, 'assignee_id' => $this->agent->id]);
});

describe('dépôt', function () {
    it('joint un PDF : stockage privé, nom aléatoire, empreinte, audit', function () {
        $response = $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload('Facture novembre.pdf', MINIMAL_PDF)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Facture novembre.pdf')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.size', strlen(MINIMAL_PDF))
            ->assertJsonPath('data.sha256', hash('sha256', MINIMAL_PDF))
            ->assertJsonMissingPath('data.stored_path');

        $attachment = TicketAttachment::query()->sole();
        expect($attachment->stored_path)->toStartWith("attachments/tickets/{$this->ticket->ulid}/")
            ->and($attachment->stored_path)->toEndWith('.pdf')
            ->and($attachment->stored_path)->not->toContain('Facture');
        Storage::disk('local')->assertExists($attachment->stored_path);

        expect(AuditLog::query()->where('action', 'ticket.attachment.added')->count())->toBe(1)
            ->and($response->json('data.id'))->toBe($attachment->ulid);
    });

    it('accepte images, Word et Excel sans macro', function (string $name, Closure $contents, string $mime) {
        $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload($name, $contents())], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.mime_type', $mime);
    })->with([
        'png' => ['capture.png', fn () => tinyPng(), 'image/png'],
        'docx' => ['courrier.docx', fn () => ooxml('docx'), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx' => ['releve.xlsx', fn () => ooxml('xlsx'), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    ]);

    it('rattache la pièce à un commentaire du même ticket', function () {
        $comment = TicketComment::query()->create(['ticket_id' => $this->ticket->id, 'author_id' => $this->agent->id, 'body' => 'Voir pièce', 'is_internal' => false]);

        $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload('a.pdf', MINIMAL_PDF), 'comment_id' => $comment->ulid], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.comment_id', $comment->ulid);
    });

    it('🛡️ refuse le commentaire d\'un autre ticket', function () {
        $other = Ticket::factory()->create(['team_id' => $this->team->id]);
        $comment = TicketComment::query()->create(['ticket_id' => $other->id, 'author_id' => $this->agent->id, 'body' => 'x', 'is_internal' => false]);

        $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload('a.pdf', MINIMAL_PDF), 'comment_id' => $comment->ulid], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('comment_id');
    });

    it('🛡️ refuse les fichiers dangereux ou déguisés', function (string $name, Closure $contents) {
        $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload($name, $contents())], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        expect(TicketAttachment::query()->count())->toBe(0);
        expect(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'exécutable renommé en PDF' => ['facture.pdf', fn () => "MZ\x90\x00".str_repeat("\x00", 200)],
        'image annoncée comme PDF' => ['facture.pdf', fn () => tinyPng()],
        'PDF annoncé comme image' => ['photo.png', fn () => MINIMAL_PDF],
        'Word avec macro (docx piégé)' => ['courrier.docx', fn () => ooxml('docx', macro: true)],
        'Excel avec macro' => ['releve.xlsx', fn () => ooxml('xlsx', macro: true)],
        'PDF avec JavaScript' => ['facture.pdf', fn () => str_replace('/Type /Catalog', '/Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >>', MINIMAL_PDF)],
        'ancien format Office (macros possibles)' => ['vieux.doc', fn () => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 512)],
        'script HTML' => ['page.html', fn () => '<script>alert(1)</script>'],
        'SVG (scriptable)' => ['logo.svg', fn () => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        'archive ZIP quelconque' => ['docs.zip', fn () => ooxml('docx')],
    ]);

    it('refuse un fichier de plus de 10 Mo', function () {
        $big = UploadedFile::fake()->create('gros.pdf', 10 * 1024 + 1, 'application/pdf');

        $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => $big], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    });

    it('🛡️ réduit un nom de fichier hostile à une étiquette sûre', function () {
        $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload('../../etc/<b>passwd</b>.pdf', MINIMAL_PDF)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'b.pdf'); // le client ne transmet que la fin du chemin
    });

    it('🛡️ refuse le dépôt sans droit de commenter, ou sur un ticket invisible', function () {
        $foreign = Ticket::factory()->create();
        $this->post("/v1/tickets/{$foreign->ulid}/attachments", ['file' => upload('a.pdf', MINIMAL_PDF)], ['Accept' => 'application/json'])->assertNotFound();

        $this->flushSession();
        app('auth')->forgetGuards();
        signedInMember($this->team, 'quality');
        $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload('a.pdf', MINIMAL_PDF)], ['Accept' => 'application/json'])->assertForbidden();
    });
});

describe('consultation', function () {
    beforeEach(function () {
        $id = $this->post("/v1/tickets/{$this->ticket->ulid}/attachments", ['file' => upload('Facture.pdf', MINIMAL_PDF)], ['Accept' => 'application/json'])->json('data.id');
        $this->attachment = TicketAttachment::query()->where('ulid', $id)->sole();
    });

    it('liste les pièces du ticket', function () {
        $this->getJson("/v1/tickets/{$this->ticket->ulid}/attachments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uploaded_by.id', $this->agent->ulid);
    });

    it('télécharge en pièce jointe forcée, sans interprétation par le navigateur, et trace l\'accès', function () {
        $response = $this->get("/v1/tickets/{$this->ticket->ulid}/attachments/{$this->attachment->ulid}")->assertOk();

        expect($response->streamedContent())->toBe(MINIMAL_PDF)
            ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox')
            ->and(AuditLog::query()->where('action', 'ticket.attachment.downloaded')->count())->toBe(1);
    });

    it('apparaît dans la chronologie', function () {
        $events = $this->getJson("/v1/tickets/{$this->ticket->ulid}/timeline")->assertOk()->json('data');

        expect(collect($events)->firstWhere('type', 'attachment')['data']['name'])->toBe('Facture.pdf');
    });

    it('🛡️ n\'est pas accessible via un autre ticket, ni hors périmètre', function () {
        $other = Ticket::factory()->create(['team_id' => $this->team->id]);
        $this->get("/v1/tickets/{$other->ulid}/attachments/{$this->attachment->ulid}")->assertNotFound();

        $this->flushSession();
        app('auth')->forgetGuards();
        signedInMember(Team::factory()->create());
        $this->get("/v1/tickets/{$this->ticket->ulid}/attachments/{$this->attachment->ulid}")->assertNotFound();
    });

    it('🛡️ est en ajout seul', function () {
        expect(fn () => $this->attachment->delete())->toThrow(ImmutableRecordException::class);
    });
});
