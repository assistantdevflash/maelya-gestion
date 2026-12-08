<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Produit;
use App\Models\ProduitImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class ProduitImageController extends Controller
{
    /**
     * Retourner les images en JSON (pour le chargement AJAX dans la modale)
     */
    public function indexJson(Produit $produit)
    {
        return response()->json(
            $produit->images()->get()->map(fn($img) => [
                'id' => $img->id,
                'url' => Produit::urlImage($img->chemin),
                'is_principale' => $img->is_principale,
                'ordre' => $img->ordre,
            ])
        );
    }

    /**
     * Ajouter des images à un produit (max 5 au total) — réponse JSON.
     *
     * Deux sources : fichiers téléversés (`images[]`) ou adresses saisies à la
     * main (`urls[]`). Une adresse est stockée telle quelle dans `chemin` ; le
     * modèle sait ensuite l'afficher sans passer par le disque public.
     */
    public function store(Request $request, Produit $produit)
    {
        $request->validate([
            'images'   => 'nullable|array|max:5',
            'images.*' => 'required_with:images|image|max:5120', // 5 Mo max
            'urls'     => 'nullable|array|max:5',
            'urls.*'   => 'required|url:http,https|max:2048',
        ], [
            'urls.*.url' => 'Chaque adresse d\'image doit commencer par http:// ou https://.',
        ]);

        $fichiers = $request->file('images') ?? [];
        $adresses = array_values(array_filter(
            array_map(fn ($u) => trim((string) $u), $request->input('urls') ?? []),
            fn ($u) => $u !== ''
        ));

        if ($fichiers === [] && $adresses === []) {
            return response()->json(['error' => 'Ajoutez un fichier ou une URL d\'image.'], 422);
        }

        $existingCount = $produit->images()->count();
        $newCount      = count($fichiers) + count($adresses);

        if ($existingCount + $newCount > 5) {
            return response()->json([
                'error' => "Maximum 5 images par produit. Ce produit en a déjà {$existingCount}.",
            ], 422);
        }

        $nextOrdre = $produit->images()->max('ordre') + 1;
        $isFirst   = $existingCount === 0 && $produit->photo === null;
        $created  = [];
        $position = 0;

        foreach ($fichiers as $file) {
            $img = ProduitImage::create([
                'produit_id'   => $produit->id,
                'chemin'       => $file->store('produits/galerie', 'public'),
                'ordre'        => $nextOrdre + $position,
                'is_principale' => $isFirst && $position === 0,
            ]);
            $position++;

            $created[] = [
                'id'           => $img->id,
                'url'          => Produit::urlImage($img->chemin),
                'is_principale' => $img->is_principale,
            ];
        }

        foreach ($adresses as $adresse) {
            $img = ProduitImage::create([
                'produit_id'   => $produit->id,
                'chemin'       => $adresse,
                'ordre'        => $nextOrdre + $position,
                'is_principale' => $isFirst && $position === 0,
            ]);
            $position++;

            $created[] = [
                'id'           => $img->id,
                'url'          => Produit::urlImage($img->chemin),
                'is_principale' => $img->is_principale,
            ];
        }

        $this->clearCaches($produit);

        return response()->json(['images' => $created]);
    }

    /**
     * Supprimer une image — réponse JSON
     */
    public function destroy(Produit $produit, ProduitImage $image)
    {
        if ($image->produit_id !== $produit->id) abort(403);

        $wasPrincipale = $image->is_principale;

        // Une image saisie par URL n'existe pas sur le disque : rien à effacer.
        if (preg_match('#^https?://#i', $image->chemin) !== 1) {
            Storage::disk('public')->delete($image->chemin);
        }

        $image->delete();

        $newPrincipale = null;
        if ($wasPrincipale) {
            $next = $produit->images()->orderBy('ordre')->first();
            if ($next) {
                $next->update(['is_principale' => true]);
                $newPrincipale = $next->id;
            }
        }

        $this->clearCaches($produit);
        return response()->json(['ok' => true, 'new_principale_id' => $newPrincipale]);
    }

    /**
     * Définir une image comme image principale — réponse JSON
     */
    public function setPrincipale(Produit $produit, ProduitImage $image)
    {
        if ($image->produit_id !== $produit->id) abort(403);

        $produit->images()->update(['is_principale' => false]);
        $image->update(['is_principale' => true]);

        $this->clearCaches($produit);
        return response()->json(['ok' => true]);
    }

    private function clearCaches(Produit $produit): void
    {
        Cache::forget('boutique_' . $produit->institut_id . '_produits');
        Cache::forget('caisse_catalog_' . $produit->institut_id);
    }
}
