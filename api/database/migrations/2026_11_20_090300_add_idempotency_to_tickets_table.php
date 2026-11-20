<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Idempotence de la création de ticket (en-tête `Idempotency-Key`).
 *
 * La clé est stockée sur le ticket lui-même, sous contrainte d'unicité par auteur : deux
 * requêtes rejouées en parallèle (double clic, reprise réseau) ne peuvent créer qu'un ticket,
 * garanti par la base et non par une vérification applicative sujette aux courses.
 * L'empreinte du contenu détecte la réutilisation d'une clé pour une autre demande.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable();
            $table->char('idempotency_fingerprint', 64)->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX tickets_idempotency_unique ON tickets (created_by, idempotency_key) WHERE idempotency_key IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tickets_idempotency_unique');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn(['idempotency_key', 'idempotency_fingerprint']);
        });
    }
};
