<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // PostgreSQL n'indexe pas automatiquement les clés étrangères : index explicite.
            $table->foreignId('invited_by')->nullable()->index()->constrained('users')->nullOnDelete();
            // Seule l'empreinte SHA-256 du jeton est stockée : une fuite de la base ne donne aucun lien utilisable.
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampsTz();
        });

        // Invariant garanti par la base : au plus une invitation en attente par utilisateur.
        // Index partiel = minuscule (seules les invitations en attente y figurent) et sert aussi la recherche par user_id.
        DB::statement('CREATE UNIQUE INDEX user_invitations_one_pending ON user_invitations (user_id) WHERE accepted_at IS NULL');
        DB::statement('CREATE INDEX user_invitations_user_id ON user_invitations (user_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitations');
    }
};
