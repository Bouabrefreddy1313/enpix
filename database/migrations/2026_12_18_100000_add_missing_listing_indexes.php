<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index complémentaires (les autres existent déjà : properties status+published_at, commune, price,
 * is_featured, transaction+type ; messages conversation_id+created_at ; conversations user_id+last_message_at ;
 * page_visits created_at, property_id+created_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->index('type');           // filtre "type" seul (puces de catégories)
            $table->index('published_at');   // tri "plus récents"
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->index('last_message_at'); // boîte de réception admin (toutes conversations)
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropIndex(['published_at']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['last_message_at']);
        });
    }
};
