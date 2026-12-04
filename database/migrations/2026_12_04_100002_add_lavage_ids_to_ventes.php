<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ventes', 'lavage_passage_id')) {
            return;
        }

        Schema::table('ventes', function (Blueprint $table) {
            $table->uuid('lavage_passage_id')->nullable();
            $table->uuid('lavage_abonnement_id')->nullable();
            $table->index('lavage_passage_id');
            $table->index('lavage_abonnement_id');
            $table->foreign('lavage_passage_id')
                ->references('id')
                ->on('lavage_passages')
                ->nullOnDelete();
            $table->foreign('lavage_abonnement_id')
                ->references('id')
                ->on('lavage_abonnements')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ventes', 'lavage_passage_id')) {
            return;
        }

        Schema::table('ventes', function (Blueprint $table) {
            $table->dropForeign(['lavage_passage_id']);
            $table->dropForeign(['lavage_abonnement_id']);
            $table->dropIndex(['lavage_passage_id']);
            $table->dropIndex(['lavage_abonnement_id']);
            $table->dropColumn(['lavage_passage_id', 'lavage_abonnement_id']);
        });
    }
};
