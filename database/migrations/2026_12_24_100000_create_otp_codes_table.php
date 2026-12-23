<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Connexion sans mot de passe par code à usage unique (OTP).
 *  - otp_codes : codes HACHÉS (jamais en clair), 5 min, 5 tentatives, usage unique ; sert aussi de journal
 *    des envois (canal réellement utilisé, coût par jour / mois dans l'admin).
 *  - users.email devient facultatif (compte créé avec le seul numéro) ; users.has_password indique si
 *    l'utilisateur a choisi un mot de passe (comptes OTP : mot de passe aléatoire inutilisable).
 * Sûre en production : nouvelle table, colonne ajoutée avec valeur par défaut, e-mail rendu nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20);                     // +2250708123456
            $table->string('code_hash');
            $table->string('purpose', 20)->default('login'); // login | verify_phone
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // changement de numéro
            $table->string('channel', 10);                   // canal demandé : sms | whatsapp
            $table->string('sent_via', 10)->nullable();      // canal réellement utilisé (bascule WhatsApp → SMS)
            $table->string('driver', 10)->nullable();        // log | sms | whatsapp
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('error', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['phone', 'purpose', 'created_at']);
            $table->index('sent_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->boolean('has_password')->default(true)->after('password');
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_codes');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['has_password', 'phone_verified_at']);
        });

        // E-mail obligatoire à nouveau : une adresse technique pour les comptes créés sans e-mail
        DB::table('users')->whereNull('email')->orderBy('id')->each(function ($user) {
            DB::table('users')->where('id', $user->id)->update(['email' => 'tel-'.$user->id.'@sans-email.invalid']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->string('email')->nullable(false)->change());
    }
};
