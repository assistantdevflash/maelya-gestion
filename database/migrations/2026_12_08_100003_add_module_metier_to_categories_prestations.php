<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cadrage du catalogue par module métier.
 *
 * Un établissement peut exercer plusieurs activités : ses catégories de
 * prestation mélangent alors salon, pressing et restaurant. La colonne
 * `module_metier` désigne les sections qui appartiennent à un module ; NULL
 * signifie « section générique » (utilisée par la caisse).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('categories_prestations')
            || Schema::hasColumn('categories_prestations', 'module_metier')) {
            return;
        }

        Schema::table('categories_prestations', function (Blueprint $table) {
            $table->string('module_metier', 30)->nullable()->after('nom');
            $table->index('module_metier');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('categories_prestations', 'module_metier')) {
            return;
        }

        Schema::table('categories_prestations', function (Blueprint $table) {
            $table->dropIndex(['module_metier']);
            $table->dropColumn('module_metier');
        });
    }
};
