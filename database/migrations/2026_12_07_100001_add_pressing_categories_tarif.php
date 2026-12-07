<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** Catégories de prestation d'un pressing (prix par type de travail). */
    private const DEFAUT = [
        ['nom' => 'Lavage', 'code' => 'lavage', 'position' => 1],
        ['nom' => 'Séchage', 'code' => 'sechage', 'position' => 2],
        ['nom' => 'Repassage', 'code' => 'repassage', 'position' => 3],
        ['nom' => 'Détachage', 'code' => 'detachage', 'position' => 4],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('pressing_categories_tarif')) {
            Schema::create('pressing_categories_tarif', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->string('nom', 50);
                $table->string('code', 30);
                $table->integer('position')->default(0);
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->unique(['institut_id', 'code']);
                $table->unique(['institut_id', 'nom']);
                $table->index(['institut_id', 'actif']);
            });
        }

        if (! Schema::hasTable('pressing_tarif_prix')) {
            Schema::create('pressing_tarif_prix', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('prestation_id');
                $table->uuid('categorie_tarif_id');
                $table->integer('prix')->default(0);
                $table->timestamps();

                $table->foreign('prestation_id')->references('id')->on('prestations')->cascadeOnDelete();
                $table->foreign('categorie_tarif_id')->references('id')->on('pressing_categories_tarif')->cascadeOnDelete();
                $table->unique(['prestation_id', 'categorie_tarif_id'], 'pressing_tarif_prix_unique');
            });
        }

        $this->creerCategoriesParDefaut();
    }

    /**
     * Reprise de l'existant : chaque pressing en activité reçoit les quatre
     * catégories historiques (les mêmes codes que les cases à cocher du dépôt).
     * Aucun prix n'est écrit : les tarifs gardent leur prix de base.
     */
    private function creerCategoriesParDefaut(): void
    {
        if (! Schema::hasTable('pressing_depots')) {
            return;
        }

        $instituts = DB::table('pressing_depots')
            ->select('institut_id')
            ->distinct()
            ->pluck('institut_id');

        foreach ($instituts as $institutId) {
            foreach (self::DEFAUT as $categorie) {
                $existe = DB::table('pressing_categories_tarif')
                    ->where('institut_id', $institutId)
                    ->where('code', $categorie['code'])
                    ->exists();

                if ($existe) {
                    continue;
                }

                DB::table('pressing_categories_tarif')->insert([
                    'id' => (string) Str::uuid(),
                    'institut_id' => $institutId,
                    'nom' => $categorie['nom'],
                    'code' => $categorie['code'],
                    'position' => $categorie['position'],
                    'actif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pressing_tarif_prix');
        Schema::dropIfExists('pressing_categories_tarif');
    }
};
