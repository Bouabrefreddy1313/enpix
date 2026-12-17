<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alertes : un client suit un annonceur (sans jamais voir son identité) et choisit ses préférences
 * de notifications (messages, annonceurs suivis, zones / communes surveillées).
 * Sûre en production : nouvelle table + colonne nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['follower_id', 'seller_id']);
            $table->index('seller_id');
        });

        Schema::table('users', function (Blueprint $table) {
            // {"messages": true, "followed": true, "zones": true, "communes": ["Cocody"], "transaction": null}
            $table->json('notification_preferences')->nullable()->after('avatar');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });

        Schema::dropIfExists('seller_follows');
    }
};
