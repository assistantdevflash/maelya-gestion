<?php

namespace App\Services;

use App\Models\AlerteStock;
use App\Models\AvisProduit;
use App\Models\Commande;
use App\Models\Institut;
use App\Models\Produit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du tableau de bord de la boutique en ligne.
 *
 * Aucun cache ici : les compteurs de commandes sont déjà invalidés à chaque
 * mutation (`cmd_stats:{institut}`), et ces calculs restent légers (agrégats).
 */
class BoutiqueStatsService
{
    /** @return array<string, mixed> */
    public function pour(Institut $institut): array
    {
        $institutId = $institut->id;

        $payees = fn () => Commande::where('institut_id', $institutId)
            ->where('payee', true)
            ->whereNotIn('statut', ['annulee', 'refusee']);

        $caJour = (float) $payees()->whereDate('payee_at', today())->sum('total');
        $ca7Jours = (float) $payees()->whereDate('payee_at', '>=', today()->subDays(6))->sum('total');
        $caMois = (float) $payees()->where('payee_at', '>=', now()->startOfMonth())->sum('total');
        $nbPayees = $payees()->count();
        $panierMoyen = $nbPayees > 0 ? $caMois / max(1, $payees()->where('payee_at', '>=', now()->startOfMonth())->count()) : 0;

        // Taux d'acceptation : commandes acceptées (ou au-delà) sur les
        // commandes reçues hors annulations demandées par le client.
        $recues = Commande::where('institut_id', $institutId)
            ->where(function ($q) {
                $q->where('annulee_par', '!=', 'client')->orWhereNull('annulee_par');
            })
            ->count();
        $acceptees = Commande::where('institut_id', $institutId)
            ->whereIn('statut', ['acceptee', 'en_preparation', 'en_livraison', 'livree'])
            ->count();
        $tauxAcceptation = $recues > 0 ? round(($acceptees / $recues) * 100) : 0;

        $topProduits = DB::table('commande_items')
            ->join('commandes', 'commandes.id', '=', 'commande_items.commande_id')
            ->where('commandes.institut_id', $institutId)
            ->whereIn('commandes.statut', ['livree'])
            ->whereNotNull('commande_items.produit_id')
            ->groupBy('commande_items.nom_snapshot')
            ->selectRaw('commande_items.nom_snapshot as nom, SUM(commande_items.quantite) as quantite, SUM(commande_items.sous_total) as ca')
            ->orderByDesc('quantite')
            ->limit(10)
            ->get();

        $aujourdhui = Commande::where('institut_id', $institutId)
            ->whereDate('date_livraison_prevue', today())
            ->whereNotIn('statut', ['livree', 'annulee', 'refusee'])
            ->count();

        $enRetard = Commande::where('institut_id', $institutId)
            ->whereDate('date_livraison_prevue', '<', today())
            ->whereNotIn('statut', ['livree', 'annulee', 'refusee'])
            ->count();

        $ruptures = Produit::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('actif', true)
            ->where(function ($q) {
                $q->whereNull('produits.visible_boutique')->orWhere('produits.visible_boutique', true);
            })
            ->whereNotNull('stock')
            ->where('stock', '<=', 0)
            ->count();

        $stockBas = Produit::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('actif', true)
            ->whereNotNull('stock')
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'seuil_alerte')
            ->count();

        $avisEnAttente = AvisProduit::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('statut', AvisProduit::STATUT_EN_ATTENTE)
            ->count();

        $alertesStock = AlerteStock::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->whereNull('envoye_le')
            ->count();

        $nouvelles = Commande::where('institut_id', $institutId)->where('statut', 'nouvelle')->count();

        // Courbe du chiffre d'affaires encaissé sur 14 jours.
        $labels = [];
        $valeurs = [];
        $parJour = $payees()
            ->whereDate('payee_at', '>=', today()->subDays(13))
            ->selectRaw('DATE(payee_at) as jour, SUM(total) as total')
            ->groupBy('jour')
            ->pluck('total', 'jour');

        for ($i = 13; $i >= 0; $i--) {
            $jour = Carbon::today()->subDays($i);
            $labels[] = $jour->format('d/m');
            $valeurs[] = (float) ($parJour[$jour->toDateString()] ?? 0);
        }

        return [
            'caJour' => $caJour,
            'ca7Jours' => $ca7Jours,
            'caMois' => $caMois,
            'panierMoyen' => $panierMoyen,
            'tauxAcceptation' => $tauxAcceptation,
            'nbPayees' => $nbPayees,
            'topProduits' => $topProduits,
            'aLivrerAujourdhui' => $aujourdhui,
            'enRetard' => $enRetard,
            'ruptures' => $ruptures,
            'stockBas' => $stockBas,
            'avisEnAttente' => $avisEnAttente,
            'alertesStock' => $alertesStock,
            'nouvelles' => $nouvelles,
            'chartData' => ['labels' => $labels, 'values' => $valeurs],
        ];
    }
}
