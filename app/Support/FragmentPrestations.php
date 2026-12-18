<?php

namespace App\Support;

use App\Models\CategoriePrestation;
use App\Models\Prestation;
use Illuminate\Http\Request;

/**
 * Données et réponse AJAX de la page « Prestations ».
 *
 * La page et son fragment (`dashboard.prestations._contenu`) partagent les
 * mêmes variables : après une mutation, le serveur re-rend le fragment avec
 * les mêmes vues que le chargement initial. Les filtres de la page
 * (`search`, `categorie_id`) sont relus dans la requête : la liste re-rendue
 * reste filtrée comme l'utilisateur l'avait laissée.
 */
class FragmentPrestations
{
    /**
     * Variables attendues par `dashboard.prestations.index` et `_contenu`.
     *
     * @return array<string, mixed>
     */
    public static function donnees(Request $request): array
    {
        $search = $request->input('search');
        $categorieId = $request->input('categorie_id');

        $categoriesForFilter = CategoriePrestation::orderBy('ordre')->orderBy('nom')->get();

        // Statistiques globales (indépendantes des filtres de recherche).
        // Les modèles appliquent le scope établissement : les compteurs sont
        // donc automatiquement limités à l'institut courant.
        $stats = [
            'prestations' => Prestation::count(),
            'categories' => CategoriePrestation::count(),
            'actives' => Prestation::where('actif', true)->count(),
            'inactives' => Prestation::where('actif', false)->count(),
        ];

        $categories = CategoriePrestation::with(['prestations' => function ($q) use ($search) {
            $q->orderBy('nom');
            if ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('nom', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }
        }])
            ->when($categorieId, fn ($q) => $q->where('id', $categorieId))
            ->orderBy('ordre')
            ->get();

        if ($search) {
            $categories = $categories->filter(fn ($cat) => $cat->prestations->count() > 0);
        }

        // Sélecteur « Catégorie * » de la modale : toutes les catégories, même
        // quand la liste est filtrée par une recherche.
        $categoriesModal = CategoriePrestation::orderBy('nom')->get()
            ->map(fn (CategoriePrestation $categorie) => [
                'id' => $categorie->id,
                'nom' => $categorie->nom,
            ])
            ->values();

        return compact('categories', 'categoriesForFilter', 'categoriesModal', 'search', 'categorieId', 'stats');
    }

    /**
     * Charge utile JSON d'une mutation réussie : message + fragment re-rendu.
     *
     * `$cible` désigne l'élément à mettre en évidence dans le fragment
     * (`['type' => 'prestation'|'categorie', 'id' => …, 'etat' => 'nouvelle'|'modifiee']`).
     *
     * @param  array{type:string, id:string, etat:string}|null  $cible
     * @return array<string, mixed>
     */
    public static function charge(Request $request, string $message, ?array $cible = null): array
    {
        $donnees = self::donnees($request);

        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.prestations._contenu', $donnees)->render(),
            'categories' => $donnees['categoriesModal'],
            'cible' => $cible,
        ];
    }
}
