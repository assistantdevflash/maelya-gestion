<?php

namespace App\Http\Controllers\Dashboard\Sport;

use App\Http\Controllers\Controller;
use App\Models\SportFormule;
use App\Models\SportMembre;
use App\Models\SportPassage;
use App\Services\SportService;
use Illuminate\Http\Request;

/** Accueil de la salle : pointage des entrées du jour et encaissement. */
class SportPassageController extends Controller
{
    public function index(Request $request)
    {
        $membres = SportMembre::actifs()
            ->with('client')
            ->orderByDesc('date_inscription')
            ->limit(12)
            ->get();

        $passages = SportPassage::query()
            ->with(['membre.client', 'abonnement'])
            ->whereDate('date_entree', now()->toDateString())
            ->orderByDesc('date_entree')
            ->get();

        $formules = SportFormule::actives()->orderBy('ordre')->orderBy('prix')->get();
        $prixSeance = app(SportService::class)->prixSeanceUnite((string) session('current_institut_id', $request->user()->institut_id));

        $recetteJour = (int) $passages->whereNull('annule_le')->sum('montant_paye');
        $enAttente = (int) $passages->whereNull('annule_le')->sum(fn (SportPassage $p) => $p->montant_restant);

        return view('dashboard.sport.accueil', compact('membres', 'passages', 'formules', 'prixSeance', 'recetteJour', 'enAttente'));
    }

    public function store(Request $request, SportService $service)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'uuid'],
            'abonnement_id' => ['nullable', 'uuid'],
            'montant' => ['nullable', 'integer', 'min:0'],
            'mode' => ['nullable', 'in:cash,mobile_money,carte'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $membre = SportMembre::findOrFail($data['membre_id']);

        try {
            $passage = $service->pointer($membre, $data, $request->user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $passage->type === 'abonnement'
            ? 'Entrée pointée : abonnement '.$passage->abonnement?->libelle.'.'
            : 'Séance à l’unité : '.number_format($passage->montant, 0, ',', ' ').' F à encaisser.';

        return back()->with('success', $message);
    }

    public function paiement(Request $request, SportPassage $passage, SportService $service)
    {
        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
            'mode' => ['required', 'in:cash,mobile_money,carte'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $vente = $service->encaisserPassage(
                $passage,
                (int) $data['montant'],
                $data['mode'],
                $data['reference'] ?? null,
                $request->user()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Encaissement enregistré (vente '.$vente->numero.').');
    }

    public function annuler(SportPassage $passage, SportService $service)
    {
        try {
            $service->annulerPassage($passage);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Passage annulé.');
    }
}
