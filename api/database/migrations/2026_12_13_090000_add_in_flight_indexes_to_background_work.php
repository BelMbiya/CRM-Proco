<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Index partiels des demandes en cours (exports, imports) : la purge des demandes bloquées
 * (crm:reap-stalled-work, toutes les 5 min) ne lit que les lignes « pending » ou « processing ».
 */
return new class extends Migration
{
    private const TABLES = ['ticket_exports', 'campaign_exports', 'contact_imports'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$table}_in_flight ON {$table} (status, updated_at) WHERE status IN ('pending', 'processing')");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("DROP INDEX IF EXISTS {$table}_in_flight");
        }
    }
};
