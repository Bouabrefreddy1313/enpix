<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Annonces déposées par les vendeurs + validation par l'admin.
 *
 * Sûre sur des données existantes :
 *  - "status" passe d'ENUM à VARCHAR(20) : les valeurs actuelles (brouillon, publie, reserve, loue, vendu)
 *    sont conservées telles quelles ; les nouvelles (en_attente, refuse, a_corriger) deviennent possibles ;
 *  - les nouvelles colonnes sont toutes nullables (ou avec une valeur par défaut) ;
 *  - les annonces existantes sont attribuées au premier administrateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('status', 20)->default('brouillon')->change();
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('published_at');
            $table->timestamp('validated_at')->nullable()->after('submitted_at');
            $table->foreignId('validated_by')->nullable()->after('validated_at')->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable()->after('validated_by');
            $table->text('admin_comment')->nullable()->after('rejection_reason');
            // Modifications proposées par le vendeur sur une annonce déjà publiée (en attente de validation)
            $table->json('pending_changes')->nullable()->after('admin_comment');
            // Signalements automatiques (coordonnées détectées dans le texte…) affichés à l'admin
            $table->json('flags')->nullable()->after('pending_changes');

            // File de validation (les plus anciennes d'abord) et espace vendeur
            $table->index(['status', 'submitted_at']);
            $table->index(['user_id', 'status']);
        });

        // Annonces existantes → premier administrateur (s'il existe)
        $adminId = DB::table('users')
            ->join('model_has_roles', function ($join) {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', 'App\\Models\\User');
            })
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'admin')
            ->orderBy('users.id')
            ->value('users.id');

        if ($adminId) {
            DB::table('properties')->whereNull('user_id')->update(['user_id' => $adminId]);
        }
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex(['status', 'submitted_at']);
            $table->dropIndex(['user_id', 'status']);
            $table->dropConstrainedForeignId('validated_by');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['submitted_at', 'validated_at', 'rejection_reason', 'admin_comment', 'pending_changes', 'flags']);
        });

        // Retour à l'ENUM d'origine : les annonces dans un nouveau statut redeviennent des brouillons
        DB::table('properties')->whereIn('status', ['en_attente', 'refuse', 'a_corriger'])->update(['status' => 'brouillon']);

        Schema::table('properties', function (Blueprint $table) {
            $table->enum('status', ['brouillon', 'publie', 'reserve', 'loue', 'vendu'])->default('brouillon')->change();
        });
    }
};
