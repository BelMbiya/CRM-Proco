<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Suivi de l'envoi de l'e-mail d'invitation : en file → envoyé | en échec.
 * Sans ce suivi, un worker arrêté ou un SMTP mal configuré laisse l'invité sans e-mail,
 * et l'administrateur sans aucun signal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->string('mail_status', 10)->default('queued');
            $table->timestampTz('mailed_at')->nullable();
        });

        DB::statement("ALTER TABLE user_invitations ADD CONSTRAINT user_invitations_mail_status_valid CHECK (mail_status IN ('queued','sent','failed'))");
    }

    public function down(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->dropColumn(['mail_status', 'mailed_at']);
        });
    }
};
