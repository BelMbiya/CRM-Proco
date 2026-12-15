<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Métriques agrégées par minute (US-4.3), écrites par crm:metrics:flush et conservées 30 jours.
 * Une ligne par minute (clé primaire) : l'agrégation est un upsert idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE system_metric_points (
                minute timestamptz PRIMARY KEY,
                requests integer NOT NULL DEFAULT 0 CHECK (requests >= 0),
                errors_4xx integer NOT NULL DEFAULT 0 CHECK (errors_4xx >= 0),
                errors_5xx integer NOT NULL DEFAULT 0 CHECK (errors_5xx >= 0),
                latency_buckets integer[] NOT NULL DEFAULT '{0,0,0,0,0,0,0,0}',
                queue_depth integer NOT NULL DEFAULT 0 CHECK (queue_depth >= 0)
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS system_metric_points');
    }
};
