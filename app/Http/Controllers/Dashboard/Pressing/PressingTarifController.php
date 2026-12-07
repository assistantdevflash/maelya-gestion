<?php

namespace App\Http\Controllers\Dashboard\Pressing;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\PressingCategorieTarif;
use App\Models\PressingTarifPrix;
use App\Models\Prestation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PressingTarifController extends Controller
{
    public function index()
    {
        $categorie = $this->categorie();

        $prestations = $categorie
            ? $categorie->prestations()->with('pressingPrix')->orderBy('nom')->get()
            : collect();

        $categoriesTarif = PressingCategorieTarif::query()
            ->ordonne()
            ->get(['id', 'nom', 'code', 'prix', 'actif']);

        $grille = [];

        foreach ($prestations as $prestation) {
            foreach ($prestation->pressingPrix as $ligne) {
                $grille[$prestation->id][$ligne->categorie_tarif_id] = (int) $ligne->prix;
            }
        }

        return view('dashboard.pressing.tarifs', compact('categorie', 'prestations', 'categoriesTarif', 'grille'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
            'prix_categories' => ['nullable', 'array'],
            'prix_categories.*' => ['nullable', 'integer', 'min:0'],
        ]);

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

        return back()->with('success', 'Tarif ajouté.');
    }

    public function update(Request $request, Prestation $prestation)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
            'prix_categories' => ['nullable', 'array'],
            'prix_categories.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $prestation->update([
            'nom' => $data['nom'],
            'prix' => $data['prix'],
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
        ]);

        $this->enregistrerGrille($prestation, $request);
        $this->purgerCacheCaisse();

        return back()->with('success', 'Tarif mis à jour.');
    }

    public function toggle(Prestation $prestation)
    {
        $prestation->update(['actif' => ! $prestation->actif]);
        $this->purgerCacheCaisse();

        return back()->with('success', $prestation->actif ? 'Tarif activé.' : 'Tarif désactivé.');
    }

    public function destroy(Prestation $prestation)
    {
        $prestation->delete();
        $this->purgerCacheCaisse();

        return back()->with('success', 'Tarif supprimé.');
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
        return (string) config('modules-metier.pressing.categorie_prestation', 'Pressing');
    }

    /**
     * Grille de prix par catégorie de prestation. Un champ vidé supprime la
     * ligne : le tarif retombe sur son prix de base.
     */
    private function enregistrerGrille(Prestation $prestation, Request $request): void
    {
        $prix = (array) $request->input('prix_categories', []);

        if ($prix === []) {
            return;
        }

        $categories = PressingCategorieTarif::query()->pluck('id')->all();

        foreach ($prix as $categorieId => $montant) {
            if (! in_array($categorieId, $categories, true)) {
                continue;
            }

            if ($montant === null || $montant === '') {
                PressingTarifPrix::query()
                    ->where('prestation_id', $prestation->id)
                    ->where('categorie_tarif_id', $categorieId)
                    ->delete();

                continue;
            }

            PressingTarifPrix::updateOrCreate(
                ['prestation_id' => $prestation->id, 'categorie_tarif_id' => $categorieId],
                ['prix' => max(0, (int) $montant)]
            );
        }
    }

    private function purgerCacheCaisse(): void
    {
        $institutId = auth()->user()->currentInstitutId();

        if ($institutId) {
            Cache::forget('caisse_catalog_'.$institutId);
        }
    }
}
