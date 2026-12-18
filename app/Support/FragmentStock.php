<?php

namespace App\Support;

use App\Models\Produit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Réponse AJAX de la page « Gestion du stock » : entrée et correction de
 * stock renvoient la liste et les indicateurs re-rendus, avec les filtres de
 * la page (recherche, alerte) conservés.
 */
class FragmentStock
{
    /** @return array<string, mixed> */
    public static function donnees(Request $request): array
    {
        $search = $request->input('q');
        $alerte = $request->boolean('alerte');

        $produits = Produit::with('categorie')
            ->when($search, fn ($q) => $q->where('nom', 'like', "%{$search}%"))
            ->when($alerte, fn ($q) => $q->whereColumn('stock', '<=', 'seuil_alerte'))
            ->where('actif', true)
            ->orderBy('nom')
            ->paginate(30)
            ->withQueryString();

        $nbAlertes = $alerte ? $produits->total() : Produit::where('actif', true)->whereColumn('stock', '<=', 'seuil_alerte')->count();

        $tousLesProduits = Produit::where('actif', true)->orderBy('nom')->limit(500)->get(['id', 'nom']);

        $agregat = Produit::where('actif', true)
            ->selectRaw("
                COALESCE(SUM(stock * COALESCE(NULLIF(cout_moyen_pondere, 0), prix_achat, 0)), 0) as valeur,
                SUM(CASE WHEN COALESCE(NULLIF(cout_moyen_pondere, 0), prix_achat, 0) > 0 THEN 1 ELSE 0 END) as valorises,
                SUM(CASE WHEN COALESCE(NULLIF(cout_moyen_pondere, 0), prix_achat, 0) <= 0 THEN 1 ELSE 0 END) as sans_cout
            ")
            ->first();

        $valeurStock = (int) ($agregat->valeur ?? 0);
        $nbValorises = (int) ($agregat->valorises ?? 0);
        $nbSansCout = (int) ($agregat->sans_cout ?? 0);

        $produitsSansCout = $nbSansCout > 0
            ? Produit::where('actif', true)
                ->whereRaw('COALESCE(NULLIF(cout_moyen_pondere, 0), prix_achat, 0) <= 0')
                ->orderBy('nom')
                ->limit(6)
                ->get(['id', 'nom'])
            : collect();

        $enRupture = Produit::where('actif', true)->where('stock', '<=', 0)->count();

        $dormants = Produit::where('actif', true)
            ->where('stock', '>', 0)
            ->whereDoesntHave('mouvements', function ($q) {
                $q->whereIn('type', ['sortie_vente'])
                    ->where('created_at', '>=', now()->subDays(60));
            })
            ->orderByDesc('stock')
            ->limit(5)
            ->get(['id', 'nom', 'stock', 'unite', 'cout_moyen_pondere', 'prix_achat']);

        $valeurDormante = (int) $dormants->sum(fn ($p) => (int) $p->stock * $p->cout_unitaire);

        return compact(
            'produits', 'nbAlertes', 'search', 'alerte', 'tousLesProduits',
            'valeurStock', 'nbValorises', 'nbSansCout', 'produitsSansCout',
            'enRupture', 'dormants', 'valeurDormante'
        );
    }

    /** @return array<string, mixed> */
    public static function charge(Request $request, string $message, ?string $cible = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.stock._contenu', self::donnees($request))->render(),
            'cible' => $cible ? ['type' => 'produit-stock', 'id' => $cible, 'etat' => 'modifiee'] : null,
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
