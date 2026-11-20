<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Tickets et leurs historiques.
 *
 * Performance (file de travail) :
 *  - index composites alignés sur les filtres de la file + `id` pour la pagination par curseur ;
 *  - index partiel des tickets ouverts (la file courante, petite fraction du volume total) ;
 *  - recherche trigramme sur l'objet.
 * Intégrité :
 *  - CHECK sur statut, priorité et canal ; version ≥ 1 (verrouillage optimiste) ;
 *  - historiques en ajout seul (trigger), comme le journal d'audit.
 */
return new class extends Migration
{
    private const STATUSES = ['new', 'assigned', 'in_progress', 'waiting_customer', 'waiting_third_party', 'resolved', 'closed', 'cancelled'];

    private const PRIORITIES = ['low', 'normal', 'high', 'critical'];

    private const CHANNELS = ['phone', 'email', 'whatsapp', 'walk_in', 'other'];

    public function up(): void
    {
        // Compteur de références par année, incrémenté par une instruction atomique.
        Schema::create('ticket_sequences', function (Blueprint $table) {
            $table->smallInteger('year')->primary();
            $table->unsignedInteger('last_value');
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('reference', 24)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->index()->constrained('ticket_categories')->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->string('channel', 20);
            $table->string('priority', 10);
            $table->string('status', 24)->default('new');
            $table->string('subject', 200);
            $table->text('description');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedSmallInteger('reopened_count')->default(0);
            $table->timestampTz('status_changed_at')->useCurrent();
            $table->timestampTz('first_response_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->index(['team_id', 'status', 'id']);
            $table->index(['assignee_id', 'status', 'id']);
            $table->index(['customer_id', 'id']);
            $table->index(['status', 'priority', 'id']);
            $table->index('created_at');
        });

        $in = fn (array $values) => "'".implode("','", $values)."'";
        DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_status_valid CHECK (status IN ('.$in(self::STATUSES).'))');
        DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_priority_valid CHECK (priority IN ('.$in(self::PRIORITIES).'))');
        DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_channel_valid CHECK (channel IN ('.$in(self::CHANNELS).'))');
        DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_version_positive CHECK (version >= 1)');
        DB::statement('CREATE INDEX tickets_subject_trgm ON tickets USING gin (subject gin_trgm_ops)');
        // File de travail : seuls les tickets ouverts, triés par priorité puis ancienneté.
        DB::statement("CREATE INDEX tickets_open_queue ON tickets (team_id, priority, id) WHERE status IN ('new','assigned','in_progress','waiting_customer','waiting_third_party')");

        Schema::create('ticket_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('transition', 30)->nullable();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            // Temps passé dans l'état précédent : base des indicateurs de traitement et des SLA.
            $table->unsignedBigInteger('duration_seconds')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['ticket_id', 'id']);
        });

        Schema::create('ticket_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_assignee_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('to_assignee_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('from_team_id')->nullable()->index()->constrained('teams')->restrictOnDelete();
            $table->foreignId('to_team_id')->nullable()->index()->constrained('teams')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['ticket_id', 'id']);
        });

        Schema::create('ticket_comments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->index()->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['ticket_id', 'id']);
        });

        // Historiques en ajout seul, garantis par la base (ni modification ni suppression :
        // un ticket qui a un historique ne peut donc pas être supprimé, la traçabilité est garantie).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION append_only_guard() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% est en ajout seul : % interdit', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        foreach (['ticket_status_histories', 'ticket_assignments', 'ticket_comments'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION append_only_guard()");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_comments');
        Schema::dropIfExists('ticket_assignments');
        Schema::dropIfExists('ticket_status_histories');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('ticket_sequences');
        DB::statement('DROP FUNCTION IF EXISTS append_only_guard()');
    }
};
