<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Services\RestaurantService;
use App\Support\FragmentCuisine;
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
        return view('dashboard.restaurant.cuisine', FragmentCuisine::donnees());
    }

    public function statut(\Illuminate\Http\Request $request, RestaurantCommandeLigne $ligne, RestaurantService $service)
    {
        $statut = $request->validate([
            'statut' => ['required', 'in:en_preparation,pret'],
        ])['statut'];

        try {
            $service->changerStatutLigne($ligne, $statut, Auth::user());
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(FragmentCuisine::charge());
        }

        return back();
    }

    public function commandePrete(\Illuminate\Http\Request $request, RestaurantCommande $commande, RestaurantService $service)
    {
        foreach ($commande->lignes()->where('statut', 'en_preparation')->get() as $ligne) {
            $service->changerStatutLigne($ligne, 'pret', Auth::user());
        }

        $message = 'Commande '.$commande->numero.' prête.';

        if ($request->expectsJson()) {
            return response()->json(FragmentCuisine::charge($message));
        }

        return back()->with('success', $message);
    }
}
