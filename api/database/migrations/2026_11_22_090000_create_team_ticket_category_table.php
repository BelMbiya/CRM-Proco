<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * US-3.1 — Rattachement plusieurs-à-plusieurs entre équipes et catégories de plaintes.
 * Clé primaire (équipe, catégorie) : sert aussi la lecture « catégories d'une équipe » ;
 * index inverse pour « équipes d'une catégorie ». Suppression en cascade : jamais d'orphelin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_ticket_category', function (Blueprint $table) {
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_category_id')->index()->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['team_id', 'ticket_category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_ticket_category');
    }
};
