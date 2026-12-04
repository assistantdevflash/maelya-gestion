<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('etablissement_types', 'module_metier')) {
            Schema::table('etablissement_types', function (Blueprint $table) {
                $table->string('module_metier', 50)->nullable();
            });
        }

        // Rattachement initial des types « pressing » existants. On n'écrase
        // jamais une association déjà configurée manuellement.
        DB::table('etablissement_types')
            ->whereIn('code', ['pressing', 'pressing_laverie', 'laverie'])
            ->whereNull('module_metier')
            ->update(['module_metier' => 'pressing']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('etablissement_types', 'module_metier')) {
            Schema::table('etablissement_types', function (Blueprint $table) {
                $table->dropColumn('module_metier');
            });
        }
    }
};
