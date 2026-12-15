<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visuel d'un plat sur la carte en ligne (§3.11 de
 * docs/MODULE-METIER-RESTAURANT.md).
 *
 * `photo` contient un chemin du disque public (`plats/xxx.jpg`) ou une adresse
 * distante (`https://…`), exactement comme `produits.photo`. Colonne nullable :
 * un plat sans visuel reste affiché avec un pictogramme de remplacement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prestations') || Schema::hasColumn('prestations', 'photo')) {
            return;
        }

        Schema::table('prestations', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('prestations', 'photo')) {
            return;
        }

        Schema::table('prestations', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
};
