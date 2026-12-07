<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Liste de référence des catégories de véhicule d'une laverie.
     * (Berline, Citadine, SUV/4x4, Pick-up, Fourgonnette, Fourgon, Minibus,
     * Minicar, Moto, Scooter, Tricycle motorisé.)
     */
    private const DEFAUT = [
        'Berline',
        'Citadine',
        'SUV/4x4',
        'Pick-up',
        'Fourgonnette',
        'Fourgon',
        'Minibus',
        'Minicar',
        'Moto',
        'Scooter',
        'Tricycle motorisé',
    ];

    /** Ancien libellé → nouveau libellé. */
    private const RENOMMAGES = [
        'Petit véhicule' => 'Citadine',
        '4x4 / SUV' => 'SUV/4x4',
        'Utilitaire' => 'Fourgon',
        'Moto / Tricycle' => 'Moto',
    ];

    /**
     * Reprise des installations existantes : les catégories créées par la
     * migration précédente sont renommées (les véhicules et les prix suivent),
     * puis les catégories manquantes de la nouvelle liste sont ajoutées.
     */
    public function up(): void
    {
        if (! Schema::hasTable('lavage_categories_vehicules')) {
            return;
        }

        $instituts = DB::table('lavage_categories_vehicules')
            ->select('institut_id')
            ->distinct()
            ->pluck('institut_id');

        foreach ($instituts as $institutId) {
            $this->renommer($institutId);
            $this->completer($institutId);
        }
    }

    private function renommer(string $institutId): void
    {
        foreach (self::RENOMMAGES as $ancien => $nouveau) {
            $ancienneId = DB::table('lavage_categories_vehicules')
                ->where('institut_id', $institutId)
                ->where('nom', $ancien)
                ->whereNull('deleted_at')
                ->value('id');

            if (! $ancienneId) {
                continue;
            }

            $cibleExiste = DB::table('lavage_categories_vehicules')
                ->where('institut_id', $institutId)
                ->where('nom', $nouveau)
                ->whereNull('deleted_at')
                ->exists();

            if ($cibleExiste) {
                // La nouvelle catégorie est déjà là : on archive l'ancienne si
                // rien ne l'utilise, sinon on la laisse pour ne rien perdre.
                if (! $this->estUtilisee($ancienneId)) {
                    DB::table('lavage_categories_vehicules')
                        ->where('id', $ancienneId)
                        ->update(['deleted_at' => now(), 'updated_at' => now()]);
                }

                continue;
            }

            DB::table('lavage_categories_vehicules')
                ->where('id', $ancienneId)
                ->update([
                    'nom' => $nouveau,
                    'position' => array_search($nouveau, self::DEFAUT, true) + 1,
                    'updated_at' => now(),
                ]);
        }
    }

    private function completer(string $institutId): void
    {
        $existantes = DB::table('lavage_categories_vehicules')
            ->where('institut_id', $institutId)
            ->whereNull('deleted_at')
            ->pluck('nom')
            ->all();

        foreach (self::DEFAUT as $index => $nom) {
            if (in_array($nom, $existantes, true)) {
                continue;
            }

            DB::table('lavage_categories_vehicules')->insert([
                'id' => (string) Str::uuid(),
                'institut_id' => $institutId,
                'nom' => $nom,
                'position' => $index + 1,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function estUtilisee(string $categorieId): bool
    {
        $vehicules = Schema::hasTable('lavage_vehicules')
            ? DB::table('lavage_vehicules')->where('categorie_vehicule_id', $categorieId)->exists()
            : false;

        $prix = Schema::hasTable('lavage_formule_prix')
            ? DB::table('lavage_formule_prix')->where('categorie_vehicule_id', $categorieId)->exists()
            : false;

        return $vehicules || $prix;
    }

    public function down(): void
    {
        // Migration de données : aucun retour arrière automatique (les
        // renommages ne sont pas réversibles sans risque de collision).
    }
};
