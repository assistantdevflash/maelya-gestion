<?php

namespace App\Http\Controllers\Dashboard\Pressing;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Client;
use App\Models\PressingCategorieTarif;
use App\Models\PressingDepot;
use App\Models\Prestation;
use App\Services\PressingService;
use App\Support\FragmentPage;
use App\Services\PressingTicketPdfService;
use App\Support\TarificationPressing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class PressingDepotController extends Controller
{
    public function __construct(private PressingService $service) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        $statut = $request->input('statut');
        $date = $request->input('date');

        $stats = [
            'en_cours' => PressingDepot::enCours()->count(),
            'prets' => PressingDepot::prets()->count(),
            'retraits_jour' => PressingDepot::retraitsDuJour()->count(),
            'impayes' => PressingDepot::impayes()->count(),
        ];

        $depots = PressingDepot::query()
            ->with(['client', 'user'])
            ->withSum('lignes as nb_pieces', 'quantite')
            ->withSum('lignes as nb_retirees', 'quantite_retiree')
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($date, fn ($q) => $q->whereDate('date_depot', $date))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('numero', 'like', "%{$search}%")
                        ->orWhere('code_retrait', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($q3) => $q3->recherche($search));
                });
            })
            ->latest('date_depot')
            ->paginate(20)
            ->withQueryString();

        return view('dashboard.pressing.depots.index', compact('depots', 'stats', 'search', 'statut', 'date'));
    }

    public function create()
    {
        // Si la catégorie « Pressing » existe, on ne propose que ses tarifs :
        // un pressing n'a pas besoin de voir les prestations d'un salon.
        $categoriePressing = CategoriePrestation::query()
            ->where('nom', (string) config('modules-metier.pressing.categorie_prestation', 'Pressing'))
            ->first();

        $prestations = Prestation::query()
            ->with(['categorie', 'pressingPrix'])
            ->where('actif', true)
            ->when($categoriePressing, fn ($q) => $q->where('categorie_id', $categoriePressing->id))
            ->orderBy('nom')
            ->get();

        $categoriesTarif = PressingCategorieTarif::query()
            ->actif()
            ->ordonne()
            ->get(['id', 'nom', 'code', 'prix']);

        return view('dashboard.pressing.depots.create', compact('prestations', 'categoriesTarif'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'uuid'],
            'client_nom' => ['nullable', 'string', 'max:100', 'required_with:client_telephone'],
            'client_telephone' => ['nullable', 'string', 'max:30', 'required_with:client_nom'],
            'date_retrait_prevue' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Code de réduction ou avoir appliqué au dépôt (facultatif).
            'code_reduction' => ['nullable', 'string', 'max:50'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.prestation_id' => ['nullable', 'uuid'],
            'lignes.*.designation' => ['required', 'string', 'max:150'],
            'lignes.*.type_piece' => ['nullable', 'string', 'max:50'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1', 'max:999'],
            // Facultatif : à défaut, le prix se compose des services cochés.
            'lignes.*.prix_unitaire' => ['nullable', 'integer', 'min:0'],
            'lignes.*.options' => ['nullable', 'array'],
            'lignes.*.observations' => ['nullable', 'string', 'max:500'],
            'montant_paye' => ['nullable', 'integer', 'min:0'],
            'mode_paiement' => ['nullable', 'in:cash,mobile_money,carte'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
        ]);

        if (! empty($data['client_id'])) {
            $clientExiste = Client::withoutGlobalScopes()
                ->where('institut_id', Auth::user()->currentInstitutId())
                ->where('id', $data['client_id'])
                ->exists();

            if (! $clientExiste) {
                throw ValidationException::withMessages([
                    'client_id' => 'Le client sélectionné est introuvable.',
                ]);
            }
        }

        $prestationIds = collect($data['lignes'])
            ->pluck('prestation_id')
            ->filter()
            ->unique();

        if ($prestationIds->isNotEmpty()) {
            $valides = Prestation::withoutGlobalScopes()
                ->where('institut_id', Auth::user()->currentInstitutId())
                ->whereIn('id', $prestationIds)
                ->pluck('id');

            if ($valides->count() !== $prestationIds->count()) {
                throw ValidationException::withMessages([
                    'lignes' => 'Un tarif sélectionné est introuvable pour cet établissement.',
                ]);
            }
        }

        $institutId = Auth::user()->currentInstitutId();

        // Prix laissé vide : il se compose des services cochés (grille du tarif,
        // puis prix par défaut de chaque catégorie de prestation).
        $data['lignes'] = collect($data['lignes'])->map(function ($ligne) use ($institutId) {
            if (! isset($ligne['prix_unitaire'])) {
                $ligne['prix_unitaire'] = TarificationPressing::prixUnitaire(
                    $ligne['prestation_id'] ?? null,
                    (array) ($ligne['options'] ?? []),
                    $institutId
                );
            }

            return $ligne;
        })->all();

        $total = collect($data['lignes'])->sum(
            fn ($ligne) => (int) $ligne['quantite'] * (int) $ligne['prix_unitaire']
        );

        if (! empty($data['code_reduction'])) {
            try {
                $code = $this->service->resoudreCodeReduction(
                    $data['code_reduction'],
                    (int) $total,
                    $data['client_id'] ?? null,
                    $institutId
                );
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['code_reduction' => $e->getMessage()]);
            }

            $total = max(0, $total - $code->calculerRemise((int) $total));
        }

        if ((int) ($data['montant_paye'] ?? 0) > $total) {
            throw ValidationException::withMessages([
                'montant_paye' => 'Le montant encaissé ne peut pas dépasser le total du dépôt.',
            ]);
        }

        try {
            $depot = $this->service->creerDepot($data, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('dashboard.pressing.depots.show', $depot)
            ->with('success', 'Dépôt '.$depot->numero.' créé avec succès.');
    }

    public function show(PressingDepot $depot)
    {
        return view('dashboard.pressing.depots.show', self::donneesShow($depot));
    }

    /**
     * Variables de la fiche d'un dépôt (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donneesShow(PressingDepot $depot): array
    {
        $depot->load(['lignes.prestation', 'client', 'user', 'statuts.user', 'retraits.user', 'ventes', 'annulePar']);

        $ticketUrl = URL::signedRoute('pressing.ticket.public', ['depot' => $depot->id]);
        $suiviUrl = URL::signedRoute('pressing.suivi.public', ['depot' => $depot->id]);

        return compact('depot', 'ticketUrl', 'suiviUrl');
    }

    /**
     * Fragment de la page d'origine : retraits du jour (`?fragment=retraits`)
     * ou fiche du dépôt (par défaut).
     */
    private function fragment(Request $request, PressingDepot $depot, string $message): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        if ($request->input('fragment') === 'retraits') {
            return response()->json(FragmentPage::charge('dashboard.pressing._retraits', PressingRetraitController::donnees(), $message));
        }

        return response()->json(FragmentPage::charge('dashboard.pressing.depots._show', self::donneesShow($depot->fresh()), $message));
    }

    public function changerStatut(Request $request, PressingDepot $depot)
    {
        $data = $request->validate([
            'statut' => ['required', 'string', 'in:en_traitement,pret'],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->changerStatut($depot, $data['statut'], Auth::user(), $data['commentaire'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? FragmentPage::refus($e->getMessage()) : back()->with('error', $e->getMessage());
        }

        return $this->fragment($request, $depot, 'Statut mis à jour : '.(PressingDepot::STATUTS[$data['statut']] ?? $data['statut']).'.');
    }

    /**
     * Retrait total ou partiel : le formulaire coche les articles remis au
     * client, avec une quantité ajustable par ligne.
     */
    public function retirer(Request $request, PressingDepot $depot)
    {
        $data = $request->validate([
            'selection' => ['required', 'array', 'min:1'],
            'selection.*' => ['accepted'],
            'quantites' => ['nullable', 'array'],
            'quantites.*' => ['integer', 'min:1'],
        ], [
            'selection.required' => 'Sélectionnez au moins un article à retirer.',
            'selection.min' => 'Sélectionnez au moins un article à retirer.',
        ]);

        $lignes = [];

        foreach (array_keys($data['selection']) as $ligneId) {
            $lignes[$ligneId] = (int) ($data['quantites'][$ligneId] ?? 0);
        }

        try {
            $this->service->retirerPartiellement($depot, $lignes, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? FragmentPage::refus($e->getMessage()) : back()->with('error', $e->getMessage());
        }

        $depot->refresh();

        return $this->fragment($request, $depot, $depot->statut === 'retire'
            ? 'Retrait complet enregistré.'
            : 'Retrait partiel enregistré : '.$depot->total_restant.' pièce(s) restante(s).');
    }

    public function payer(Request $request, PressingDepot $depot)
    {
        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
            'mode_paiement' => ['required', 'in:cash,mobile_money,carte'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->service->encaisser(
                $depot,
                (int) $data['montant'],
                $data['mode_paiement'],
                $data['reference_paiement'] ?? null,
                Auth::user()
            );
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? FragmentPage::refus($e->getMessage()) : back()->with('error', $e->getMessage());
        }

        return $this->fragment($request, $depot, 'Encaissement enregistré.');
    }

    public function annuler(Request $request, PressingDepot $depot)
    {
        $data = $request->validate([
            'motif_annulation' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->annuler($depot, Auth::user(), $data['motif_annulation'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson() ? FragmentPage::refus($e->getMessage()) : back()->with('error', $e->getMessage());
        }

        return $this->fragment($request, $depot, 'Dépôt annulé. Les encaissements éventuels ont été transformés en avoir.');
    }

    public function ticket(PressingDepot $depot, PressingTicketPdfService $pdf)
    {
        $depot->loadMissing('lignes', 'client', 'institut', 'user');

        return $pdf->reponse($depot);
    }

    /**
     * Recherche de clients pour le formulaire de dépôt.
     *
     * On ne réutilise pas la route de la caisse : elle est protégée par la
     * feature `clients`, alors qu'un pressing doit pouvoir créer un dépôt même
     * sur un plan sans fichier client.
     */
    public function rechercheClients(Request $request)
    {
        $terme = trim((string) $request->input('q', ''));

        $clients = Client::query()
            ->where('actif', true)
            ->when($terme !== '', fn ($q) => $q->recherche($terme))
            ->orderBy('prenom')
            ->orderBy('nom')
            ->limit(15)
            ->get();

        return response()->json(
            $clients->map(fn (Client $client) => [
                'id' => $client->id,
                'nom' => $client->nom_affichage,
                'telephone' => $client->telephone ?? '',
            ])->values()
        );
    }

    /**
     * Vérifie un code de réduction (ou un avoir) pour un total donné.
     *
     * Même logique que la caisse, mais adossée au module pressing : elle ne
     * dépend pas de la feature de plan `caisse_code_promo`.
     */
    public function validerCodeReduction(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'total' => ['required', 'integer', 'min:0'],
            'client_id' => ['nullable', 'uuid'],
        ]);

        try {
            $code = $this->service->resoudreCodeReduction(
                $data['code'],
                (int) $data['total'],
                $data['client_id'] ?? null,
                Auth::user()->currentInstitutId()
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $remise = $code->calculerRemise((int) $data['total']);

        return response()->json([
            'id' => $code->id,
            'code' => $code->code,
            'libelle' => $code->libelleRemise(),
            'type' => $code->type,
            'valeur' => (int) $code->valeur,
            'plafond' => $code->plafond_remise,
            'remise' => $remise,
            'total' => max(0, (int) $data['total'] - $remise),
            'description' => $code->description,
        ]);
    }
}
