<?php

use App\Support\PaysAfriqueOuest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Renseigne `instituts.pays` pour les établissements créés avant l'ajout
     * du champ : pays déduit du préfixe international du téléphone
     * (+225, +221, 00229…), sinon « Côte d'Ivoire » par défaut.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('instituts', 'pays')) {
            return;
        }

        $indicatifVersPays = [];
        foreach (PaysAfriqueOuest::PAYS as $pays => $indicatif) {
            if ($indicatif !== '') {
                $indicatifVersPays[$indicatif] = $pays;
            }
        }

        $idsParPays = [];
        DB::table('instituts')
            ->whereNull('pays')
            ->orderBy('id')
            ->select('id', 'telephone')
            ->chunk(500, function ($instituts) use (&$idsParPays, $indicatifVersPays) {
                foreach ($instituts as $institut) {
                    $pays = $this->deduirePays($institut->telephone, $indicatifVersPays);
                    $idsParPays[$pays][] = $institut->id;
                }
            });

        foreach ($idsParPays as $pays => $ids) {
            foreach (array_chunk($ids, 500) as $lot) {
                DB::table('instituts')->whereIn('id', $lot)->update(['pays' => $pays]);
            }
        }
    }

    public function down(): void
    {
        // Reprise de données : aucune valeur ne peut être distinguée d'une
        // saisie réelle, on ne revient pas en arrière.
    }

    private function deduirePays(?string $telephone, array $indicatifVersPays): string
    {
        $nettoye = preg_replace('/[\s.()-]/', '', (string) $telephone) ?? '';

        if (str_starts_with($nettoye, '00')) {
            $nettoye = '+'.substr($nettoye, 2);
        }

        if (preg_match('/^\+(\d{1,4})/', $nettoye, $m)) {
            $debut = '+'.$m[1];
            foreach ($indicatifVersPays as $indicatif => $pays) {
                if (str_starts_with($debut, $indicatif)) {
                    return $pays;
                }
            }
        }

        return PaysAfriqueOuest::PAYS_DEFAUT;
    }
};
