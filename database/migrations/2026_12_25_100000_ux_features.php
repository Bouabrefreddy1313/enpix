<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expérience utilisateur : vus récemment, infos du quartier, fiches quartiers,
 * messages automatiques (hors horaires), image de partage. Sûre en production : ajouts uniquement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recently_viewed', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->timestamp('viewed_at');
            $table->unique(['user_id', 'property_id']);
            $table->index(['user_id', 'viewed_at']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->string('road_distance', 20)->nullable()->after('car_access');   // bord_route | moins_200 | 200_500 | plus_500
            $table->string('rainy_access', 10)->nullable()->after('road_distance');  // bon | moyen | difficile
            $table->json('transports')->nullable()->after('rainy_access');          // gbaka, woro_woro, bus, bateau_bus
            $table->json('nearby')->nullable()->after('transports');                // commerces, ecoles, sante
            $table->string('nearby_note', 200)->nullable()->after('nearby');
            $table->string('share_image', 191)->nullable()->after('seo_description'); // chemin (disque public) de l'image 1080×1080
            $table->string('share_image_hash', 40)->nullable()->after('share_image');
        });

        Schema::create('neighborhoods', function (Blueprint $table) {
            $table->id();
            $table->string('commune', 60);
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->string('ambiance', 255)->nullable();
            $table->json('highlights')->nullable();  // points forts (liste courte)
            $table->timestamps();
            $table->unique(['commune', 'slug']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false)->after('type'); // réponse automatique (hors horaires)
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('is_automatic'));
        Schema::dropIfExists('neighborhoods');
        Schema::table('properties', fn (Blueprint $table) => $table->dropColumn(['road_distance', 'rainy_access', 'transports', 'nearby', 'nearby_note', 'share_image', 'share_image_hash']));
        Schema::dropIfExists('recently_viewed');
    }
};
