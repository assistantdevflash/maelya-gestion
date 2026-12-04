<?php

namespace App\Http\Controllers\Dashboard\Pressing;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Prestation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PressingTarifController extends Controller
{
    public function index()
    {
        $categorie = $this->categorie();
        $prestations = $categorie
            ? $categorie->prestations()->orderBy('nom')->get()
            : collect();

        return view('dashboard.pressing.tarifs', compact('categorie', 'prestations'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $categorie = $this->creerCategorie();

        Prestation::create([
            'categorie_id' => $categorie->id,
            'nom' => $data['nom'],
            'prix' => $data['prix'],
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
            'actif' => true,
        ]);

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
        ]);

        $prestation->update([
            'nom' => $data['nom'],
            'prix' => $data['prix'],
            'duree' => $data['duree'] ?? null,
            'description' => $data['description'] ?? null,
        ]);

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

    private function purgerCacheCaisse(): void
    {
        $institutId = auth()->user()->currentInstitutId();

        if ($institutId) {
            Cache::forget('caisse_catalog_'.$institutId);
        }
    }
}
