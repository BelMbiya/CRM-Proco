<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * spatie/laravel-permission : la clé primaire de role_has_permissions est (permission_id, role_id).
 * La recherche « permissions d'un rôle » (faite à chaque chargement des droits) filtre sur role_id,
 * qui n'est pas en tête d'index → index dédié.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_has_permissions', function (Blueprint $table) {
            $table->index('role_id', 'role_has_permissions_role_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('role_has_permissions', function (Blueprint $table) {
            $table->dropIndex('role_has_permissions_role_id_index');
        });
    }
};
