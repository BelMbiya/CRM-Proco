<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bases d'appel par agent (US-B1 à B4) : chaque numéro appartient à au plus un agent.
 *
 * - `assigned_to` : agent responsable (null = non attribué : personne ne l'appelle).
 * - Index (campagne, agent, statut) : « Appel suivant » lit uniquement la base de l'agent ;
 *   index dédié sur la clé étrangère (règle du projet : toute FK mène un index).
 * - Imports : source (fichier ou clients du CRM), filtres et options d'attribution, rapport par agent.
 *   Les numéros existants restent non attribués : le pilotage les répartit (bandeau dans l'interface).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_contacts', function (Blueprint $table) {
            $table->foreignId('assigned_to')->nullable()->after('import_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at')->nullable()->after('assigned_to');
            $table->index('assigned_to');
            $table->index(['campaign_id', 'assigned_to', 'status']);
        });

        Schema::table('contact_imports', function (Blueprint $table) {
            $table->string('source', 12)->default('file')->after('user_id');
            $table->string('path')->nullable()->change();
            $table->jsonb('filters')->nullable()->after('path');
            $table->jsonb('assignment')->nullable()->after('filters');
            $table->jsonb('assigned')->nullable()->after('recognized_count');
            $table->unsignedInteger('unassigned_count')->default(0)->after('assigned');
        });

        DB::statement("ALTER TABLE contact_imports ADD CONSTRAINT contact_imports_source_check CHECK (source IN ('file', 'customers'))");
        DB::statement("ALTER TABLE contact_imports ADD CONSTRAINT contact_imports_path_check CHECK (source <> 'file' OR path IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE contact_imports DROP CONSTRAINT IF EXISTS contact_imports_path_check');
        DB::statement('ALTER TABLE contact_imports DROP CONSTRAINT IF EXISTS contact_imports_source_check');

        Schema::table('contact_imports', function (Blueprint $table) {
            $table->dropColumn(['source', 'filters', 'assignment', 'assigned', 'unassigned_count']);
        });

        Schema::table('campaign_contacts', function (Blueprint $table) {
            $table->dropIndex(['campaign_id', 'assigned_to', 'status']);
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn('assigned_at');
        });
    }
};
