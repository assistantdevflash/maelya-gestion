<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\LavagePassage;
use App\Models\LavagePassageLigne;
use App\Models\Vente;

class LavageStatistiqueController extends Controller
{
    public function index()
    {
        $debutMois = now()->startOfMonth();
        $finMois = now()->endOfMonth();

        $passagesMois = LavagePassage::query()
            ->whereBetween('date_passage', [$debutMois, $finMois])
            ->where('statut', '!=', 'annule')
            ->count();

        $vehiculesMois = LavagePassage::query()
            ->whereBetween('date_passage', [$debutMois, $finMois])
            ->where('statut', '!=', 'annule')
            ->whereNotNull('vehicule_id')
            ->distinct()
            ->count('vehicule_id');

        $recetteJour = (int) Vente::query()
            ->where(fn ($q) => $q->whereNotNull('lavage_passage_id')->orWhereNotNull('lavage_abonnement_id'))
            ->whereDate('created_at', now()->toDateString())
            ->sum('total');

        $recetteMois = (int) Vente::query()
            ->where(fn ($q) => $q->whereNotNull('lavage_passage_id')->orWhereNotNull('lavage_abonnement_id'))
            ->whereBetween('created_at', [$debutMois, $finMois])
            ->sum('total');

        $impayes = (int) LavagePassage::query()
            ->impayes()
            ->selectRaw('COALESCE(SUM(montant_total - montant_paye), 0) as total')
            ->first()
            ->total;

        $parStatut = LavagePassage::query()
            ->selectRaw('statut, COUNT(*) as total')
            ->groupBy('statut')
            ->pluck('total', 'statut');

        $parFormule = LavagePassageLigne::query()
            ->selectRaw('designation, SUM(quantite) as total')
            ->whereHas('passage', fn ($q) => $q->where('statut', '!=', 'annule'))
            ->groupBy('designation')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        // Production par laveur sur le mois.
        $production = LavagePassage::query()
            ->whereBetween('date_passage', [$debutMois, $finMois])
            ->where('statut', 'termine')
            ->whereNotNull('employe_id')
            ->selectRaw('employe_id, COUNT(*) as passages, COALESCE(SUM(montant_total), 0) as montant')
            ->groupBy('employe_id')
            ->orderByDesc('passages')
            ->with('employe:id,prenom,nom_famille')
            ->get();

        $topClients = LavagePassage::query()
            ->with('client')
            ->selectRaw('client_id, COUNT(*) as total')
            ->whereNotNull('client_id')
            ->where('statut', '!=', 'annule')
            ->groupBy('client_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $ventes = Vente::query()
            ->where(fn ($q) => $q->whereNotNull('lavage_passage_id')->orWhereNotNull('lavage_abonnement_id'))
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->get(['total', 'created_at']);

        $evolution = collect(range(5, 0))->map(function (int $i) use ($ventes) {
            $mois = now()->subMonthsNoOverflow($i);

            return [
                'label' => ucfirst($mois->translatedFormat('M Y')),
                'total' => (int) $ventes
                    ->filter(fn ($vente) => $vente->created_at->format('Y-m') === $mois->format('Y-m'))
                    ->sum('total'),
            ];
        });

        $topVehicules = LavagePassage::query()
            ->with('vehicule')
            ->selectRaw('vehicule_id, COUNT(*) as total')
            ->whereNotNull('vehicule_id')
            ->where('statut', '!=', 'annule')
            ->groupBy('vehicule_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        return view('dashboard.lavage.statistiques', compact(
            'passagesMois', 'vehiculesMois', 'recetteJour', 'recetteMois', 'impayes',
            'parStatut', 'parFormule', 'production', 'topClients', 'topVehicules', 'evolution'
        ));
    }
}
