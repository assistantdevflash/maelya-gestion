<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Catégories de véhicule (configurables par établissement) et grille de
     * prix par formule : une formule n'a plus un prix unique mais un prix par
     * catégorie de véhicule.
     */
    public function up(): void
    {
        if (! Schema::hasTable('lavage_categories_vehicules')) {
            Schema::create('lavage_categories_vehicules', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('institut_id');
                $table->string('nom', 50);
                $table->integer('position')->default(0);
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('institut_id')->references('id')->on('instituts')->cascadeOnDelete();
                $table->unique(['institut_id', 'nom']);
                $table->index(['institut_id', 'actif']);
            });
        }

        if (! Schema::hasTable('lavage_formule_prix')) {
            Schema::create('lavage_formule_prix', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('prestation_id');
                $table->uuid('categorie_vehicule_id');
                $table->integer('prix')->default(0);
                $table->timestamps();

                $table->foreign('prestation_id')->references('id')->on('prestations')->cascadeOnDelete();
                $table->foreign('categorie_vehicule_id')->references('id')->on('lavage_categories_vehicules')->cascadeOnDelete();
                $table->unique(['prestation_id', 'categorie_vehicule_id'], 'lavage_formule_prix_unique');
            });
        }

        if (! Schema::hasColumn('lavage_vehicules', 'categorie_vehicule_id')) {
            Schema::table('lavage_vehicules', function (Blueprint $table) {
                $table->uuid('categorie_vehicule_id')->nullable();
                $table->index('categorie_vehicule_id');
                $table->foreign('categorie_vehicule_id')
                    ->references('id')
                    ->on('lavage_categories_vehicules')
                    ->nullOnDelete();
            });
        }

        $this->creerCategoriesParDefaut();
    }

    /**
     * Reprise de l'existant : les catégories standard sont créées pour chaque
     * établissement qui possède déjà des véhicules, et chaque véhicule est
     * rattaché d'après son ancien `type_vehicule`. Aucun prix n'est écrit :
     * les formules continuent d'utiliser leur prix de base (comportement
     * précédent).
     */
    private function creerCategoriesParDefaut(): void
    {
        if (! Schema::hasTable('lavage_vehicules') || ! Schema::hasTable('lavage_categories_vehicules')) {
            return;
        }

        $parDefaut = [
            ['nom' => 'Berline', 'position' => 1, 'types' => ['berline']],
            ['nom' => 'Citadine', 'position' => 2, 'types' => ['citadine']],
            ['nom' => 'SUV/4x4', 'position' => 3, 'types' => ['suv']],
            ['nom' => 'Pick-up', 'position' => 4, 'types' => []],
            ['nom' => 'Fourgonnette', 'position' => 5, 'types' => []],
            ['nom' => 'Fourgon', 'position' => 6, 'types' => ['utilitaire']],
            ['nom' => 'Minibus', 'position' => 7, 'types' => []],
            ['nom' => 'Minicar', 'position' => 8, 'types' => []],
            ['nom' => 'Moto', 'position' => 9, 'types' => ['moto']],
            ['nom' => 'Scooter', 'position' => 10, 'types' => []],
            ['nom' => 'Tricycle motorisé', 'position' => 11, 'types' => []],
        ];

        $instituts = DB::table('lavage_vehicules')
            ->select('institut_id')
            ->distinct()
            ->pluck('institut_id');

        foreach ($instituts as $institutId) {
            $ids = [];

            foreach ($parDefaut as $categorie) {
                $existant = DB::table('lavage_categories_vehicules')
                    ->where('institut_id', $institutId)
                    ->where('nom', $categorie['nom'])
                    ->value('id');

                if ($existant) {
                    $ids[$categorie['nom']] = $existant;

                    continue;
                }

                $id = (string) Str::uuid();

                DB::table('lavage_categories_vehicules')->insert([
                    'id' => $id,
                    'institut_id' => $institutId,
                    'nom' => $categorie['nom'],
                    'position' => $categorie['position'],
                    'actif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $ids[$categorie['nom']] = $id;
            }

            foreach ($parDefaut as $categorie) {
                if (empty($ids[$categorie['nom']])) {
                    continue;
                }

                DB::table('lavage_vehicules')
                    ->where('institut_id', $institutId)
                    ->whereIn('type_vehicule', $categorie['types'])
                    ->whereNull('categorie_vehicule_id')
                    ->update(['categorie_vehicule_id' => $ids[$categorie['nom']]]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lavage_vehicules', 'categorie_vehicule_id')) {
            Schema::table('lavage_vehicules', function (Blueprint $table) {
                $table->dropForeign(['categorie_vehicule_id']);
                $table->dropIndex(['categorie_vehicule_id']);
                $table->dropColumn('categorie_vehicule_id');
            });
        }

        Schema::dropIfExists('lavage_formule_prix');
        Schema::dropIfExists('lavage_categories_vehicules');
    }
};
