<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Client;
use App\Models\Prestation;
use App\Models\Produit;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Models\RestaurantTable;
use App\Models\Vente;
use App\Services\RestaurantService;
use App\Services\RestaurantTicketPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RestaurantCommandeController extends Controller
{
    public function __construct(private RestaurantService $service) {}

    public function index(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        $statut = $request->input('statut');
        $date = $request->input('date');

        $commandes = RestaurantCommande::query()
            ->with(['client', 'tableSalle'])
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($date, fn ($q) => $q->whereDate('ouverte_le', $date))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('numero', 'like', "%{$search}%")
                        ->orWhereHas('tableSalle', fn ($q3) => $q3->where('nom', 'like', "%{$search}%"))
                        ->orWhereHas('client', fn ($q3) => $q3->recherche($search));
                });
            })
            ->latest('ouverte_le')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'en_cours' => RestaurantCommande::query()->enCours()->count(),
            'servies' => RestaurantCommande::query()->servies()->count(),
            'payees_jour' => RestaurantCommande::query()->payees()->duJour()->count(),
            'recette_jour' => (int) Vente::query()
                ->whereNotNull('restaurant_commande_id')
                ->whereDate('created_at', now()->toDateString())
                ->where('statut', 'validee')
                ->sum('total'),
            'tables' => RestaurantTable::query()->actives()->count(),
            'tables_occupees' => RestaurantCommande::query()
                ->ouvertes()
                ->whereNotNull('table_id')
                ->distinct()
                ->count('table_id'),
        ];

        return view('dashboard.restaurant.commandes.index', compact('commandes', 'stats', 'search', 'statut', 'date'));
    }

    public function create(Request $request)
    {
        $menuData = $this->menu();
        $tablesData = $this->tables();

        return view('dashboard.restaurant.commandes.create', [
            'menuData' => $menuData,
            'produitsData' => $this->produits(),
            'tablesData' => $tablesData,
            'tablePreselectionnee' => $request->input('table_id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);

        try {
            $commande = $this->service->ouvrirCommande($data, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('dashboard.restaurant.commandes.show', $commande)
            ->with('success', 'Commande '.$commande->numero.' ouverte.');
    }

    public function show(RestaurantCommande $commande)
    {
        $commande->load(['lignes.prestation', 'client', 'tableSalle', 'user', 'statuts.user', 'ventes']);

        return view('dashboard.restaurant.commandes.show', [
            'commande' => $commande,
            'menuData' => $this->menu(),
            'produitsData' => $this->produits(),
        ]);
    }

    /**
     * Ajoute un plat à une commande encore ouverte.
     *
     * Deux modes : un plat du menu (`prestation_id`) ou une saisie libre
     * (`designation` + `prix_unitaire`), réservée aux admin / gérant — un plat
     * du jour ou un extra ne figure pas toujours dans la carte.
     */
    public function ajouterLigne(Request $request, RestaurantCommande $commande)
    {
        $data = $request->validate([
            'prestation_id' => ['nullable', 'uuid', 'required_without_all:produit_id,designation'],
            'produit_id' => ['nullable', 'uuid', 'required_without_all:prestation_id,designation'],
            'designation' => ['nullable', 'string', 'max:150', 'required_without_all:prestation_id,produit_id'],
            'prix_unitaire' => ['nullable', 'integer', 'min:0'],
            'quantite' => ['required', 'integer', 'min:1', 'max:99'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'prestation_id.required_without_all' => 'Choisissez un plat, un produit ou saisissez une désignation.',
            'produit_id.required_without_all' => 'Choisissez un plat, un produit ou saisissez une désignation.',
            'designation.required_without_all' => 'Choisissez un plat, un produit ou saisissez une désignation.',
        ]);

        try {
            $this->service->ajouterLigne($commande, $data, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            // Un imprévu ne doit pas rester muet : on journalise et on informe.
            Log::error('Ajout de plat impossible', [
                'commande_id' => $commande->id,
                'erreur' => $e->getMessage(),
            ]);

            return back()->withInput()->with('error', "L'ajout a échoué. Réessayez ou vérifiez le menu.");
        }

        return redirect()
            ->to(route('dashboard.restaurant.commandes.show', $commande).'#articles')
            ->with('success', 'Ligne ajoutée à la commande.');
    }

    public function supprimerLigne(RestaurantCommande $commande, RestaurantCommandeLigne $ligne)
    {
        if ($ligne->commande_id !== $commande->id) {
            abort(404);
        }

        try {
            $this->service->supprimerLigne($ligne, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Ligne retirée.');
    }

    public function envoyerEnCuisine(RestaurantCommande $commande)
    {
        try {
            $nombre = $this->service->envoyerEnCuisine($commande, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            $nombre > 0
                ? $nombre.' plat(s) envoyé(s) en cuisine.'
                : 'Tous les plats sont déjà en cuisine.'
        );
    }

    /** Envoie un seul plat en cuisine (bouton sur la ligne). */
    public function envoyerLigne(RestaurantCommande $commande, RestaurantCommandeLigne $ligne)
    {
        if ($ligne->commande_id !== $commande->id) {
            abort(404);
        }

        try {
            $this->service->envoyerLigneEnCuisine($ligne, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->to(route('dashboard.restaurant.commandes.show', $commande).'#articles')
            ->with('success', '« '.$ligne->designation.' » envoyé en cuisine.');
    }

    public function servie(RestaurantCommande $commande)
    {
        try {
            $this->service->marquerServie($commande, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Commande marquée servie.');
    }

    public function payer(Request $request, RestaurantCommande $commande)
    {
        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
            'mode_paiement' => ['required', 'in:cash,mobile_money,carte'],
            'reference_paiement' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->service->encaisser(
                $commande,
                (int) $data['montant'],
                $data['mode_paiement'],
                $data['reference_paiement'] ?? null,
                Auth::user()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Encaissement enregistré.');
    }

    public function annuler(Request $request, RestaurantCommande $commande)
    {
        $data = $request->validate([
            'motif_annulation' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->annuler($commande, Auth::user(), $data['motif_annulation'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Commande annulée.');
    }

    public function ticket(RestaurantCommande $commande, RestaurantTicketPdfService $pdf)
    {
        return $pdf->reponse($commande);
    }

    /**
     * Vérifie un code de réduction (ou un avoir) pour un total donné.
     *
     * Même logique que la caisse, mais adossée au module restaurant : elle ne
     * dépend pas de la feature de plan `caisse_code_promo`. Le formulaire peut
     * ainsi afficher la remise avant l'ouverture de la commande.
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

    /**
     * Recherche de clients pour l'ouverture d'une commande.
     *
     * On ne réutilise pas la route de la caisse : elle est protégée par la
     * feature `clients`, alors qu'un restaurant doit pouvoir identifier un
     * client même sur un plan sans fichier client.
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
     * Plats actifs de la carte, groupés par section côté interface.
     *
     * Seules les sections marquées pour le module sont proposées : sans ce
     * cadrage, un établissement multi-activités verrait « Balayage » et
     * « Lavage auto » dans la carte du restaurant. Si aucune section n'est
     * marquée, on retombe sur tout le catalogue (comportement historique).
     */
    private function menu()
    {
        $sectionsCarte = CategoriePrestation::query()
            ->duModule(RestaurantMenuController::MODULE)
            ->pluck('id');

        return Prestation::query()
            ->with('categorie')
            ->where('actif', true)
            ->when($sectionsCarte->isNotEmpty(), fn ($q) => $q->whereIn('categorie_id', $sectionsCarte))
            ->orderBy('nom')
            ->get(['id', 'nom', 'prix', 'categorie_id'])
            ->map(fn (Prestation $plat) => [
                'id' => $plat->id,
                'nom' => $plat->nom,
                'prix' => (int) $plat->prix,
                'section' => $plat->categorie?->nom ?? 'Autres',
            ])
            ->values();
    }

    /**
     * Produits vendables au bar : le catalogue existant, groupé par catégorie
     * produit, avec le stock restant pour que le serveur voie la rupture.
     */
    private function produits()
    {
        return Produit::query()
            ->with('categorie')
            ->where('actif', true)
            // Masqué au bar = absent de la prise de commande, sans sortir du
            // catalogue ni du stock (il reste vendable en caisse/boutique).
            ->where('visible_restaurant', true)
            ->orderBy('nom')
            ->get(['id', 'nom', 'prix_vente', 'prix_promo', 'stock', 'categorie_id'])
            ->map(fn (Produit $produit) => [
                'id' => $produit->id,
                'nom' => $produit->nom,
                'prix' => (int) ($produit->prix_promo ?: $produit->prix_vente),
                'section' => $produit->categorie?->nom ?? 'Bar',
                'stock' => (int) $produit->stock,
            ])
            ->values();
    }

    private function tables()
    {
        $occupees = RestaurantCommande::query()
            ->ouvertes()
            ->whereNotNull('table_id')
            ->pluck('table_id')
            ->all();

        return RestaurantTable::query()
            ->actives()
            ->ordonnees()
            ->get(['id', 'nom', 'zone', 'capacite'])
            ->map(fn (RestaurantTable $table) => [
                'id' => $table->id,
                'nom' => $table->nom,
                'zone' => $table->zone_label,
                'capacite' => (int) $table->capacite,
                'occupee' => in_array($table->id, $occupees, true),
            ])
            ->values();
    }

    private function valider(Request $request): array
    {
        $data = $request->validate([
            'type_service' => ['required', 'in:sur_place,emporter,livraison'],
            'table_id' => ['nullable', 'uuid'],
            'couverts' => ['nullable', 'integer', 'min:1', 'max:99'],
            'client_id' => ['nullable', 'uuid'],
            'client_nom' => ['nullable', 'string', 'max:100'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Code de réduction ou avoir appliqué à la commande (facultatif).
            'code_reduction' => ['nullable', 'string', 'max:50'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.prestation_id' => ['nullable', 'uuid'],
            'lignes.*.produit_id' => ['nullable', 'uuid'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1', 'max:99'],
            'lignes.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['type_service'] === 'sur_place' && empty($data['table_id'])) {
            throw ValidationException::withMessages([
                'table_id' => 'Choisissez une table pour un service sur place.',
            ]);
        }

        $institutId = Auth::user()->currentInstitutId();

        foreach ($data['lignes'] as $index => $ligne) {
            if (empty($ligne['prestation_id']) && empty($ligne['produit_id'])) {
                throw ValidationException::withMessages([
                    "lignes.$index.prestation_id" => 'Choisissez un plat ou un produit.',
                ]);
            }
        }

        $prestationIds = collect($data['lignes'])->pluck('prestation_id')->filter()->unique();

        $valides = Prestation::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->whereIn('id', $prestationIds)
            ->pluck('id');

        if ($valides->count() !== $prestationIds->count()) {
            throw ValidationException::withMessages([
                'lignes' => 'Un plat sélectionné est introuvable dans le menu.',
            ]);
        }

        $produitIds = collect($data['lignes'])->pluck('produit_id')->filter()->unique();

        if ($produitIds->isNotEmpty()) {
            $produitsValides = Produit::withoutGlobalScopes()
                ->where('institut_id', $institutId)
                ->whereIn('id', $produitIds)
                ->pluck('id');

            if ($produitsValides->count() !== $produitIds->count()) {
                throw ValidationException::withMessages([
                    'lignes' => 'Un produit sélectionné est introuvable dans le catalogue.',
                ]);
            }
        }

        return $data;
    }
}
