<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AvisClient;
use App\Support\FragmentAvis;
use App\Support\FragmentClients;
use Illuminate\Http\Request;

class AvisClientController extends Controller
{
    public function index(Request $request)
    {
        return view('dashboard.avis.index', FragmentAvis::donnees($request));
    }

    public function approuver(Request $request, AvisClient $avis)
    {
        $avis->update(['statut' => 'approuve']);

        return $this->repondre($request, $avis, 'Avis approuvé et publié sur la vitrine.');
    }

    public function rejeter(Request $request, AvisClient $avis)
    {
        $avis->update(['statut' => 'rejete']);

        return $this->repondre($request, $avis, 'Avis rejeté.');
    }

    /**
     * Réponse à l'action : sur la page « Clients » (onglet Avis), le fragment
     * de la page est renvoyé pour un rafraîchissement sans rechargement ; sur
     * la page « Avis clients » autonome, la redirection historique est gardée.
     */
    private function repondre(Request $request, AvisClient $avis, string $message)
    {
        if ($request->expectsJson() && $request->input('fragment') === 'clients') {
            return response()->json(FragmentClients::charge($request, $message, [
                'type' => 'avis',
                'id' => $avis->id,
                'etat' => 'modifiee',
            ]));
        }

        if ($request->expectsJson()) {
            return response()->json(FragmentAvis::charge($request, $message, $avis->id));
        }

        return back()->with('success', $message);
    }
}
