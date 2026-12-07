<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\LavageCategorieVehicule;
use App\Models\LavageFormulePrix;
use App\Models\Prestation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Formules de lavage : des prestations rangées dans la catégorie du module,
 * pour ne pas polluer le catalogue d'un autre type d'établissement.
 */
class LavageFormuleController extends Controller
{
    public function index()
    {
        $categorie = $this->categorie();

        $prestations = $categorie
            ? $categorie->prestations()->with('lavagePrix')->orderBy('nom')->get()
            : collect();

        $categoriesVehicule = LavageCategorieVehicule::query()
            ->ordonne()
            ->get(['id', 'nom', 'actif']);

        // Grille pré-remplie pour la modale d'édition : [prestation][catégorie] => prix
        $grille = [];

        foreach ($prestations as $prestation) {
            foreach ($prestation->lavagePrix as $ligne) {
                $grille[$prestation->id][$ligne->categorie_vehicule_id] = (int) $ligne->prix;
            }
        }

        return view('dashboard.lavage.formules', compact('categorie', 'prestations', 'categoriesVehicule', 'grille'));
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);
        $categorie = $this->creerCategorie();

        $prestation = Prestation::create([
            'categorie_id' => $categorie->id,
            'nom' => $data['nom'],
            'prix' => $data['prix'],
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
            'actif' => true,
        ]);

        $this->enregistrerGrille($prestation, $request);
        $this->purgerCacheCaisse();

        return back()->with('success', 'Formule ajoutée.');
    }

    public function update(Request $request, Prestation $prestation)
    {
        $data = $this->valider($request);

        $prestation->update([
            'nom' => $data['nom'],
            'prix' => $data['prix'],
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
        ]);

        $this->enregistrerGrille($prestation, $request);
        $this->purgerCacheCaisse();

        return back()->with('success', 'Formule mise à jour.');
    }

    public function toggle(Prestation $prestation)
    {
        $prestation->update(['actif' => ! $prestation->actif]);
        $this->purgerCacheCaisse();

        return back()->with('success', $prestation->actif ? 'Formule activée.' : 'Formule désactivée.');
    }

    public function destroy(Prestation $prestation)
    {
        $prestation->delete();
        $this->purgerCacheCaisse();

        return back()->with('success', 'Formule supprimée.');
    }

    private function valider(Request $request): array
    {
        return $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
            'prix_categories' => ['nullable', 'array'],
            'prix_categories.*' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    /**
     * Enregistre la grille de prix par catégorie de véhicule. Un champ vidé
     * supprime la ligne : la formule retombe sur son prix de base.
     */
    private function enregistrerGrille(Prestation $prestation, Request $request): void
    {
        $prix = (array) $request->input('prix_categories', []);

        if ($prix === []) {
            return;
        }

        $categories = LavageCategorieVehicule::query()->pluck('id')->all();

        foreach ($prix as $categorieId => $montant) {
            if (! in_array($categorieId, $categories, true)) {
                continue;
            }

            if ($montant === null || $montant === '') {
                LavageFormulePrix::query()
                    ->where('prestation_id', $prestation->id)
                    ->where('categorie_vehicule_id', $categorieId)
                    ->delete();

                continue;
            }

            LavageFormulePrix::updateOrCreate(
                [
                    'prestation_id' => $prestation->id,
                    'categorie_vehicule_id' => $categorieId,
                ],
                ['prix' => max(0, (int) $montant)]
            );
        }
    }

    private function categorie(): ?CategoriePrestation
    {
        return CategoriePrestation::query()
            ->where('nom', $this->nomCategorie())
            ->first();
    }

    private function creerCategorie(): CategoriePrestation
    {
        return CategoriePrestation::firstOrCreate(
            ['nom' => $this->nomCategorie()],
            ['ordre' => 0]
        );
    }

    private function nomCategorie(): string
    {
        return (string) config('modules-metier.lavage_auto.categorie_prestation', 'Lavage auto');
    }

    private function purgerCacheCaisse(): void
    {
        $institutId = auth()->user()->currentInstitutId();

        if ($institutId) {
            Cache::forget('caisse_catalog_'.$institutId);
        }
    }
}
