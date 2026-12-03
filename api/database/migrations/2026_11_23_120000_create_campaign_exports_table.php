<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * US-3.7 — Exports Excel des résultats d'une campagne (générés en file d'attente, privés à leur
 * auteur, supprimés à expiration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_exports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('campaign_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->jsonb('filters');
            $table->string('status', 12)->default('pending');
            $table->unsignedInteger('row_count')->nullable();
            $table->string('path')->nullable();
            $table->string('error')->nullable();
            $table->timestampTz('expires_at')->index();
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE campaign_exports ADD CONSTRAINT campaign_exports_status_check CHECK (status IN ('pending', 'processing', 'ready', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_exports');
    }
};
