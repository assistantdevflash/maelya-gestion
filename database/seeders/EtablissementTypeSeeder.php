<?php

namespace Database\Seeders;

use App\Models\EtablissementType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class EtablissementTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $types = [
            ['code' => 'salon_coiffure', 'libelle' => 'Salon de coiffure', 'position' => 1],
            ['code' => 'barbier', 'libelle' => 'Barbier', 'position' => 2],
            ['code' => 'institut_beaute', 'libelle' => 'Institut de beauté', 'position' => 3],
            ['code' => 'centre_esthetique', 'libelle' => 'Centre esthétique', 'position' => 4],
            ['code' => 'boutique_mode', 'libelle' => 'Boutique de mode', 'position' => 5],
            ['code' => 'auto_ecole', 'libelle' => 'Auto-école', 'position' => 6],
            ['code' => 'cabinet_medical', 'libelle' => 'Cabinet médical & paramédical', 'position' => 7],
            ['code' => 'atelier_technique', 'libelle' => 'Atelier & Service technique', 'position' => 8],
            ['code' => 'centre_formation', 'libelle' => 'Centre de formation', 'position' => 9],
            ['code' => 'imprimerie', 'libelle' => 'Imprimerie', 'position' => 10],
            ['code' => 'lavage_auto', 'libelle' => 'Lavage auto', 'position' => 11],
            ['code' => 'pressing', 'libelle' => 'Pressing / Laverie', 'position' => 12],
            ['code' => 'business_center', 'libelle' => 'Business center', 'position' => 13],
            ['code' => 'depot_gaz', 'libelle' => 'Dépôt de gaz', 'position' => 14],
            ['code' => 'commerce', 'libelle' => 'Commerce / Alimentation', 'position' => 15],
            ['code' => 'evenementiel', 'libelle' => 'Évènementiel', 'position' => 16],
            ['code' => 'informatique_telephonie', 'libelle' => 'Informatique / Téléphonie', 'position' => 17],
            ['code' => 'salle_de_sport', 'libelle' => 'Salle de sport', 'position' => 18],
            ['code' => 'autre', 'libelle' => 'Autre', 'position' => 99],
        ];

        foreach ($types as $type) {
            $attributs = $type;

            // Sur une installation neuve, les migrations passent avant le
            // seeder : le rattachement automatique de la migration ne trouve
            // donc encore aucune ligne. On le refait ici.
            if (Schema::hasColumn('etablissement_types', 'module_metier')) {
                if (($type['code'] ?? null) === 'pressing') {
                    $attributs['module_metier'] = 'pressing';
                }

                if (($type['code'] ?? null) === 'lavage_auto') {
                    $attributs['module_metier'] = 'lavage_auto';
                }

                if (($type['code'] ?? null) === 'salle_de_sport') {
                    $attributs['module_metier'] = 'salle_de_sport';
                }
            }

            EtablissementType::updateOrCreate(
                ['code' => $type['code']],
                array_merge($attributs, ['actif' => true])
            );
        }
    }
}
