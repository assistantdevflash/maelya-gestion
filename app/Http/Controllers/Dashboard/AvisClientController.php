<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AvisClient;
use App\Support\FragmentClients;
use Illuminate\Http\Request;

class AvisClientController extends Controller
{
    public function index(Request $request)
    {
        $statut = $request->input('statut');
        $avis = AvisClient::query()
            ->whereNotNull('repondu_le')
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->orderByDesc('repondu_le')
            ->paginate(25)
            ->withQueryString();

        return view('dashboard.avis.index', compact('avis', 'statut'));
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

        return back()->with('success', $message);
    }
}
