<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Services\RestaurantService;
use Illuminate\Support\Facades\Auth;

/**
 * Écran Cuisine (KDS) : les plats à préparer, du plus ancien au plus récent.
 *
 * L'écran est destiné à rester affiché : il se rafraîchit toutes les 30 s.
 */
class RestaurantCuisineController extends Controller
{
    public function index()
    {
        $lignes = RestaurantCommandeLigne::query()
            ->whereIn('statut', ['en_preparation', 'pret'])
            ->whereHas('commande', fn ($q) => $q->whereIn('statut', ['en_cours', 'servie']))
            ->with(['commande.tableSalle', 'commande.user'])
            ->orderBy('envoye_le')
            ->orderBy('created_at')
            ->get()
            ->groupBy('commande_id');

        return view('dashboard.restaurant.cuisine', compact('lignes'));
    }

    public function statut(RestaurantCommandeLigne $ligne, RestaurantService $service)
    {
        $statut = request()->validate([
            'statut' => ['required', 'in:en_preparation,pret'],
        ])['statut'];

        try {
            $service->changerStatutLigne($ligne, $statut, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    public function commandePrete(RestaurantCommande $commande, RestaurantService $service)
    {
        foreach ($commande->lignes()->where('statut', 'en_preparation')->get() as $ligne) {
            $service->changerStatutLigne($ligne, 'pret', Auth::user());
        }

        return back()->with('success', 'Commande '.$commande->numero.' prête.');
    }
}
