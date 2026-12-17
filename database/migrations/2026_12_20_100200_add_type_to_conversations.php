<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deux circuits de messagerie, toujours avec l'admin comme intermédiaire :
 *  - client_admin  : client ↔ admin à propos d'un bien (existant, inchangé) ;
 *  - vendeur_admin : vendeur ↔ admin, en général (property_id nul) ou à propos d'une de ses annonces.
 * Les conversations existantes deviennent "client_admin" (valeur par défaut).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('type', 20)->default('client_admin')->after('id');
            $table->foreignId('property_id')->nullable()->change();

            $table->index(['type', 'last_message_at']);
        });
    }

    public function down(): void
    {
        // Les conversations vendeur ↔ admin sans bien ne peuvent pas survivre au retour en arrière
        \Illuminate\Support\Facades\DB::table('conversations')->whereNull('property_id')->delete();

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['type', 'last_message_at']);
            $table->dropColumn('type');
            $table->foreignId('property_id')->nullable(false)->change();
        });
    }
};
