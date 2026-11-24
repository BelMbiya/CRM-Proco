<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-3.9 — Langue préférée du client (code ISO 639, la liste proposée est un paramètre).
 * Pas d'index : la langue n'est ni un filtre ni un tri de liste à ce jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('preferred_language', 3)->nullable()->after('notes');
        });

        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_preferred_language_code CHECK (preferred_language IS NULL OR preferred_language ~ '^[a-z]{2,3}$')");
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('preferred_language');
        });
    }
};
