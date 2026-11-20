<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Clients. Les numéros vivent dans une table dédiée :
 *  - un index unique couvre TOUS les numéros (principal et secondaires) : un numéro ne peut
 *    pas appartenir à deux fiches, aucun doublon de client par le téléphone ;
 *  - la recherche pendant l'appel est une lecture d'index exacte (format E.164 normalisé).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 160);
            $table->string('email', 254)->nullable()->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index('created_at');
        });

        DB::statement('CREATE INDEX customers_name_trgm ON customers USING gin (name gin_trgm_ops)');
        DB::statement('ALTER TABLE customers ADD CONSTRAINT customers_email_lowercase CHECK (email IS NULL OR email = lower(email))');

        Schema::create('customer_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->index()->constrained()->cascadeOnDelete();
            $table->string('phone', 16)->unique(); // E.164 : « + » et 15 chiffres au plus
            $table->boolean('is_primary')->default(false);
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement("ALTER TABLE customer_phones ADD CONSTRAINT customer_phones_e164 CHECK (phone ~ '^\\+[1-9][0-9]{6,14}$')");
        // Au plus un numéro principal par client.
        DB::statement('CREATE UNIQUE INDEX customer_phones_one_primary ON customer_phones (customer_id) WHERE is_primary');
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_phones');
        Schema::dropIfExists('customers');
    }
};
