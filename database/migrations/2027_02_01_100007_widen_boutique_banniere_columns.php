<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une adresse d'image (ou un lien) collée par le gérant dépasse vite les
 * 120 caractères prévus à la création (URL de CDN, paramètres de
 * redimensionnement…). En production (MySQL strict), l'enregistrement de la
 * bannière échouait avec « Data too long for column 'boutique_banniere_image' ».
 *
 * On repasse ces deux colonnes en `text`, comme `produits.photo`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('instituts') && Schema::hasColumn('instituts', 'boutique_banniere_image')) {
            Schema::table('instituts', function (Blueprint $table) {
                $table->text('boutique_banniere_image')->nullable()->change();
            });
        }

        if (Schema::hasTable('instituts') && Schema::hasColumn('instituts', 'boutique_banniere_lien')) {
            Schema::table('instituts', function (Blueprint $table) {
                $table->text('boutique_banniere_lien')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Retour au varchar : les URL trop longues sont tronquées par la base.
        if (Schema::hasTable('instituts') && Schema::hasColumn('instituts', 'boutique_banniere_image')) {
            Schema::table('instituts', function (Blueprint $table) {
                $table->string('boutique_banniere_image', 120)->nullable()->change();
            });
        }

        if (Schema::hasTable('instituts') && Schema::hasColumn('instituts', 'boutique_banniere_lien')) {
            Schema::table('instituts', function (Blueprint $table) {
                $table->string('boutique_banniere_lien', 120)->nullable()->change();
            });
        }
    }
};
