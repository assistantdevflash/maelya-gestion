<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un produit peut être vendu en boutique sans être proposé au bar du
 * restaurant (et inversement). Le réglage est indépendant de `actif` :
 * un produit reste au catalogue et dans le stock, il n'est simplement plus
 * proposé à la prise de commande.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('produits') || Schema::hasColumn('produits', 'visible_restaurant')) {
            return;
        }

        Schema::table('produits', function (Blueprint $table) {
            $table->boolean('visible_restaurant')->default(true)->after('visible_boutique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('produits', 'visible_restaurant')) {
            return;
        }

        Schema::table('produits', function (Blueprint $table) {
            $table->dropColumn('visible_restaurant');
        });
    }
};
