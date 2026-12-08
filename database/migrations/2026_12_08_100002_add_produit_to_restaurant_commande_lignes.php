<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bar du restaurant : une ligne de commande peut désormais désigner un produit
 * du catalogue (vin, bière, soda…) et non plus seulement un plat du menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('restaurant_commande_lignes')
            || Schema::hasColumn('restaurant_commande_lignes', 'produit_id')) {
            return;
        }

        Schema::table('restaurant_commande_lignes', function (Blueprint $table) {
            $table->uuid('produit_id')->nullable()->after('prestation_id');
            $table->index('produit_id');
            $table->foreign('produit_id')
                ->references('id')
                ->on('produits')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('restaurant_commande_lignes', 'produit_id')) {
            return;
        }

        Schema::table('restaurant_commande_lignes', function (Blueprint $table) {
            $table->dropForeign(['produit_id']);
            $table->dropIndex(['produit_id']);
            $table->dropColumn('produit_id');
        });
    }
};
