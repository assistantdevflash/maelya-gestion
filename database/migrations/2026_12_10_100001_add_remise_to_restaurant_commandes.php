<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remise appliquée à une commande de restaurant via un code de réduction
     * ou un avoir client. `montant_total` reste le net à payer
     * (brut − remise), comme pour un dépôt pressing.
     */
    public function up(): void
    {
        if (! Schema::hasTable('restaurant_commandes')) {
            return;
        }

        Schema::table('restaurant_commandes', function (Blueprint $table) {
            if (! Schema::hasColumn('restaurant_commandes', 'remise')) {
                $table->integer('remise')->default(0)->after('montant_paye');
            }

            if (! Schema::hasColumn('restaurant_commandes', 'code_reduction_id')) {
                $table->uuid('code_reduction_id')->nullable()->after('remise');
                $table->index('code_reduction_id');
            }
        });

        // Rattache l'utilisation du code à la commande : la vente n'existe
        // qu'à l'encaissement, et l'annulation doit pouvoir libérer le code.
        if (Schema::hasTable('code_reduction_utilisations')
            && ! Schema::hasColumn('code_reduction_utilisations', 'restaurant_commande_id')) {
            Schema::table('code_reduction_utilisations', function (Blueprint $table) {
                $table->uuid('restaurant_commande_id')->nullable()->after('pressing_depot_id');
                $table->index('restaurant_commande_id');
            });
        }

        if (Schema::hasTable('codes_reduction') && Schema::hasColumn('restaurant_commandes', 'code_reduction_id')) {
            Schema::table('restaurant_commandes', function (Blueprint $table) {
                $table->foreign('code_reduction_id')
                    ->references('id')->on('codes_reduction')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('code_reduction_utilisations')
            && Schema::hasColumn('code_reduction_utilisations', 'restaurant_commande_id')) {
            Schema::table('code_reduction_utilisations', function (Blueprint $table) {
                $table->dropColumn('restaurant_commande_id');
            });
        }

        if (! Schema::hasTable('restaurant_commandes')) {
            return;
        }

        Schema::table('restaurant_commandes', function (Blueprint $table) {
            if (Schema::hasColumn('restaurant_commandes', 'code_reduction_id')) {
                $table->dropForeign(['code_reduction_id']);
                $table->dropColumn('code_reduction_id');
            }

            if (Schema::hasColumn('restaurant_commandes', 'remise')) {
                $table->dropColumn('remise');
            }
        });
    }
};
