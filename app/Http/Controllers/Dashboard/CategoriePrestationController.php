<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Support\FragmentPrestations;
use Illuminate\Http\Request;

class CategoriePrestationController extends Controller
{
    public function index()
    {
        return redirect()->route('dashboard.prestations.index');
    }

    public function store(Request $request)
    {
        $request->validate(['nom' => ['required', 'string', 'max:100']]);
        $categorie = CategoriePrestation::create(['nom' => $request->nom, 'ordre' => 0]);

        if ($request->expectsJson()) {
            // `id` et `nom` restent en tête de réponse : la modale s'en sert pour
            // sélectionner la catégorie créée, `html` pour rafraîchir la liste.
            return response()->json(FragmentPrestations::charge($request, 'Catégorie créée.') + [
                'id' => $categorie->id,
                'nom' => $categorie->nom,
            ]);
        }

        return back()->with('success', 'Catégorie créée.');
    }

    public function update(Request $request, CategoriePrestation $categoriesPrestation)
    {
        $request->validate(['nom' => ['required', 'string', 'max:100']]);
        $categoriesPrestation->update(['nom' => $request->nom]);

        if ($request->expectsJson()) {
            return response()->json(FragmentPrestations::charge($request, 'Catégorie renommée.'));
        }

        return back()->with('success', 'Catégorie renommée.');
    }

    public function destroy(Request $request, CategoriePrestation $categoriesPrestation)
    {
        if ($categoriesPrestation->prestations()->count() > 0) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Impossible de supprimer : des prestations utilisent cette catégorie.',
                ], 422);
            }

            return redirect()->route('dashboard.prestations.index')
                ->with('error', 'Impossible de supprimer : des prestations utilisent cette catégorie.');
        }

        $categoriesPrestation->prestations()->onlyTrashed()->forceDelete();
        $categoriesPrestation->delete();

        if ($request->expectsJson()) {
            return response()->json(FragmentPrestations::charge($request, 'Catégorie supprimée.'));
        }

        return redirect()->route('dashboard.prestations.index')
            ->with('success', 'Catégorie supprimée.');
    }
}
