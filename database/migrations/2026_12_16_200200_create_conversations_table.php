<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // le client
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('admin_unread_count')->default(0);
            $table->unsignedInteger('client_unread_count')->default(0);
            $table->enum('status', ['ouverte', 'fermee'])->default('ouverte');
            $table->timestamps();

            // Un client = une seule conversation par bien
            $table->unique(['property_id', 'user_id']);
            // Boîte de réception admin : tri par dernier message
            $table->index(['status', 'last_message_at']);
            $table->index(['user_id', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
