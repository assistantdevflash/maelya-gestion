<?php

namespace App\Support;

use App\Models\CategorieProduit;
use App\Models\Produit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Données et réponse AJAX de la page « Produits ».
 *
 * La page et son fragment (`dashboard.produits._contenu`) partagent les mêmes
 * variables : après une mutation le serveur re-rend le fragment avec les mêmes
 * vues que le chargement initial. Les filtres de la page (recherche, catégorie,
 * stock, tri) sont relus dans la requête : la liste reste dans l'état affiché.
 *
 * La modale « Catégories » et le sélecteur de catégorie de la modale produit
 * vivent hors de la zone : leur contenu est renvoyé à part (liste + paires
 * id/nom) pour rester synchronisé.
 */
class FragmentProduits
{
    /**
     * Variables attendues par `dashboard.produits.index` et `_contenu`.
     *
     * @return array<string, mixed>
     */
    public static function donnees(Request $request): array
    {
        $recherche = trim((string) $request->input('q'));
        $stock = (string) $request->input('stock');
        $tri = (string) $request->input('tri', 'nom');

        $produits = Produit::with(['categorie', 'fournisseur'])->withCount('images')
            ->when($recherche !== '', fn ($q) => $q->where(function ($q) use ($recherche) {
                $like = "%{$recherche}%";
                $q->where('nom', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhere('code_barre', 'like', $like);
            }))
            ->when($request->input('categorie'), fn ($q, $catId) => $q->where('categorie_id', $catId))
            ->when($stock === 'rupture', fn ($q) => $q->where('stock', '<=', 0))
            ->when($stock === 'bas', fn ($q) => $q->whereColumn('stock', '<=', 'seuil_alerte'))
            ->when($request->boolean('masques'), fn ($q) => $q->where('visible_boutique', false))
            ->when(true, function ($q) use ($tri) {
                match ($tri) {
                    'stock' => $q->orderBy('stock'),
                    'prix' => $q->orderByDesc('prix_vente'),
                    'recent' => $q->latest(),
                    default => $q->orderBy('nom'),
                };
            })
            ->paginate(25)
            ->withQueryString();

        $categories = CategorieProduit::orderBy('nom')->get();

        // null quand l'établissement n'a pas la couche restaurant : le bouton
        // « visible au bar » n'est pas rendu.
        $moduleRestaurant = Auth::user()->aModule('restaurant');

        return compact('produits', 'categories', 'recherche', 'stock', 'tri', 'moduleRestaurant');
    }

    /**
     * Charge utile JSON d'une mutation réussie : message + fragment re-rendu.
     *
     * @param  array{type:string, id:string, etat:string}|null  $cible
     * @param  string|null  $avertissement  complément affiché à la suite du message
     * @return array<string, mixed>
     */
    public static function charge(Request $request, string $message, ?array $cible = null, ?string $avertissement = null): array
    {
        $donnees = self::donnees($request);

        if ($avertissement) {
            $message .= ' '.$avertissement;
        }

        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.produits._contenu', $donnees)->render(),
            'html_categories' => view('dashboard.produits._categories', $donnees)->render(),
            'ids' => $donnees['produits']->pluck('id')->values(),
            'categories' => $donnees['categories']
                ->map(fn (CategorieProduit $categorie) => ['id' => $categorie->id, 'nom' => $categorie->nom])
                ->values(),
            'cible' => $cible,
        ];
    }

    /**
     * @return array{type:string, id:string, etat:string}
     */
    public static function cibleProduit(string $produitId, string $etat = 'modifiee'): array
    {
        return ['type' => 'produit', 'id' => $produitId, 'etat' => $etat];
    }
}
