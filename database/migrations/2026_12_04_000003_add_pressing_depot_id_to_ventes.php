<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ventes', 'pressing_depot_id')) {
            return;
        }

        Schema::table('ventes', function (Blueprint $table) {
            $table->uuid('pressing_depot_id')->nullable();
            $table->index('pressing_depot_id');
            $table->foreign('pressing_depot_id')
                ->references('id')
                ->on('pressing_depots')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ventes', 'pressing_depot_id')) {
            return;
        }

        Schema::table('ventes', function (Blueprint $table) {
            $table->dropForeign(['pressing_depot_id']);
            $table->dropIndex(['pressing_depot_id']);
            $table->dropColumn('pressing_depot_id');
        });
    }
};
