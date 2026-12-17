<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index pour les requêtes fréquentes : tableau de bord (comptages par période),
 * liste des clients, notifications "biens proches de vos favoris".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index('created_at');
            $table->index('last_seen_at');
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->index('created_at');
            $table->index(['commune', 'type', 'transaction'], 'properties_matching_index');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['last_seen_at']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex('properties_matching_index');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
