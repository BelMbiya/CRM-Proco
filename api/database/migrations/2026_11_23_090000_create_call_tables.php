<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * US-3.4 / US-3.5 — Liste d'appels, imports, tentatives et réponses.
 *
 * - campaign_contacts : un numéro (E.164) par campagne (unicité = dernier rempart contre les
 *   doublons d'import) ; index partiels alignés sur la file « appel suivant ».
 * - call_attempts / call_answers : historique en AJOUT SEUL (déclencheur) — une tentative ou une
 *   réponse ne se modifie jamais après coup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_imports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('campaign_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->string('original_name', 200);
            $table->string('path');
            $table->string('status', 12)->default('pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->unsignedInteger('recognized_count')->default(0);
            $table->jsonb('errors')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE contact_imports ADD CONSTRAINT contact_imports_status_check CHECK (status IN ('pending', 'processing', 'done', 'failed'))");

        Schema::create('campaign_contacts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 16);
            $table->string('name', 120)->nullable();
            $table->foreignId('customer_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('import_id')->nullable()->index()->constrained('contact_imports')->nullOnDelete();
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            // Réservation par un agent (bail : libérée d'office à expiration, onglet fermé ou panne).
            $table->foreignId('reserved_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestampTz('reserved_until')->nullable();
            $table->timestampTz('callback_at')->nullable();
            $table->foreignId('callback_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('last_outcome', 16)->nullable();
            $table->timestampTz('last_attempt_at')->nullable();
            $table->timestampsTz();

            $table->unique(['campaign_id', 'phone']);
        });

        DB::statement("ALTER TABLE campaign_contacts ADD CONSTRAINT campaign_contacts_e164 CHECK (phone ~ '^\\+[1-9][0-9]{6,14}$')");
        DB::statement("ALTER TABLE campaign_contacts ADD CONSTRAINT campaign_contacts_status_check CHECK (status IN ('pending', 'in_progress', 'callback', 'completed', 'refused', 'invalid', 'out_of_target', 'exhausted'))");
        // File d'appels : à appeler (par échéance), rappels (par heure), réservations en cours.
        DB::statement("CREATE INDEX campaign_contacts_due ON campaign_contacts (campaign_id, next_attempt_at NULLS FIRST, id) WHERE status = 'pending'");
        DB::statement("CREATE INDEX campaign_contacts_callbacks ON campaign_contacts (campaign_id, callback_at) WHERE status = 'callback'");
        DB::statement("CREATE INDEX campaign_contacts_reserved ON campaign_contacts (campaign_id, reserved_until) WHERE status = 'in_progress'");

        Schema::create('call_attempts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_contact_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('agent_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('questionnaire_version_id')->index()->constrained()->restrictOnDelete();
            $table->string('outcome', 16);
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at');
            $table->unsignedInteger('duration_seconds');
            $table->timestampTz('callback_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('ticket_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            // Rapports par campagne et activité par agent, sur la période.
            $table->index(['campaign_id', 'ended_at']);
            $table->index(['agent_id', 'ended_at']);
        });
        DB::statement("ALTER TABLE call_attempts ADD CONSTRAINT call_attempts_outcome_check CHECK (outcome IN ('completed', 'refused', 'callback', 'no_answer', 'busy', 'voicemail', 'wrong_number', 'out_of_target'))");
        DB::statement('ALTER TABLE call_attempts ADD CONSTRAINT call_attempts_time_check CHECK (ended_at >= started_at)');

        Schema::create('call_answers', function (Blueprint $table) {
            $table->foreignId('call_attempt_id')->constrained()->restrictOnDelete();
            $table->string('question_key', 40);
            $table->jsonb('value');
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['call_attempt_id', 'question_key']);
            // Répartition des réponses par question (rapports).
            $table->index('question_key');
        });

        foreach (['call_attempts', 'call_answers'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION append_only_guard()");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('call_answers');
        Schema::dropIfExists('call_attempts');
        Schema::dropIfExists('campaign_contacts');
        Schema::dropIfExists('contact_imports');
    }
};
