<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PostgreSQL uniquement.
 * Performance : index B-tree pour l'unicité et le tri, index GIN trigramme pour la recherche
 * « contient » (ILIKE '%…%') sur nom + e-mail + username en une seule structure.
 * Intégrité : contraintes CHECK — la base refuse une donnée mal formée même si l'application se trompe.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('username', 30)->unique();
            $table->string('name', 120);
            $table->string('email', 254)->unique();
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password')->nullable(); // null tant que l'invitation n'est pas acceptée
            $table->boolean('is_active')->default(true);
            $table->timestampTz('locked_until')->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
            // Dernier pas de temps TOTP accepté : anti-rejeu par compare-and-set atomique.
            $table->bigInteger('two_factor_last_timestep')->nullable();
            $table->timestampTz('password_changed_at')->nullable();
            $table->timestampTz('last_login_at')->nullable();
            $table->ipAddress('last_login_ip')->nullable();
            $table->rememberToken();
            $table->timestampsTz();

            // Tris de la liste d'administration.
            $table->index('name');
            $table->index('created_at');
            $table->index('last_login_at');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_username_format CHECK (username ~ '^[a-z][a-z0-9._-]{2,29}$')");
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_lowercase CHECK (email = lower(email))');

        // Recherche plein texte partielle : une seule expression indexée, utilisée telle quelle par UserQuery.
        DB::statement("CREATE INDEX users_search_trgm ON users USING gin ((name || ' ' || email || ' ' || username) gin_trgm_ops)");

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
