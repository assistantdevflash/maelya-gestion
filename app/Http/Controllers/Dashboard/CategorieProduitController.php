<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CategorieProduit;
use App\Support\FragmentProduits;
use Illuminate\Http\Request;

class CategorieProduitController extends Controller
{
    public function index()
    {
        return redirect()->route('dashboard.produits.index');
    }

    public function store(Request $request)
    {
        $request->validate(['nom' => ['required', 'string', 'max:100']]);
        $categorie = CategorieProduit::create(['nom' => $request->nom]);

        if ($request->expectsJson()) {
            // `id` et `nom` restent en tête de réponse : la modale s'en sert pour
            // sélectionner la catégorie créée, `html` pour rafraîchir la liste.
            return response()->json(FragmentProduits::charge($request, 'Catégorie produit créée.') + [
                'id' => $categorie->id,
                'nom' => $categorie->nom,
            ]);
        }

        return back()->with('success', 'Catégorie produit créée.');
    }

    public function update(Request $request, CategorieProduit $categoriesProduit)
    {
        $request->validate(['nom' => ['required', 'string', 'max:100']]);
        $categoriesProduit->update(['nom' => $request->nom]);

        if ($request->expectsJson()) {
            return response()->json(FragmentProduits::charge(
                $request,
                'Catégorie modifiée.',
                ['type' => 'categorie', 'id' => $categoriesProduit->id, 'etat' => 'modifiee']
            ));
        }

        return back()->with('success', 'Catégorie modifiée.');
    }

    public function destroy(Request $request, CategorieProduit $categoriesProduit)
    {
        if ($categoriesProduit->produits()->count() > 0) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Impossible de supprimer : des produits utilisent cette catégorie.',
                ], 422);
            }

            return back()->with('error', 'Impossible de supprimer : des produits utilisent cette catégorie.');
        }

        $categoriesProduit->delete();

        if ($request->expectsJson()) {
            return response()->json(FragmentProduits::charge($request, 'Catégorie supprimée.'));
        }

        return back()->with('success', 'Catégorie supprimée.');
    }
}
