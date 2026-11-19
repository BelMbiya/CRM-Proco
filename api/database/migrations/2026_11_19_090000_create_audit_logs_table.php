<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Journal d'audit — table à forte volumétrie, en ajout seul.
 *
 * Performance :
 *  - lectures paginées par curseur sur `id` (monotone) : index composites (filtre, id) ;
 *  - BRIN sur created_at : quelques Ko pour des millions de lignes insérées dans l'ordre du temps ;
 *  - jsonb (binaire, compact) pour changes/metadata ; inet pour l'IP.
 * Intégrité : trigger PostgreSQL qui refuse UPDATE, DELETE et TRUNCATE, même en SQL brut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 100);
            $table->string('target_type', 100)->nullable();
            $table->string('target_id', 26)->nullable();
            $table->jsonb('changes')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['actor_id', 'id']);
            $table->index(['target_type', 'target_id', 'id']);
        });

        DB::statement('CREATE INDEX audit_logs_created_at_brin ON audit_logs USING brin (created_at)');

        // varchar_pattern_ops : sert l'égalité ET le préfixe (LIKE 'auth.%'), quel que soit le classement
        // (collation) de la base — un B-tree classique ignore le LIKE hors collation « C ».
        DB::statement('CREATE INDEX audit_logs_action_pattern_index ON audit_logs (action varchar_pattern_ops, id)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_logs_prevent_mutation() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'audit_logs est en ajout seul : % interdit', TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_logs_no_update_delete
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION audit_logs_prevent_mutation();

            CREATE TRIGGER audit_logs_no_truncate
                BEFORE TRUNCATE ON audit_logs
                FOR EACH STATEMENT EXECUTE FUNCTION audit_logs_prevent_mutation();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        DB::statement('DROP FUNCTION IF EXISTS audit_logs_prevent_mutation()');
    }
};
