<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * US-3.10 — Statistiques toutes campagnes sur une période : journal en ajout seul, inséré dans
 * l'ordre du temps → BRIN (quelques Ko) ; les filtres campagne et agent ont déjà leurs index composites.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX call_attempts_ended_at_brin ON call_attempts USING brin (ended_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS call_attempts_ended_at_brin');
    }
};
