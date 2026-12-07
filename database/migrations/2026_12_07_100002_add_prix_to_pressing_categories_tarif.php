<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prix unitaire par défaut d'un service (lavage, repassage, amidonnage…).
     * Il permet de composer le prix d'une pièce sans passer par le catalogue
     * de tarifs.
     */
    public function up(): void
    {
        if (! Schema::hasTable('pressing_categories_tarif')) {
            return;
        }

        if (Schema::hasColumn('pressing_categories_tarif', 'prix')) {
            return;
        }

        Schema::table('pressing_categories_tarif', function (Blueprint $table) {
            $table->integer('prix')->default(0)->after('code');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pressing_categories_tarif')) {
            return;
        }

        if (! Schema::hasColumn('pressing_categories_tarif', 'prix')) {
            return;
        }

        Schema::table('pressing_categories_tarif', function (Blueprint $table) {
            $table->dropColumn('prix');
        });
    }
};
