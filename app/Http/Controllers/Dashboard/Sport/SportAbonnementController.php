<?php

namespace App\Http\Controllers\Dashboard\Sport;

use App\Http\Controllers\Controller;
use App\Models\SportAbonnement;
use App\Models\SportFormule;
use App\Models\SportMembre;
use App\Services\SportAbonnementPdfService;
use App\Services\SportService;
use Illuminate\Http\Request;

/** Souscriptions : liste, souscription, encaissement, renouvellement, annulation. */
class SportAbonnementController extends Controller
{
    public function index(Request $request)
    {
        $recherche = trim((string) $request->input('q'));
        $statut = $request->input('statut', 'en_cours');

        $abonnements = SportAbonnement::query()
            ->with(['membre.client', 'formule'])
            ->when($statut === 'en_cours', fn ($q) => $q->where('statut', 'actif'))
            ->when($statut === 'impayes', fn ($q) => $q->whereColumn('montant_paye', '<', 'montant_total')->where('statut', '!=', 'annule'))
            ->when(in_array($statut, ['actif', 'suspendu', 'expire', 'annule'], true), fn ($q) => $q->where('statut', $statut))
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(function ($sous) use ($recherche) {
                    $sous->where('libelle', 'like', "%{$recherche}%")
                        ->orWhereHas('membre', function ($membre) use ($recherche) {
                            $membre->where('numero', 'like', "%{$recherche}%")
                                ->orWhereHas('client', function ($client) use ($recherche) {
                                    $client->where('nom', 'like', "%{$recherche}%")
                                        ->orWhere('prenom', 'like', "%{$recherche}%")
                                        ->orWhere('telephone', 'like', "%{$recherche}%");
                                });
                        });
                });
            })
            ->orderByDesc('date_debut')
            ->paginate(20)
            ->withQueryString();

        return view('dashboard.sport.abonnements.index', compact('abonnements', 'recherche', 'statut'));
    }

    /**
     * Écran de souscription : choix du membre, de la formule puis du mode de
     * paiement (comptant, partiel ou échelonné via la feature `credits`).
     */
    public function create(Request $request)
    {
        $formules = SportFormule::actives()->orderBy('ordre')->orderBy('prix')->get();

        $membre = $request->filled('membre')
            ? SportMembre::with('client')->find($request->input('membre'))
            : null;

        $abonnementsEnCours = $membre?->abonnementsValides() ?? collect();
        $abonnementActif = $abonnementsEnCours->first();

        return view('dashboard.sport.abonnements.create', compact(
            'formules', 'membre', 'abonnementActif', 'abonnementsEnCours'
        ));
    }

    public function store(Request $request, SportService $service)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'uuid'],
            'formule_id' => ['required', 'uuid'],
            'paiement_mode' => ['required', 'in:comptant,partiel,echelonne'],
            'montant_verse' => ['nullable', 'integer', 'min:0'],
            'nb_echeances' => ['nullable', 'integer', 'min:2', 'max:36'],
            'frequence' => ['nullable', 'in:mensuelle,hebdomadaire'],
            'mode' => ['nullable', 'in:cash,mobile_money,carte'],
            'reference' => ['nullable', 'string', 'max:120'],
            'date_debut' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'forcer_plafond' => ['nullable', 'boolean'],
        ]);

        $membre = SportMembre::findOrFail($data['membre_id']);
        $formule = SportFormule::findOrFail($data['formule_id']);

        try {
            $abonnement = $service->souscrire($membre, $formule, $data, $request->user());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('dashboard.sport.abonnements.show', $abonnement)
            ->with('success', 'Abonnement « '.$abonnement->libelle.' » enregistré pour '.$membre->numero.'.');
    }

    public function show(SportAbonnement $abonnement)
    {
        $abonnement->load(['membre.client', 'formule', 'credit.echeances', 'credit.paiements', 'vente']);

        $passages = $abonnement->passages()->latest('date_entree')->limit(30)->get();

        return view('dashboard.sport.abonnements.show', compact('abonnement', 'passages'));
    }

    /** Fiche A4 remise au membre (imprimable ou téléchargeable). */
    public function fiche(SportAbonnement $abonnement, SportAbonnementPdfService $pdf)
    {
        return $pdf->reponse($abonnement);
    }

    public function paiement(Request $request, SportAbonnement $abonnement, SportService $service)
    {
        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
            'mode' => ['required', 'in:cash,mobile_money,carte'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $vente = $service->encaisserAbonnement(
                $abonnement,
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

    public function renouveler(Request $request, SportAbonnement $abonnement, SportService $service)
    {
        $data = $request->validate([
            'paiement_mode' => ['required', 'in:comptant,partiel,echelonne'],
            'montant_verse' => ['nullable', 'integer', 'min:0'],
            'nb_echeances' => ['nullable', 'integer', 'min:2', 'max:36'],
            'frequence' => ['nullable', 'in:mensuelle,hebdomadaire'],
            'mode' => ['nullable', 'in:cash,mobile_money,carte'],
            'forcer_plafond' => ['nullable', 'boolean'],
        ]);

        try {
            $nouveau = $service->renouveler($abonnement, $data, $request->user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('dashboard.sport.abonnements.show', $nouveau)
            ->with('success', 'Abonnement renouvelé jusqu’au '.($nouveau->date_fin?->format('d/m/Y') ?? '—').'.');
    }

    public function basculer(SportAbonnement $abonnement, SportService $service)
    {
        try {
            $service->basculerStatut($abonnement);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $abonnement->statut === 'actif' ? 'Abonnement réactivé.' : 'Abonnement suspendu.');
    }

    public function annuler(SportAbonnement $abonnement, SportService $service)
    {
        $service->annulerAbonnement($abonnement);

        return back()->with('success', 'Abonnement annulé.');
    }
}
