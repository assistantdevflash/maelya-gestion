<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une adresse d'image peut dépasser 255 caractères (CDN signé, paramètres de
 * redimensionnement…). `produits.photo` et `produit_images.chemin` doivent donc
 * accepter plus que le varchar par défaut, sinon l'enregistrement échoue en
 * production (MySQL strict) ou tronque silencieusement l'URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('produits') && Schema::hasColumn('produits', 'photo')) {
            Schema::table('produits', function (Blueprint $table) {
                $table->text('photo')->nullable()->change();
            });
        }

        if (Schema::hasTable('produit_images') && Schema::hasColumn('produit_images', 'chemin')) {
            Schema::table('produit_images', function (Blueprint $table) {
                $table->text('chemin')->change();
            });
        }
    }

    public function down(): void
    {
        // Retour au varchar : les URL trop longues sont tronquées par la base.
        if (Schema::hasTable('produits') && Schema::hasColumn('produits', 'photo')) {
            Schema::table('produits', function (Blueprint $table) {
                $table->string('photo', 255)->nullable()->change();
            });
        }

        if (Schema::hasTable('produit_images') && Schema::hasColumn('produit_images', 'chemin')) {
            Schema::table('produit_images', function (Blueprint $table) {
                $table->string('chemin')->change();
            });
        }
    }
};
