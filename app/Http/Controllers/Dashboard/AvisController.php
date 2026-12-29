<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AvisProduit;
use App\Support\FragmentPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Modération des avis produits (a priori) : un avis déposé par un client
 * n'apparaît sur la boutique qu'après approbation par l'établissement.
 */
class AvisController extends Controller
{
    /** Liste des avis à modérer (fragment serveur comme les autres écrans). */
    public function index(Request $request)
    {
        return view('dashboard.boutique.avis.index', $this->donnees($request));
    }

    public function approuver(Request $request, AvisProduit $avis)
    {
        return $this->changerStatut($request, $avis, AvisProduit::STATUT_PUBLIE, 'Avis publié.');
    }

    public function refuser(Request $request, AvisProduit $avis)
    {
        return $this->changerStatut($request, $avis, AvisProduit::STATUT_REFUSE, 'Avis refusé.');
    }

    public function repondre(Request $request, AvisProduit $avis)
    {
        $data = $request->validate([
            'reponse' => 'required|string|max:1000',
        ]);

        $avis->update([
            'reponse_proprietaire' => $data['reponse'],
            'reponse_le' => now(),
        ]);

        $this->oublierCache($avis);

        if ($request->expectsJson()) {
            return response()->json(FragmentPage::charge(
                'dashboard.boutique.avis._contenu',
                $this->donnees($request),
                'Réponse enregistrée.',
                FragmentPage::cible('avis', $avis->id)
            ));
        }

        return back()->with('success', 'Réponse enregistrée.');
    }

    public function destroy(Request $request, AvisProduit $avis)
    {
        $this->oublierCache($avis);
        $avis->delete();

        if ($request->expectsJson()) {
            return response()->json(FragmentPage::charge(
                'dashboard.boutique.avis._contenu',
                $this->donnees($request),
                'Avis supprimé.'
            ));
        }

        return back()->with('success', 'Avis supprimé.');
    }

    private function changerStatut(Request $request, AvisProduit $avis, string $statut, string $message)
    {
        $avis->update([
            'statut' => $statut,
            'moderateur_id' => auth()->id(),
        ]);

        $this->oublierCache($avis);

        if ($request->expectsJson()) {
            return response()->json(FragmentPage::charge(
                'dashboard.boutique.avis._contenu',
                $this->donnees($request),
                $message,
                FragmentPage::cible('avis', $avis->id)
            ));
        }

        return back()->with('success', $message);
    }

    /**
     * Badge du menu latéral : recalculé immédiatement après une modération.
     * (La vitrine, elle, inclut `max(avis_produits.updated_at)` dans sa clé.)
     */
    private function oublierCache(AvisProduit $avis): void
    {
        Cache::forget('sidebar_avis_attente_' . $avis->institut_id);
    }

    /** @return array<string, mixed> */
    private function donnees(Request $request): array
    {
        $institutId = session('current_institut_id', auth()->user()?->institut_id);

        $statut = $request->input('statut', AvisProduit::STATUT_EN_ATTENTE);

        $query = AvisProduit::withoutGlobalScopes()
            ->with(['produit', 'commande'])
            ->where('institut_id', $institutId)
            ->orderByDesc('created_at');

        if (in_array($statut, [AvisProduit::STATUT_EN_ATTENTE, AvisProduit::STATUT_PUBLIE, AvisProduit::STATUT_REFUSE], true)) {
            $query->where('statut', $statut);
        } elseif ($statut === 'tous') {
            $statut = 'tous';
        } else {
            $statut = AvisProduit::STATUT_EN_ATTENTE;
            $query->where('statut', $statut);
        }

        if ($request->filled('search')) {
            $recherche = $request->search;
            $query->where(function ($q) use ($recherche) {
                $q->where('auteur_nom', 'like', "%{$recherche}%")
                    ->orWhere('commentaire', 'like', "%{$recherche}%")
                    ->orWhereHas('produit', fn ($p) => $p->where('nom', 'like', "%{$recherche}%"));
            });
        }

        $avis = $query->paginate(20)->withQueryString();

        $compteurs = AvisProduit::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->selectRaw('statut, COUNT(*) as total')
            ->groupBy('statut')
            ->pluck('total', 'statut');

        return [
            'avis' => $avis,
            'compteurs' => $compteurs,
            'statutActif' => $statut,
        ];
    }
}
