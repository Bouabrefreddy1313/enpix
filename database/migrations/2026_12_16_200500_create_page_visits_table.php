<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_visits', function (Blueprint $table) {
            $table->id();
            $table->uuid('visitor_id');                 // cookie anonyme (1 an)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->string('url', 2048);
            $table->string('route_name', 150)->nullable();
            $table->string('referrer', 2048)->nullable();
            $table->enum('source', ['direct', 'facebook', 'whatsapp', 'google', 'instagram', 'autre'])->default('direct');
            $table->enum('device', ['mobile', 'tablette', 'desktop'])->default('mobile');
            $table->string('browser', 50)->nullable();
            $table->string('os', 50)->nullable();
            $table->char('ip_hash', 64)->nullable();    // sha256 — jamais d'IP en clair
            $table->boolean('is_pwa')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['property_id', 'created_at']);
            $table->index(['visitor_id', 'created_at']);
            $table->index(['source', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_visits');
    }
};
