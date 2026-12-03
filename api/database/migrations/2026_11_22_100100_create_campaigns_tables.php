<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * US-3.3 — Campagnes d'appels sortants et équipes affectées.
 * Contraintes CHECK : statut, dates, plage d'appel, règles de relance (dernier rempart après la validation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 150);
            // Commanditaire (donneur d'ordre, ex. « Vodacom Congo ») et période ciblée (« Mars 2026 »).
            $table->string('sponsor', 120)->nullable();
            $table->string('period_label', 60)->nullable();
            $table->text('description')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->foreignId('questionnaire_version_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('status', 12)->default('draft');
            $table->unsignedSmallInteger('max_attempts')->default(3);
            $table->unsignedInteger('retry_delay_minutes')->default(120);
            $table->time('call_window_start')->default('08:00');
            $table->time('call_window_end')->default('17:00');
            // Verrou optimiste (modifications et transitions concurrentes → 412).
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('activated_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('CREATE UNIQUE INDEX campaigns_name_unique ON campaigns (lower(name))');
        DB::statement("CREATE INDEX campaigns_running ON campaigns (status) WHERE status IN ('active', 'paused')");
        DB::statement("ALTER TABLE campaigns ADD CONSTRAINT campaigns_status_check CHECK (status IN ('draft', 'active', 'paused', 'completed', 'archived'))");
        DB::statement('ALTER TABLE campaigns ADD CONSTRAINT campaigns_dates_check CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on)');
        DB::statement('ALTER TABLE campaigns ADD CONSTRAINT campaigns_window_check CHECK (call_window_start < call_window_end)');
        DB::statement('ALTER TABLE campaigns ADD CONSTRAINT campaigns_attempts_check CHECK (max_attempts BETWEEN 1 AND 10 AND retry_delay_minutes BETWEEN 5 AND 10080)');

        Schema::create('campaign_team', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->index()->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['campaign_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_team');
        Schema::dropIfExists('campaigns');
    }
};
