<?php

namespace App\Http\Controllers\Dashboard\Pressing;

use App\Http\Controllers\Controller;
use App\Models\PressingDepot;
use App\Models\PressingDepotLigne;
use App\Models\Vente;

class PressingStatistiqueController extends Controller
{
    public function index()
    {
        $debutMois = now()->startOfMonth();
        $finMois = now()->endOfMonth();

        $depotsMois = PressingDepot::query()
            ->whereBetween('date_depot', [$debutMois, $finMois])
            ->where('statut', '!=', 'annule')
            ->count();

        $piecesMois = PressingDepotLigne::query()
            ->whereHas('depot', fn ($q) => $q
                ->whereBetween('date_depot', [$debutMois, $finMois])
                ->where('statut', '!=', 'annule'))
            ->sum('quantite');

        $recetteJour = Vente::query()
            ->whereNotNull('pressing_depot_id')
            ->whereDate('created_at', now()->toDateString())
            ->sum('total');

        $recetteMois = Vente::query()
            ->whereNotNull('pressing_depot_id')
            ->whereBetween('created_at', [$debutMois, $finMois])
            ->sum('total');

        $impayes = (int) PressingDepot::query()
            ->impayes()
            ->selectRaw('COALESCE(SUM(montant_total - montant_paye), 0) as total')
            ->first()
            ->total;

        $parStatut = PressingDepot::query()
            ->selectRaw('statut, COUNT(*) as total')
            ->groupBy('statut')
            ->pluck('total', 'statut');

        $parType = PressingDepotLigne::query()
            ->selectRaw("COALESCE(type_piece, 'Non précisé') as type_piece, SUM(quantite) as total")
            ->whereHas('depot', fn ($q) => $q->where('statut', '!=', 'annule'))
            ->groupBy('type_piece')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $topClients = PressingDepot::query()
            ->with('client')
            ->selectRaw('client_id, COUNT(*) as total')
            ->whereNotNull('client_id')
            ->where('statut', '!=', 'annule')
            ->groupBy('client_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        // Évolution sur 6 mois, calculée en PHP pour rester compatible MySQL
        // et SQLite (pas de DATE_FORMAT portable).
        $ventesPressing = Vente::query()
            ->whereNotNull('pressing_depot_id')
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->get(['total', 'created_at']);

        $evolution = collect(range(5, 0))->map(function (int $i) use ($ventesPressing) {
            $mois = now()->subMonthsNoOverflow($i);

            return [
                'label' => ucfirst($mois->translatedFormat('M Y')),
                'total' => (int) $ventesPressing
                    ->filter(fn ($vente) => $vente->created_at->format('Y-m') === $mois->format('Y-m'))
                    ->sum('total'),
            ];
        });

        return view('dashboard.pressing.statistiques', compact(
            'depotsMois', 'piecesMois', 'recetteJour', 'recetteMois',
            'impayes', 'parStatut', 'parType', 'topClients', 'evolution'
        ));
    }
}
