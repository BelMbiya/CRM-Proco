<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Équipes (files de traitement) et arbre des catégories de plaintes (2 niveaux).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 80);
            $table->foreignId('supervisor_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // Unicité du nom sans tenir compte de la casse (« Recouvrement » = « recouvrement »).
        DB::statement('CREATE UNIQUE INDEX teams_name_unique ON teams (lower(name))');

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->index()->after('username')->constrained('teams')->nullOnDelete();
        });

        Schema::create('ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('parent_id')->nullable()->index()->constrained('ticket_categories')->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        // Un nom unique par niveau (sous un même parent), sans tenir compte de la casse.
        DB::statement('CREATE UNIQUE INDEX ticket_categories_name_unique ON ticket_categories (coalesce(parent_id, 0), lower(name))');
        DB::statement('ALTER TABLE ticket_categories ADD CONSTRAINT ticket_categories_not_own_parent CHECK (parent_id IS NULL OR parent_id <> id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_categories');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('team_id'));
        Schema::dropIfExists('teams');
    }
};
