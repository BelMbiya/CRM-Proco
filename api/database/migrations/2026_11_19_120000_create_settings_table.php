<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Paramètres de l'instance (une ligne par clé). Les valeurs par défaut vivent dans le code
 * (App\Enums\Setting) : une clé absente de la table vaut sa valeur par défaut.
 * Lecture servie par le cache (CachedSettingsRepository) : la table n'est lue qu'après une modification.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->jsonb('value');
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestampTz('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
