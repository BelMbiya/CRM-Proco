<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des sauvegardes et des restaurations d'essai (US-4.5) : ajout seul, garanti par la base.
 * Lu par l'écran Supervision (dernière sauvegarde, dernier essai de restauration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('status', 10);
            $table->string('disk', 40)->nullable();
            $table->string('path', 255)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error', 500)->nullable();
            $table->jsonb('details')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            // « Dernière sauvegarde réussie », « dernier essai » : lecture par type et date.
            $table->index(['kind', 'status', 'created_at']);
        });

        DB::statement("ALTER TABLE backup_runs ADD CONSTRAINT backup_runs_kind_check CHECK (kind IN ('backup', 'verify'))");
        DB::statement("ALTER TABLE backup_runs ADD CONSTRAINT backup_runs_status_check CHECK (status IN ('succeeded', 'failed'))");

        // Fonction créée avec les historiques de tickets ; recréée ici pour rester autonome.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION append_only_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% est en ajout seul : % interdit', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
        SQL);
        DB::unprepared('CREATE TRIGGER backup_runs_append_only BEFORE UPDATE OR DELETE ON backup_runs FOR EACH ROW EXECUTE FUNCTION append_only_guard()');
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};
