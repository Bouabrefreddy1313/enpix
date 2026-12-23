<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offre EnPix (logements gérés par l'agence) : frais d'agence réduits et visites à petit prix.
 * Sûre en production : colonnes ajoutées avec une valeur par défaut (aucune annonce n'a l'offre au départ).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->boolean('offre_frais_reduits')->default(false)->after('agency_fee');
            $table->boolean('offre_visite_reduite')->default(false)->after('offre_frais_reduits');
            // Économie sur les frais d'agence calculée à l'enregistrement (figée quand le logement est loué)
            $table->unsignedInteger('offre_economie')->nullable()->after('offre_visite_reduite');
            $table->index(['offre_frais_reduits', 'offre_visite_reduite']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            // Demande de visite (bouton « Programmer une visite » de la fiche)
            $table->timestamp('visit_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn('visit_requested_at'));

        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex(['offre_frais_reduits', 'offre_visite_reduite']);
            $table->dropColumn(['offre_frais_reduits', 'offre_visite_reduite', 'offre_economie']);
        });
    }
};
