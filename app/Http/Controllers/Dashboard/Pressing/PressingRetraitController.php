<?php

namespace App\Http\Controllers\Dashboard\Pressing;

use App\Http\Controllers\Controller;
use App\Models\PressingDepot;

class PressingRetraitController extends Controller
{
    public function index()
    {
        return view('dashboard.pressing.retraits', self::donnees());
    }

    /**
     * Variables de la page « Retraits du jour » (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(): array
    {
        $depots = PressingDepot::retraitsDuJour()
            ->with(['client', 'user', 'lignes'])
            ->withSum('lignes as nb_pieces', 'quantite')
            ->withSum('lignes as nb_retirees', 'quantite_retiree')
            ->orderBy('date_retrait_prevue')
            ->orderBy('created_at')
            ->get();

        $enRetard = $depots->filter(fn (PressingDepot $depot) => $depot->est_en_retard)->values();
        $aujourdhui = $depots->reject(fn (PressingDepot $depot) => $depot->est_en_retard)->values();

        return compact('enRetard', 'aujourdhui');
    }
}
