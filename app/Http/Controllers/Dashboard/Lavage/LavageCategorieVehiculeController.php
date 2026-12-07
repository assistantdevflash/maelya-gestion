<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\LavageCategorieVehicule;
use App\Models\LavageFormulePrix;
use App\Models\LavageVehicule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Catégories de véhicule de la laverie (petit véhicule, 4x4, tricycle…).
 * Elles portent la variation de prix des formules ; leur gestion est intégrée
 * à l'écran Formules.
 */
class LavageCategorieVehiculeController extends Controller
{
    public function store(Request $request)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('lavage_categories_vehicules', 'nom')
                    ->where('institut_id', $institutId)
                    ->whereNull('deleted_at'),
            ],
        ], [
            'nom.unique' => 'Cette catégorie de véhicule existe déjà.',
        ]);

        $position = (int) LavageCategorieVehicule::query()->max('position') + 1;

        LavageCategorieVehicule::create([
            'nom' => $data['nom'],
            'position' => $position,
            'actif' => true,
        ]);

        return back()->with('success', 'Catégorie de véhicule ajoutée.');
    }

    public function update(Request $request, LavageCategorieVehicule $categorieVehicule)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $request->validate([
            'nom' => [
                'required', 'string', 'max:50',
                Rule::unique('lavage_categories_vehicules', 'nom')
                    ->where('institut_id', $institutId)
                    ->whereNull('deleted_at')
                    ->ignore($categorieVehicule->id),
            ],
        ], [
            'nom.unique' => 'Cette catégorie de véhicule existe déjà.',
        ]);

        $categorieVehicule->update(['nom' => $data['nom']]);

        return back()->with('success', 'Catégorie de véhicule renommée.');
    }

    public function toggle(LavageCategorieVehicule $categorieVehicule)
    {
        if ($categorieVehicule->actif) {
            $autres = LavageCategorieVehicule::query()
                ->where('id', '!=', $categorieVehicule->id)
                ->actif()
                ->count();

            if ($autres === 0) {
                return back()->with('error', 'Gardez au moins une catégorie active.');
            }
        }

        $categorieVehicule->update(['actif' => ! $categorieVehicule->actif]);

        return back()->with('success', $categorieVehicule->actif ? 'Catégorie activée.' : 'Catégorie désactivée.');
    }

    /**
     * Suppression possible seulement si aucun véhicule ni prix ne l'utilise :
     * sinon l'historique des lavages perdrait sa grille de lecture.
     */
    public function destroy(LavageCategorieVehicule $categorieVehicule)
    {
        $vehicules = LavageVehicule::withoutGlobalScopes()
            ->where('categorie_vehicule_id', $categorieVehicule->id)
            ->count();

        if ($vehicules > 0) {
            return back()->with('error', 'Cette catégorie est utilisée par '.$vehicules.' véhicule(s) : désactivez-la plutôt.');
        }

        $prix = LavageFormulePrix::query()
            ->where('categorie_vehicule_id', $categorieVehicule->id)
            ->count();

        if ($prix > 0) {
            return back()->with('error', 'Des formules ont un prix pour cette catégorie : retirez ces prix avant de la supprimer.');
        }

        $categorieVehicule->delete();

        return back()->with('success', 'Catégorie de véhicule supprimée.');
    }

    /**
     * Crée les catégories standard manquantes (amorçage d'un nouvel
     * établissement).
     */
    public function creerParDefaut()
    {
        $existantes = LavageCategorieVehicule::query()->pluck('nom')->all();
        $creees = 0;

        foreach (LavageCategorieVehicule::DEFAUT as $categorie) {
            if (in_array($categorie['nom'], $existantes, true)) {
                continue;
            }

            LavageCategorieVehicule::create([
                'nom' => $categorie['nom'],
                'position' => $categorie['position'],
                'actif' => true,
            ]);

            $creees++;
        }

        return back()->with(
            'success',
            $creees > 0
                ? $creees.' catégorie(s) de véhicule créée(s).'
                : 'Les catégories standard existent déjà.'
        );
    }
}
