<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instituts', function (Blueprint $table) {
            if (! Schema::hasColumn('instituts', 'boutique_seuil_livraison_gratuite')) {
                // Vide = pas de seuil : les frais suivent la zone ou le tarif fixe.
                $table->decimal('boutique_seuil_livraison_gratuite', 10, 0)->nullable()->after('boutique_frais_livraison');
            }
        });
    }

    public function down(): void
    {
        Schema::table('instituts', function (Blueprint $table) {
            if (Schema::hasColumn('instituts', 'boutique_seuil_livraison_gratuite')) {
                $table->dropColumn('boutique_seuil_livraison_gratuite');
            }
        });
    }
};
