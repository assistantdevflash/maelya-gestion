<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\LavageCategorieVehicule;
use App\Models\LavageFormulePrix;
use App\Models\LavageVehicule;
use App\Support\FragmentPage;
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

        return $this->repondre($request, 'Catégorie de véhicule ajoutée.');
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

        return $this->repondre($request, 'Catégorie de véhicule renommée.', $categorieVehicule->id);
    }

    public function toggle(Request $request, LavageCategorieVehicule $categorieVehicule)
    {
        if ($categorieVehicule->actif) {
            $autres = LavageCategorieVehicule::query()
                ->where('id', '!=', $categorieVehicule->id)
                ->actif()
                ->count();

            if ($autres === 0) {
                return $this->refuser($request, 'Gardez au moins une catégorie active.');
            }
        }

        $categorieVehicule->update(['actif' => ! $categorieVehicule->actif]);

        return $this->repondre($request, $categorieVehicule->actif ? 'Catégorie activée.' : 'Catégorie désactivée.', $categorieVehicule->id);
    }

    /**
     * Suppression possible seulement si aucun véhicule ni prix ne l'utilise :
     * sinon l'historique des lavages perdrait sa grille de lecture.
     */
    public function destroy(Request $request, LavageCategorieVehicule $categorieVehicule)
    {
        $vehicules = LavageVehicule::withoutGlobalScopes()
            ->where('categorie_vehicule_id', $categorieVehicule->id)
            ->count();

        if ($vehicules > 0) {
            return $this->refuser($request, 'Cette catégorie est utilisée par '.$vehicules.' véhicule(s) : désactivez-la plutôt.');
        }

        $prix = LavageFormulePrix::query()
            ->where('categorie_vehicule_id', $categorieVehicule->id)
            ->count();

        if ($prix > 0) {
            return $this->refuser($request, 'Des formules ont un prix pour cette catégorie : retirez ces prix avant de la supprimer.');
        }

        $id = $categorieVehicule->id;
        $categorieVehicule->delete();

        return $this->repondre($request, 'Catégorie de véhicule supprimée.', $id);
    }

    /**
     * Crée les catégories standard manquantes (amorçage d'un nouvel
     * établissement).
     */
    public function creerParDefaut(Request $request)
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

        return $this->repondre(
            $request,
            $creees > 0
                ? $creees.' catégorie(s) de véhicule créée(s).'
                : 'Les catégories standard existent déjà.'
        );
    }

    /** Fragment de l'écran Formules (AJAX) ou redirection + flash. */
    private function repondre(Request $request, string $message, ?string $categorieId = null): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.lavage._formules',
            LavageFormuleController::donnees(),
            $message,
            $categorieId ? FragmentPage::cible('categorie-vehicule', $categorieId) : null
        ));
    }

    /** Refus métier : 422 en JSON (message dans le bandeau), redirection sinon. */
    private function refuser(Request $request, string $message): \Symfony\Component\HttpFoundation\Response
    {
        return $request->expectsJson()
            ? FragmentPage::refus($message)
            : back()->with('error', $message);
    }
}
