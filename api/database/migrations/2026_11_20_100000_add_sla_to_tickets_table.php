<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * SLA des tickets (US-2.1, US-2.2).
 *
 * Échéances STOCKÉES (et non recalculées à la lecture) : la file et l'escalade les interrogent
 * par index. Seuils d'alerte à 80 % précalculés. Suspension en « attente client » cumulée en
 * minutes ouvrées. Marqueurs *_warned_at / *_breached_at posés une seule fois (UPDATE conditionnel).
 *
 * ticket_events : journal en ajout seul des événements non couverts par les autres historiques
 * (reclassification, alertes SLA), fusionné dans la chronologie.
 */
return new class extends Migration
{
    private const OPEN = "('new','assigned','in_progress','waiting_customer','waiting_third_party')";

    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->timestampTz('first_response_due_at')->nullable();
            $table->timestampTz('first_response_warn_at')->nullable();
            $table->timestampTz('resolution_due_at')->nullable();
            $table->timestampTz('resolution_warn_at')->nullable();
            $table->timestampTz('sla_paused_at')->nullable();
            $table->unsignedInteger('sla_paused_minutes')->default(0);
            $table->timestampTz('first_response_warned_at')->nullable();
            $table->timestampTz('first_response_breached_at')->nullable();
            $table->timestampTz('resolution_warned_at')->nullable();
            $table->timestampTz('resolution_breached_at')->nullable();
        });

        // Index partiels de l'escalade : seuls les tickets encore « à surveiller » y figurent.
        DB::statement('CREATE INDEX tickets_fr_warn ON tickets (first_response_warn_at) WHERE first_response_at IS NULL AND first_response_warned_at IS NULL');
        DB::statement('CREATE INDEX tickets_fr_breach ON tickets (first_response_due_at) WHERE first_response_at IS NULL AND first_response_breached_at IS NULL');
        DB::statement('CREATE INDEX tickets_res_warn ON tickets (resolution_warn_at) WHERE resolution_warned_at IS NULL AND sla_paused_at IS NULL AND status IN '.self::OPEN);
        DB::statement('CREATE INDEX tickets_res_breach ON tickets (resolution_due_at) WHERE resolution_breached_at IS NULL AND sla_paused_at IS NULL AND status IN '.self::OPEN);

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->jsonb('data');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['ticket_id', 'id']);
        });

        DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_valid CHECK (type IN ('updated','sla_warning','sla_breach'))");
        DB::unprepared('CREATE TRIGGER ticket_events_append_only BEFORE UPDATE OR DELETE ON ticket_events FOR EACH ROW EXECUTE FUNCTION append_only_guard()');
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');

        foreach (['tickets_fr_warn', 'tickets_fr_breach', 'tickets_res_warn', 'tickets_res_breach'] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn([
                'first_response_due_at', 'first_response_warn_at', 'resolution_due_at', 'resolution_warn_at',
                'sla_paused_at', 'sla_paused_minutes', 'first_response_warned_at', 'first_response_breached_at',
                'resolution_warned_at', 'resolution_breached_at',
            ]);
        });
    }
};
