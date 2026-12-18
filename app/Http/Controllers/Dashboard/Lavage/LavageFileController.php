<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\LavagePassage;

/**
 * File d'attente du jour : les véhicules présents ou en cours de lavage.
 */
class LavageFileController extends Controller
{
    public function index()
    {
        return view('dashboard.lavage.file', self::donnees());
    }

    /**
     * Variables de la file d'attente (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donnees(): array
    {
        $passages = LavagePassage::query()
            ->whereIn('statut', ['en_attente', 'en_cours'])
            ->whereDate('date_passage', now()->toDateString())
            ->with(['client', 'vehicule', 'employe'])
            ->orderByRaw("CASE statut WHEN 'en_cours' THEN 0 ELSE 1 END")
            ->orderBy('date_passage')
            ->get();

        $enCours = $passages->where('statut', 'en_cours')->values();
        $enAttente = $passages->where('statut', 'en_attente')->values();

        return compact('enCours', 'enAttente');
    }
}
