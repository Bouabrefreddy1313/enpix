<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            // Générée après insertion à partir de l'id (IMM-0001) : nullable le temps de l'INSERT.
            $table->string('reference', 20)->nullable()->unique();

            $table->enum('type', ['appartement', 'maison', 'villa', 'studio', 'terrain', 'bureau', 'magasin']);
            $table->enum('transaction', ['location', 'vente']);
            $table->unsignedBigInteger('price'); // FCFA
            $table->enum('price_period', ['jour', 'mois', 'an'])->nullable();

            $table->string('city', 100)->default('Abidjan');
            $table->string('commune', 100);
            $table->string('quartier', 150);
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->unsignedTinyInteger('bedrooms')->default(0);
            $table->unsignedTinyInteger('bathrooms')->default(0);
            $table->unsignedTinyInteger('living_rooms')->default(0);
            $table->unsignedInteger('surface_m2')->nullable();
            $table->boolean('furnished')->default(false);
            $table->json('features')->nullable();

            $table->longText('description');

            $table->enum('status', ['brouillon', 'publie', 'reserve', 'loue', 'vendu'])->default('brouillon');
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamp('published_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Index utilisés par la liste publique et les filtres
            $table->index(['status', 'published_at']);
            $table->index(['transaction', 'type']);
            $table->index('commune');
            $table->index('price');
            $table->index('is_featured');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
