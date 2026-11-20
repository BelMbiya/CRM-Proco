<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Exports Excel de la file (US-1.10). Un export est une demande traçable : qui, quels filtres,
 * combien de lignes, quand ; le fichier est privé, réservé à son auteur et expire après 24 h.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_exports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->jsonb('filters');
            $table->string('sort', 30)->nullable();
            $table->string('status', 12)->default('pending');
            $table->unsignedInteger('row_count')->nullable();
            $table->string('path', 255)->nullable();
            $table->string('error', 255)->nullable();
            $table->timestampTz('expires_at')->index();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE ticket_exports ADD CONSTRAINT ticket_exports_status_valid CHECK (status IN ('pending','processing','ready','failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_exports');
    }
};
