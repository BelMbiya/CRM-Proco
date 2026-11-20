<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Pièces jointes des tickets (US-1.7).
 *
 *  - fichier stocké hors de la racine web (disque privé), sous un nom aléatoire : le nom fourni
 *    par le client n'est qu'une étiquette d'affichage, jamais un chemin ;
 *  - empreinte SHA-256 : intégrité et repérage des doublons ;
 *  - ajout seul (trigger) : une pièce versée au dossier d'une plainte ne disparaît pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comment_id')->nullable()->index()->constrained('ticket_comments')->restrictOnDelete();
            $table->foreignId('uploaded_by')->index()->constrained('users')->restrictOnDelete();
            $table->string('original_name', 255);
            $table->string('stored_path', 255)->unique();
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64)->index();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['ticket_id', 'id']);
        });

        DB::statement('ALTER TABLE ticket_attachments ADD CONSTRAINT ticket_attachments_size_positive CHECK (size > 0)');
        DB::unprepared('CREATE TRIGGER ticket_attachments_append_only BEFORE UPDATE OR DELETE ON ticket_attachments FOR EACH ROW EXECUTE FUNCTION append_only_guard()');
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_attachments');
    }
};
