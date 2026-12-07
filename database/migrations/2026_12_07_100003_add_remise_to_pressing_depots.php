<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remise appliquée à un dépôt pressing via un code de réduction ou un
     * avoir client. `montant_total` reste le net à payer (brut − remise).
     */
    public function up(): void
    {
        if (! Schema::hasTable('pressing_depots')) {
            return;
        }

        Schema::table('pressing_depots', function (Blueprint $table) {
            if (! Schema::hasColumn('pressing_depots', 'remise')) {
                $table->integer('remise')->default(0)->after('montant_paye');
            }

            if (! Schema::hasColumn('pressing_depots', 'code_reduction_id')) {
                $table->uuid('code_reduction_id')->nullable()->after('remise');
                $table->index('code_reduction_id');
            }
        });

        // Rattache l'utilisation du code au dépôt : la vente n'existe qu'à
        // l'encaissement, et l'annulation doit pouvoir libérer le code.
        if (Schema::hasTable('code_reduction_utilisations')
            && ! Schema::hasColumn('code_reduction_utilisations', 'pressing_depot_id')) {
            Schema::table('code_reduction_utilisations', function (Blueprint $table) {
                $table->uuid('pressing_depot_id')->nullable()->after('vente_id');
                $table->index('pressing_depot_id');
            });
        }

        if (Schema::hasTable('codes_reduction') && Schema::hasColumn('pressing_depots', 'code_reduction_id')) {
            Schema::table('pressing_depots', function (Blueprint $table) {
                $table->foreign('code_reduction_id')
                    ->references('id')->on('codes_reduction')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('code_reduction_utilisations')
            && Schema::hasColumn('code_reduction_utilisations', 'pressing_depot_id')) {
            Schema::table('code_reduction_utilisations', function (Blueprint $table) {
                $table->dropColumn('pressing_depot_id');
            });
        }

        if (! Schema::hasTable('pressing_depots')) {
            return;
        }

        Schema::table('pressing_depots', function (Blueprint $table) {
            if (Schema::hasColumn('pressing_depots', 'code_reduction_id')) {
                $table->dropForeign(['code_reduction_id']);
                $table->dropColumn('code_reduction_id');
            }

            if (Schema::hasColumn('pressing_depots', 'remise')) {
                $table->dropColumn('remise');
            }
        });
    }
};
