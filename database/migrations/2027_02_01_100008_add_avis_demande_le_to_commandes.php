<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date d'envoi de la demande d'avis produit. Sert de garde : l'e-mail
 * « notez votre achat » ne part qu'une fois par commande livrée.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commandes') && ! Schema::hasColumn('commandes', 'avis_demande_le')) {
            Schema::table('commandes', function (Blueprint $table) {
                $table->timestamp('avis_demande_le')->nullable()->after('livree_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commandes') && Schema::hasColumn('commandes', 'avis_demande_le')) {
            Schema::table('commandes', function (Blueprint $table) {
                $table->dropColumn('avis_demande_le');
            });
        }
    }
};
