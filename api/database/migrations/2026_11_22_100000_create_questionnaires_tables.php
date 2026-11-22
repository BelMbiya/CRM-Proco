<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * US-3.2 — Questionnaires d'appel versionnés.
 *
 * - Une VERSION porte la définition (questions, options, conditions) en jsonb.
 * - Au plus un brouillon par questionnaire (index unique partiel) ; les versions publiées sont
 *   FIGÉES par déclencheur : les réponses des appels restent liées à la question réellement posée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaires', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->foreignId('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX questionnaires_name_unique ON questionnaires (lower(name))');

        Schema::create('questionnaire_versions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('questionnaire_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 12);
            $table->jsonb('definition');
            // Verrou optimiste du brouillon (deux concepteurs simultanés → 412).
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();

            $table->unique(['questionnaire_id', 'number']);
        });

        DB::statement("ALTER TABLE questionnaire_versions ADD CONSTRAINT questionnaire_versions_status_check CHECK (status IN ('draft', 'published'))");
        DB::statement("CREATE UNIQUE INDEX questionnaire_versions_one_draft ON questionnaire_versions (questionnaire_id) WHERE status = 'draft'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION questionnaire_versions_freeze_published() RETURNS trigger AS $$
            BEGIN
                IF OLD.status = 'published' THEN
                    RAISE EXCEPTION 'questionnaire_versions: une version publiée est immuable (id %)', OLD.id;
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER questionnaire_versions_freeze_published
            BEFORE UPDATE OR DELETE ON questionnaire_versions
            FOR EACH ROW EXECUTE FUNCTION questionnaire_versions_freeze_published();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS questionnaire_versions_freeze_published()');
        Schema::dropIfExists('questionnaires');
    }
};
