<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commandes', function (Blueprint $table) {
            if (! Schema::hasColumn('commandes', 'code_reduction_id')) {
                $table->uuid('code_reduction_id')->nullable()->after('mode_reception');
            }
            if (! Schema::hasColumn('commandes', 'code_promo')) {
                $table->string('code_promo', 50)->nullable()->after('code_reduction_id');
            }
            if (! Schema::hasColumn('commandes', 'remise')) {
                $table->decimal('remise', 10, 2)->default(0)->after('code_promo');
            }
        });

        Schema::table('code_reduction_utilisations', function (Blueprint $table) {
            if (! Schema::hasColumn('code_reduction_utilisations', 'commande_id')) {
                $table->uuid('commande_id')->nullable()->after('vente_id');
                $table->index('commande_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('code_reduction_utilisations', function (Blueprint $table) {
            if (Schema::hasColumn('code_reduction_utilisations', 'commande_id')) {
                $table->dropIndex(['commande_id']);
                $table->dropColumn('commande_id');
            }
        });

        Schema::table('commandes', function (Blueprint $table) {
            $table->dropColumn(['code_reduction_id', 'code_promo', 'remise']);
        });
    }
};
