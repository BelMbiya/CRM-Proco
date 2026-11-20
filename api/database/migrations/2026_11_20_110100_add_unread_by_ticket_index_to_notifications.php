<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Pastille « tickets non lus » : lecture des tickets distincts non lus et marquage « vu » d'un
 * ticket. Index partiel (non lues seulement : il reste petit) sur l'identifiant de ticket jsonb.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE INDEX notifications_unread_by_ticket
            ON notifications (notifiable_type, notifiable_id, ((data->'ticket'->>'id')))
            WHERE read_at IS NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS notifications_unread_by_ticket');
    }
};
