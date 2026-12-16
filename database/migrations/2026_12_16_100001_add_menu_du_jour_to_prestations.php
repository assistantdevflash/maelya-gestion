<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plateau « menu du jour » (§3.13 de docs/MODULE-METIER-RESTAURANT.md).
 *
 * Un plat marqué `menu_du_jour = true` apparaît en tête de la fiche de menu
 * publique, avant le reste de la carte. Colonne booléenne par défaut : aucun
 * plat n'est au menu du jour tant que le restaurant n'a rien coché.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prestations') || Schema::hasColumn('prestations', 'menu_du_jour')) {
            return;
        }

        Schema::table('prestations', function (Blueprint $table) {
            $table->boolean('menu_du_jour')->default(false)->after('visible_boutique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('prestations', 'menu_du_jour')) {
            return;
        }

        Schema::table('prestations', function (Blueprint $table) {
            $table->dropColumn('menu_du_jour');
        });
    }
};
