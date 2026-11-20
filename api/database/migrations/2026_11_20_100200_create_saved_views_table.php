<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Vues sauvegardées de la file (US-2.6) : une requête de filtres nommée, personnelle ou partagée
 * à une équipe. Nom unique par auteur (insensible à la casse).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('query', 500);
            $table->timestampsTz();
        });

        DB::statement('CREATE UNIQUE INDEX saved_views_user_name ON saved_views (user_id, lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_views');
    }
};
