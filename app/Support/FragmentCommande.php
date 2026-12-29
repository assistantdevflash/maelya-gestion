<?php

namespace App\Support;

use App\Models\Commande;
use App\Models\Institut;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Réponse AJAX des écrans « Commandes boutique » (liste et fiche).
 *
 * Les actions de statut sont partagées entre les deux écrans : le formulaire
 * de la liste porte `data-fragment="index"` et reçoit le fragment de la liste,
 * celui de la fiche reçoit la fiche re-rendue.
 */
class FragmentCommande
{
    /** Variables de la liste : mêmes données que `CommandeController::index`. */
    public static function donneesIndex(Request $request): array
    {
        $institutId = session('current_institut_id', auth()->user()->institut_id);
        $institut = Institut::find($institutId);
        $zones = is_array($institut?->boutique_zones_livraison) ? $institut->boutique_zones_livraison : [];

        $query = Commande::where('institut_id', $institutId)
            ->with(['client', 'items.produit'])
            ->orderBy('created_at', 'desc');

        self::appliquerFiltres($query, $request, $zones);

        $commandes = $query->paginate(20)->withQueryString();

        $stats = Cache::remember("cmd_stats:{$institutId}", now()->addMinutes(3), function () use ($institutId) {
            $row = Commande::where('institut_id', $institutId)
                ->selectRaw("SUM(CASE WHEN statut='nouvelle' THEN 1 ELSE 0 END) as nouvelles, SUM(CASE WHEN statut IN('acceptee','en_preparation','en_livraison') THEN 1 ELSE 0 END) as en_cours, SUM(CASE WHEN statut='livree' THEN 1 ELSE 0 END) as livrees, COALESCE(SUM(CASE WHEN payee=1 THEN total ELSE 0 END),0) as total_ca")
                ->first();

            return [
                'nouvelles' => (int) $row->nouvelles,
                'en_cours' => (int) $row->en_cours,
                'livrees' => (int) $row->livrees,
                'total_ca' => (int) $row->total_ca,
            ];
        });

        return [
            'commandes' => $commandes,
            'stats' => $stats,
            'zones' => $zones,
            'creneaux' => Commande::CRENEAUX_LIVRAISON,
        ];
    }

    /**
     * Filtres communs liste / export CSV.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Commande>  $query
     * @param  array<int, array<string, mixed>>  $zones
     */
    public static function appliquerFiltres($query, Request $request, array $zones = []): void
    {
        if ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }

        if ($request->filled('payee')) {
            $query->where('payee', $request->payee === '1');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('numero', 'like', "%{$search}%")
                    ->orWhere('client_nom', 'like', "%{$search}%")
                    ->orWhere('client_prenom', 'like', "%{$search}%")
                    ->orWhere('client_telephone', 'like', "%{$search}%")
                    ->orWhere('client_email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('du')) {
            $query->whereDate('created_at', '>=', $request->du);
        }
        if ($request->filled('au')) {
            $query->whereDate('created_at', '<=', $request->au);
        }

        // Zone de livraison : le libellé est retrouvé par SearchController via
        // les frais, on filtre donc sur le montant de livraison.
        if ($request->filled('zone')) {
            $index = (int) $request->zone;
            if (isset($zones[$index]['frais'])) {
                $query->where('frais_livraison', (int) $zones[$index]['frais']);
            }
        }

        // Tournée : jour de livraison / de retrait prévu.
        if ($request->filled('date_livraison')) {
            $jour = match ($request->date_livraison) {
                'aujourd_hui' => now()->toDateString(),
                'demain' => now()->addDay()->toDateString(),
                'semaine' => null,
                default => $request->date_livraison,
            };

            if ($request->date_livraison === 'semaine') {
                $query->whereDate('date_livraison_prevue', '>=', now()->toDateString())
                    ->whereDate('date_livraison_prevue', '<=', now()->addDays(7)->toDateString());
            } elseif ($jour) {
                $query->whereDate('date_livraison_prevue', $jour);
            }
        }

        // Créneau (plage horaire fixe) ou commandes sans créneau.
        if ($request->filled('creneau')) {
            if ($request->creneau === 'aucun') {
                $query->where(function ($q) {
                    $q->whereNull('creneau_livraison')->orWhere('creneau_livraison', '');
                });
            } else {
                $query->where('creneau_livraison', $request->creneau);
            }
        }

        if ($request->filled('mode_reception') && in_array($request->mode_reception, [Commande::MODE_LIVRAISON, Commande::MODE_RETRAIT], true)) {
            $query->where('mode_reception', $request->mode_reception);
        }
    }

    /**
     * Réponse des filtres et de la recherche de la liste : le fragment de la
     * liste + un message qui annonce le nombre de résultats (toast).
     *
     * @return array<string, mixed>
     */
    public static function chargeFiltres(Request $request): array
    {
        $donnees = self::donneesIndex($request);
        $total = $donnees['commandes']->total();

        return [
            'ok' => true,
            'message' => $total === 0
                ? 'Aucune commande ne correspond à ces filtres.'
                : \App\Helpers\TexteHelper::pluriel($total, 'commande trouvée', 'commandes trouvées') . '.',
            'html' => view('dashboard.boutique.commandes._contenu', $donnees)->render(),
            'cible' => null,
        ];
    }

    /**
     * Colonnes du kanban : une liste par statut, sur les commandes en cours.
     *
     * @return array<string, mixed>
     */
    public static function donneesKanban(Request $request): array
    {
        $institutId = session('current_institut_id', auth()->user()->institut_id);

        $statuts = ['nouvelle', 'acceptee', 'en_preparation', 'en_livraison', 'livree'];

        $commandes = Commande::where('institut_id', $institutId)
            ->whereIn('statut', $statuts)
            ->orderByDesc('created_at')
            ->limit(200)
            ->get()
            ->groupBy('statut');

        return [
            'colonnes' => collect($statuts)->mapWithKeys(fn ($statut) => [$statut => $commandes->get($statut, collect())]),
        ];
    }

    /** @return array<string, mixed> */
    public static function donnees(Commande $commande): array
    {
        $commande->load(['client', 'items.produit.imagePrincipale', 'vente']);

        return compact('commande');
    }

    /**
     * @param  array{type:string, id:string, etat:string}|null  $cible
     * @return array<string, mixed>
     */
    public static function chargeIndex(Request $request, string $message, ?array $cible = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.boutique.commandes._contenu', self::donneesIndex($request))->render(),
            'cible' => $cible,
        ];
    }

    /** @return array<string, mixed> */
    public static function charge(Commande $commande, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.boutique.commandes._show', self::donnees($commande))->render(),
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
