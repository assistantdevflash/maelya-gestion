<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pressing_depot_lignes', 'quantite_retiree')) {
            Schema::table('pressing_depot_lignes', function (Blueprint $table) {
                $table->integer('quantite_retiree')->default(0);
            });
        }

        if (! Schema::hasTable('pressing_depot_retraits')) {
            Schema::create('pressing_depot_retraits', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('depot_id');
                $table->uuid('user_id')->nullable();
                $table->json('lignes');
                $table->text('commentaire')->nullable();
                $table->timestamps();

                $table->foreign('depot_id')->references('id')->on('pressing_depots')->cascadeOnDelete();
                $table->index('depot_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pressing_depot_retraits');

        if (Schema::hasColumn('pressing_depot_lignes', 'quantite_retiree')) {
            Schema::table('pressing_depot_lignes', function (Blueprint $table) {
                $table->dropColumn('quantite_retiree');
            });
        }
    }
};
