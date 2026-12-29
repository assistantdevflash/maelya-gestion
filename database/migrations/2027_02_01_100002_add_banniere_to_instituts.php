<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instituts', function (Blueprint $table) {
            foreach (['boutique_banniere_titre', 'boutique_banniere_texte', 'boutique_banniere_image', 'boutique_banniere_lien'] as $colonne) {
                if (! Schema::hasColumn('instituts', $colonne)) {
                    $table->string($colonne, $colonne === 'boutique_banniere_texte' ? 255 : 120)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('instituts', function (Blueprint $table) {
            $table->dropColumn([
                'boutique_banniere_titre', 'boutique_banniere_texte',
                'boutique_banniere_image', 'boutique_banniere_lien',
            ]);
        });
    }
};
