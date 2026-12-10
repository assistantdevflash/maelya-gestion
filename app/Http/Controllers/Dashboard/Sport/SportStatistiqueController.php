<?php

namespace App\Http\Controllers\Dashboard\Sport;

use App\Http\Controllers\Controller;
use App\Models\SportAbonnement;
use App\Services\SportService;
use Illuminate\Http\Request;

/** Tableau de bord de la salle : recette, effectif, impayés, fréquentation. */
class SportStatistiqueController extends Controller
{
    public function index(Request $request, SportService $service)
    {
        $institutId = (string) session('current_institut_id', $request->user()->institut_id);

        $stats = $service->statistiques($institutId);

        $abonnements = SportAbonnement::with('membre.client')
            ->where('statut', 'actif')
            ->whereNotNull('date_fin')
            ->whereDate('date_fin', '<=', now()->addDays(7)->toDateString())
            ->whereDate('date_fin', '>=', now()->toDateString())
            ->orderBy('date_fin')
            ->limit(10)
            ->get();

        $impayes = SportAbonnement::with('membre.client')
            ->where('statut', '!=', 'annule')
            ->whereColumn('montant_paye', '<', 'montant_total')
            ->orderByDesc('date_debut')
            ->limit(10)
            ->get();

        return view('dashboard.sport.statistiques', compact('stats', 'abonnements', 'impayes'));
    }
}
