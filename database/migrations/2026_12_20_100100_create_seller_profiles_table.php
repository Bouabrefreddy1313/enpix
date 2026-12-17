<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profil des vendeurs (particuliers ou agences). Ces informations ne sont JAMAIS montrées aux clients.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('particulier'); // particulier | agence
            $table->string('agency_name', 150)->nullable();
            $table->string('commune', 100)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->boolean('is_verified')->default(false);
            $table->text('notes_admin')->nullable(); // notes privées de l'admin
            $table->timestamp('suspended_at')->nullable(); // annonces masquées, publication bloquée
            $table->timestamps();

            $table->index('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_profiles');
    }
};
