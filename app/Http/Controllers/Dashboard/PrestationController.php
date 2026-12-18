<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Prestation;
use App\Support\FragmentPrestations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PrestationController extends Controller
{
    public function index(Request $request)
    {
        return view('dashboard.prestations.index', FragmentPrestations::donnees($request));
    }

    public function create()
    {
        $categories = CategoriePrestation::orderBy('nom')->get();

        return view('dashboard.prestations.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);

        $prestation = Prestation::create($data);

        // Vider le cache de la caisse pour afficher la nouvelle prestation immédiatement
        Cache::forget('caisse_catalog_'.$prestation->institut_id);

        if ($request->expectsJson()) {
            return response()->json(FragmentPrestations::charge($request, 'Prestation ajoutée.'));
        }

        return redirect()->route('dashboard.prestations.index')
            ->with('success', 'Prestation ajoutée.');
    }

    public function edit(Prestation $prestation)
    {
        $categories = CategoriePrestation::orderBy('nom')->get();

        return view('dashboard.prestations.edit', compact('prestation', 'categories'));
    }

    public function update(Request $request, Prestation $prestation)
    {
        $data = $this->valider($request);

        if ($request->has('actif')) {
            $data['actif'] = $request->boolean('actif');
        }

        $prestation->update($data);

        // Vider le cache de la caisse pour afficher les modifications immédiatement
        Cache::forget('caisse_catalog_'.$prestation->institut_id);

        if ($request->expectsJson()) {
            return response()->json(FragmentPrestations::charge($request, 'Prestation mise à jour.'));
        }

        return redirect()->route('dashboard.prestations.index')
            ->with('success', 'Prestation mise à jour.');
    }

    public function destroy(Request $request, Prestation $prestation)
    {
        $institutId = $prestation->institut_id;
        $prestation->delete();

        // Vider le cache de la caisse
        Cache::forget('caisse_catalog_'.$institutId);

        if ($request->expectsJson()) {
            return response()->json(FragmentPrestations::charge($request, 'Prestation supprimée.'));
        }

        return redirect()->route('dashboard.prestations.index')
            ->with('success', 'Prestation supprimée.');
    }

    public function toggle(Request $request, Prestation $prestation)
    {
        $prestation->update(['actif' => ! $prestation->actif]);

        // Vider le cache de la caisse
        Cache::forget('caisse_catalog_'.$prestation->institut_id);

        $message = $prestation->actif ? 'Prestation activée.' : 'Prestation désactivée.';

        if ($request->expectsJson()) {
            return response()->json(FragmentPrestations::charge($request, $message));
        }

        return back()->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function valider(Request $request): array
    {
        $data = $request->validate([
            'categorie_prestation_id' => ['required', 'uuid'],
            'nom' => ['required', 'string', 'max:150'],
            'prix' => ['required', 'integer', 'min:0'],
            'duree' => ['nullable', 'integer', 'min:0', 'max:480'],
            'description' => ['nullable', 'string', 'max:500'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $data['categorie_id'] = $data['categorie_prestation_id'];
        unset($data['categorie_prestation_id'], $data['actif']);

        return $data;
    }
}
