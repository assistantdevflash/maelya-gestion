<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Institut;
use App\Services\BoutiqueStatsService;
use Illuminate\Http\Request;

/**
 * Tableau de bord de la boutique en ligne : chiffre d'affaires, panier moyen,
 * top produits, retards, ruptures, files d'attente (avis, alertes stock).
 */
class BoutiqueDashboardController extends Controller
{
    public function index(Request $request, BoutiqueStatsService $stats)
    {
        $institutId = session('current_institut_id', auth()->user()->institut_id);
        $institut = Institut::findOrFail($institutId);

        return view('dashboard.boutique.dashboard', array_merge(
            ['institut' => $institut],
            $stats->pour($institut)
        ));
    }
}
