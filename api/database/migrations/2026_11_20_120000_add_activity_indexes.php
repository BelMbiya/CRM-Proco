<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Activité des agents (US-2.8) : chaque compteur lit un index aligné sur son filtre
 * (acteur/auteur/créateur + date), pour rester instantané quand l'historique grossit.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX ticket_status_histories_actor_activity ON ticket_status_histories (actor_id, to_status, created_at) WHERE to_status IN ('resolved', 'closed')");
        DB::statement('CREATE INDEX ticket_comments_author_public_activity ON ticket_comments (author_id, created_at) WHERE is_internal = false');
        DB::statement('CREATE INDEX tickets_creator_activity ON tickets (created_by, created_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tickets_creator_activity');
        DB::statement('DROP INDEX IF EXISTS ticket_comments_author_public_activity');
        DB::statement('DROP INDEX IF EXISTS ticket_status_histories_actor_activity');
    }
};
