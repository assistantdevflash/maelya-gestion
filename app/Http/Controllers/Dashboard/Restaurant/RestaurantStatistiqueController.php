<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Models\Vente;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Indicateurs d'activité du restaurant. */
class RestaurantStatistiqueController extends Controller
{
    public function index(Request $request)
    {
        $debut = $request->filled('debut')
            ? Carbon::parse($request->input('debut'))->startOfDay()
            : now()->startOfMonth()->startOfDay();

        $fin = $request->filled('fin')
            ? Carbon::parse($request->input('fin'))->endOfDay()
            : now()->endOfDay();

        $commandes = RestaurantCommande::query()
            ->whereBetween('ouverte_le', [$debut, $fin])
            ->where('statut', '!=', 'annulee');

        $total = (clone $commandes)->count();
        $couverts = (int) (clone $commandes)->sum('couverts');
        $montant = (int) (clone $commandes)->sum('montant_total');

        $recette = (int) Vente::query()
            ->whereNotNull('restaurant_commande_id')
            ->where('statut', 'validee')
            ->whereBetween('created_at', [$debut, $fin])
            ->sum('total');

        $parType = (clone $commandes)
            ->selectRaw('type_service, COUNT(*) as nombre, COALESCE(SUM(montant_total), 0) as total')
            ->groupBy('type_service')
            ->get()
            ->map(fn ($ligne) => [
                'type' => RestaurantCommande::TYPES_SERVICE[$ligne->type_service] ?? $ligne->type_service,
                'nombre' => (int) $ligne->nombre,
                'total' => (int) $ligne->total,
            ]);

        $plats = RestaurantCommandeLigne::query()
            ->selectRaw('designation, SUM(quantite) as quantite, SUM(sous_total) as total')
            ->whereHas('commande', function ($q) use ($debut, $fin) {
                $q->whereBetween('ouverte_le', [$debut, $fin])->where('statut', '!=', 'annulee');
            })
            ->groupBy('designation')
            ->orderByDesc('quantite')
            ->limit(10)
            ->get();

        $tables = DB::table('restaurant_commandes')
            ->join('restaurant_tables', 'restaurant_tables.id', '=', 'restaurant_commandes.table_id')
            ->whereBetween('restaurant_commandes.ouverte_le', [$debut, $fin])
            ->where('restaurant_commandes.statut', '!=', 'annulee')
            ->selectRaw('restaurant_tables.nom as nom, COUNT(*) as nombre, COALESCE(SUM(restaurant_commandes.montant_total), 0) as total')
            ->groupBy('restaurant_tables.nom')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $stats = [
            'commandes' => $total,
            'couverts' => $couverts,
            'ticket_moyen' => $total > 0 ? (int) round($montant / $total) : 0,
            'recette' => $recette,
            'annulees' => RestaurantCommande::query()
                ->whereBetween('ouverte_le', [$debut, $fin])
                ->where('statut', 'annulee')
                ->count(),
        ];

        return view('dashboard.restaurant.statistiques', [
            'stats' => $stats,
            'parType' => $parType,
            'plats' => $plats,
            'tables' => $tables,
            'debut' => $debut->toDateString(),
            'fin' => $fin->toDateString(),
        ]);
    }
}
