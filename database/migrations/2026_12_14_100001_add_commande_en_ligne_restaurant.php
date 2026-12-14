<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vente en ligne des plats du restaurant (§3.11 de
 * docs/MODULE-METIER-RESTAURANT.md).
 *
 * Un plat (prestation) peut être publié sur la boutique avec un prix propre ;
 * une commande boutique peut contenir des plats ; la commande restaurant porte
 * le lien vers la commande boutique dont elle est le miroir. Toutes les colonnes
 * sont nullables ou optionnelles : sans réglage, rien ne change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prestations')) {
            Schema::table('prestations', function (Blueprint $table) {
                if (! Schema::hasColumn('prestations', 'visible_boutique')) {
                    $table->boolean('visible_boutique')->default(false)->after('actif');
                }

                if (! Schema::hasColumn('prestations', 'prix_boutique')) {
                    $table->integer('prix_boutique')->nullable()->after('prix');
                }
            });
        }

        if (Schema::hasTable('commande_items') && ! Schema::hasColumn('commande_items', 'prestation_id')) {
            Schema::table('commande_items', function (Blueprint $table) {
                $table->uuid('prestation_id')->nullable()->after('produit_id');
                $table->index('prestation_id');
                $table->foreign('prestation_id')
                    ->references('id')
                    ->on('prestations')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('restaurant_commandes') && ! Schema::hasColumn('restaurant_commandes', 'commande_id')) {
            Schema::table('restaurant_commandes', function (Blueprint $table) {
                $table->uuid('commande_id')->nullable()->after('table_id');
                $table->unique('commande_id');
                $table->foreign('commande_id')
                    ->references('id')
                    ->on('commandes')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('restaurant_commandes', 'commande_id')) {
            Schema::table('restaurant_commandes', function (Blueprint $table) {
                $table->dropForeign(['commande_id']);
                $table->dropUnique(['commande_id']);
                $table->dropColumn('commande_id');
            });
        }

        if (Schema::hasColumn('commande_items', 'prestation_id')) {
            Schema::table('commande_items', function (Blueprint $table) {
                $table->dropForeign(['prestation_id']);
                $table->dropIndex(['prestation_id']);
                $table->dropColumn('prestation_id');
            });
        }

        if (Schema::hasTable('prestations')) {
            Schema::table('prestations', function (Blueprint $table) {
                if (Schema::hasColumn('prestations', 'prix_boutique')) {
                    $table->dropColumn('prix_boutique');
                }

                if (Schema::hasColumn('prestations', 'visible_boutique')) {
                    $table->dropColumn('visible_boutique');
                }
            });
        }
    }
};
