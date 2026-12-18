<?php

namespace App\Http\Controllers\Dashboard\Lavage;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Client;
use App\Models\LavageAbonnement;
use App\Models\LavageCategorieVehicule;
use App\Models\LavagePassage;
use App\Models\LavageVehicule;
use App\Models\Prestation;
use App\Models\User;
use App\Models\Vente;
use App\Services\LavageService;
use App\Support\FragmentPage;
use App\Services\LavageTicketPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class LavagePassageController extends Controller
{
    public function __construct(private LavageService $service) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        $statut = $request->input('statut');
        $date = $request->input('date');
        $institutId = Auth::user()->currentInstitutId();

        $stats = [
            'en_attente' => LavagePassage::enAttente()->count(),
            'en_cours' => LavagePassage::enCours()->count(),
            'termines_jour' => LavagePassage::termines()->duJour()->count(),
            'recette_jour' => (int) Vente::query()
                ->whereNotNull('lavage_passage_id')
                ->whereDate('created_at', now()->toDateString())
                ->sum('total'),
            'impayes' => LavagePassage::impayes()->count(),
        ];

        $passages = LavagePassage::query()
            ->with(['client', 'vehicule', 'employe', 'user'])
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($date, fn ($q) => $q->whereDate('date_passage', $date))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('numero', 'like', "%{$search}%")
                        ->orWhere('code_suivi', 'like', "%{$search}%")
                        ->orWhereHas('vehicule', fn ($q3) => $q3->where('plaque', 'like', '%'.$search.'%'))
                        ->orWhereHas('client', fn ($q3) => $q3->recherche($search));
                });
            })
            ->latest('date_passage')
            ->paginate(20)
            ->withQueryString();

        return view('dashboard.lavage.passages.index', compact(
            'passages', 'stats', 'search', 'statut', 'date', 'institutId'
        ));
    }

    public function create()
    {
        $prestations = $this->prestations();
        $employes = $this->employes();
        $categoriesVehicule = $this->categoriesVehicule();
        $prixLibre = in_array(Auth::user()->role, ['admin', 'gerant'], true);

        return view('dashboard.lavage.passages.create', compact('prestations', 'employes', 'categoriesVehicule', 'prixLibre'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'uuid'],
            'client_nom' => ['nullable', 'string', 'max:100'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'vehicule_id' => ['nullable', 'uuid'],
            'vehicule_plaque' => ['nullable', 'string', 'max:20', 'required_without:vehicule_id'],
            'vehicule_marque' => ['nullable', 'string', 'max:50'],
            'vehicule_modele' => ['nullable', 'string', 'max:50'],
            'vehicule_couleur' => ['nullable', 'string', 'max:30'],
            'vehicule_type' => ['nullable', 'string', 'max:20'],
            'categorie_vehicule_id' => ['nullable', 'uuid'],
            'employe_id' => ['nullable', 'uuid'],
            'abonnement_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Un lavage réglé par un carnet n'a pas besoin de formule : elle est
            // déduite du carnet côté service.
            'lignes' => ['nullable', 'array'],
            'lignes.*.prestation_id' => ['required', 'uuid'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1', 'max:99'],
            'lignes.*.prix_unitaire' => ['nullable', 'integer', 'min:0'],
            'lignes.*.observations' => ['nullable', 'string', 'max:500'],
            'montant_paye' => ['nullable', 'integer', 'min:0'],
            'mode_paiement' => ['nullable', 'in:cash,mobile_money,carte'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
        ]);

        $institutId = Auth::user()->currentInstitutId();

        if (! empty($data['client_id'])) {
            $clientExiste = Client::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->where('id', $data['client_id'])
                ->exists();

            if (! $clientExiste) {
                throw ValidationException::withMessages([
                    'client_id' => 'Le client sélectionné est introuvable.',
                ]);
            }
        }

        $lignes = $data['lignes'] ?? [];

        if ($lignes === [] && empty($data['abonnement_id'])) {
            throw ValidationException::withMessages([
                'lignes' => 'Sélectionnez au moins une formule.',
            ]);
        }

        $prestationIds = collect($lignes)->pluck('prestation_id')->unique();

        $valides = Prestation::withoutGlobalScopes()
            ->with('lavagePrix')
            ->where('institut_id', $institutId)
            ->whereIn('id', $prestationIds)
            ->get(['id', 'prix']);

        if ($valides->count() !== $prestationIds->count()) {
            throw ValidationException::withMessages([
                'lignes' => 'Une formule sélectionnée est introuvable pour cet établissement.',
            ]);
        }

        // La catégorie du véhicule détermine le prix : celle de la fiche
        // existante prime sur la saisie du formulaire.
        $categorieId = $data['categorie_vehicule_id'] ?? null;

        if (! empty($data['vehicule_id'])) {
            $vehiculeExistant = LavageVehicule::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->find($data['vehicule_id']);

            $categorieId = $vehiculeExistant?->categorie_vehicule_id ?? $categorieId;
        }

        if ($categorieId !== null) {
            $categorieValide = LavageCategorieVehicule::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->where('id', $categorieId)
                ->exists();

            if (! $categorieValide) {
                throw ValidationException::withMessages([
                    'categorie_vehicule_id' => 'La catégorie de véhicule est introuvable.',
                ]);
            }
        }

        $prixLibre = in_array(Auth::user()->role, ['admin', 'gerant'], true);

        $total = collect($lignes)->sum(function ($ligne) use ($valides, $categorieId, $prixLibre) {
            $prestation = $valides->firstWhere('id', $ligne['prestation_id']);

            return (int) $ligne['quantite'] * $this->service->prixUnitaire(
                $prestation,
                $categorieId,
                $ligne['prix_unitaire'] ?? null,
                $prixLibre
            );
        });

        if (empty($data['abonnement_id']) && (int) ($data['montant_paye'] ?? 0) > $total) {
            throw ValidationException::withMessages([
                'montant_paye' => 'Le montant encaissé ne peut pas dépasser le total du lavage.',
            ]);
        }

        try {
            $passage = $this->service->creerPassage($data, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('dashboard.lavage.passages.show', $passage)
            ->with('success', 'Lavage '.$passage->numero.' enregistré.');
    }

    public function show(LavagePassage $passage)
    {
        return view('dashboard.lavage.passages.show', self::donneesShow($passage));
    }

    /**
     * Variables de la fiche d'un passage (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donneesShow(LavagePassage $passage): array
    {
        $passage->load([
            'lignes.prestation', 'client', 'vehicule', 'user', 'employe',
            'statuts.user', 'ventes', 'abonnement', 'annulePar',
        ]);

        $ticketUrl = URL::signedRoute('lavage.ticket.public', ['passage' => $passage->id]);
        $suiviUrl = URL::signedRoute('lavage.suivi.public', ['passage' => $passage->id]);
        $employes = app(self::class)->employes();

        return compact('passage', 'ticketUrl', 'suiviUrl', 'employes');
    }

    /**
     * Fragment de la page d'origine : file d'attente (`?fragment=file`) ou
     * fiche du passage (par défaut).
     */
    private function fragment(Request $request, LavagePassage $passage, string $message): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        if ($request->input('fragment') === 'file') {
            return response()->json(FragmentPage::charge('dashboard.lavage._file', LavageFileController::donnees(), $message));
        }

        return response()->json(FragmentPage::charge('dashboard.lavage.passages._show', self::donneesShow($passage->fresh()), $message));
    }

    public function changerStatut(Request $request, LavagePassage $passage)
    {
        $data = $request->validate([
            'statut' => ['required', 'string', 'in:en_cours,termine'],
            'employe_id' => ['nullable', 'uuid'],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->changerStatut(
                $passage,
                $data['statut'],
                Auth::user(),
                $data['commentaire'] ?? null,
                $data['employe_id'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? FragmentPage::refus($e->getMessage()) : back()->with('error', $e->getMessage());
        }

        return $this->fragment($request, $passage, 'Statut mis à jour.');
    }

    public function payer(Request $request, LavagePassage $passage)
    {
        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
            'mode_paiement' => ['required', 'in:cash,mobile_money,carte'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->service->encaisser(
                $passage,
                (int) $data['montant'],
                $data['mode_paiement'],
                $data['reference_paiement'] ?? null,
                Auth::user()
            );
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? FragmentPage::refus($e->getMessage()) : back()->with('error', $e->getMessage());
        }

        return $this->fragment($request, $passage, 'Encaissement enregistré.');
    }

    public function annuler(Request $request, LavagePassage $passage)
    {
        $data = $request->validate([
            'motif_annulation' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->annuler($passage, Auth::user(), $data['motif_annulation'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? FragmentPage::refus($e->getMessage()) : back()->with('error', $e->getMessage());
        }

        return $this->fragment($request, $passage, 'Lavage annulé.');
    }

    public function ticket(LavagePassage $passage, LavageTicketPdfService $pdf)
    {
        $passage->loadMissing('lignes', 'client', 'vehicule', 'institut', 'user', 'employe');

        return $pdf->reponse($passage);
    }

    public function rechercheClients(Request $request)
    {
        $terme = trim((string) $request->input('q', ''));

        $clients = Client::query()
            ->where('actif', true)
            ->when($terme !== '', fn ($q) => $q->recherche($terme))
            ->orderBy('prenom')
            ->orderBy('nom')
            ->limit(10)
            ->get(['id', 'prenom', 'nom', 'raison_sociale', 'type_client', 'telephone'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'nom' => $c->nom_complet,
                'telephone' => $c->telephone,
            ]);

        return response()->json($clients);
    }

    /**
     * Recherche de véhicules par plaque. Renvoie aussi le carnet utilisable
     * pour permettre de l'utiliser directement à la création du lavage.
     */
    public function rechercheVehicules(Request $request)
    {
        $terme = trim((string) $request->input('q', ''));

        $terme = \App\Support\PlaqueCiv::normaliser($terme);

        $vehicules = LavageVehicule::query()
            ->with(['client:id,prenom,nom,type_client,raison_sociale', 'categorieVehicule:id,nom'])
            ->when($terme !== '', fn ($q) => $q->recherche($terme))
            ->orderBy('plaque')
            ->limit(10)
            ->get()
            ->map(function (LavageVehicule $v) {
                $abonnement = LavageAbonnement::query()
                    ->where('vehicule_id', $v->id)
                    ->utilisables()
                    ->orderBy('achete_le')
                    ->first();

                return [
                    'id' => $v->id,
                    'plaque' => $v->plaque,
                    'plaque_formatee' => $v->plaque_formatee,
                    'description' => $v->description,
                    'marque' => $v->marque,
                    'modele' => $v->modele,
                    'type_vehicule' => $v->type_vehicule,
                    'categorie_vehicule_id' => $v->categorie_vehicule_id,
                    'categorie' => $v->categorie_label,
                    'couleur' => $v->couleur,
                    'client' => $v->client?->nom_complet,
                    'abonnement' => $abonnement ? [
                        'id' => $abonnement->id,
                        'libelle' => $abonnement->libelle,
                        'solde' => $abonnement->solde,
                    ] : null,
                ];
            })
            ->values();

        return response()->json($vehicules);
    }

    private function prestations()
    {
        $categorie = CategoriePrestation::query()
            ->where('nom', (string) config('modules-metier.lavage_auto.categorie_prestation', 'Lavage auto'))
            ->first();

        return Prestation::query()
            ->with(['categorie', 'lavagePrix'])
            ->where('actif', true)
            ->when($categorie, fn ($q) => $q->where('categorie_id', $categorie->id))
            ->orderBy('nom')
            ->get();
    }

    /**
     * Catégories de véhicule de l'établissement (prix des formules).
     */
    private function categoriesVehicule()
    {
        return LavageCategorieVehicule::query()
            ->actif()
            ->ordonne()
            ->get(['id', 'nom']);
    }

    /**
     * Laveurs affectables : les membres actifs de l'établissement.
     */
    private function employes()
    {
        return User::query()
            ->where('institut_id', Auth::user()->currentInstitutId())
            ->where('actif', true)
            ->whereIn('role', ['employe', 'gerant', 'admin'])
            ->orderBy('prenom')
            ->get(['id', 'prenom', 'nom_famille', 'role']);
    }
}
