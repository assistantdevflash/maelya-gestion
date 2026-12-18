<?php

namespace App\Http\Controllers\Dashboard\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\CategoriePrestation;
use App\Models\Client;
use App\Models\CodeReduction;
use App\Models\Commande;
use App\Models\Prestation;
use App\Models\Produit;
use App\Models\RestaurantCommande;
use App\Models\RestaurantCommandeLigne;
use App\Models\RestaurantTable;
use App\Models\Vente;
use App\Services\RestaurantEnLigneService;
use App\Services\RestaurantService;
use App\Support\FragmentPage;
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
            ->with(['client', 'tableSalle', 'commandeBoutique'])
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($date, fn ($q) => $q->whereDate('ouverte_le', $date))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('numero', 'like', "%{$search}%")
                        ->orWhereHas('tableSalle', fn ($q3) => $q3->where('nom', 'like', "%{$search}%"))
                        ->orWhereHas('client', fn ($q3) => $q3->recherche($search))
                        // Commande en ligne : le numéro boutique et le client
                        // saisi sur la boutique sont aussi cherchables.
                        ->orWhereHas('commandeBoutique', function ($q3) use ($search) {
                            $q3->where('numero', 'like', "%{$search}%")
                                ->orWhere('client_nom', 'like', "%{$search}%")
                                ->orWhere('client_prenom', 'like', "%{$search}%")
                                ->orWhere('client_telephone', 'like', "%{$search}%");
                        });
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
        $produitsData = $this->produits();
        $tablesData = $this->tables();

        // Après une erreur de validation, la composition est rendue côté
        // navigateur : sans ces valeurs, le serveur perdrait les plats saisis
        // et le serveur devrait tout retaper.
        $lignesOld = collect(old('lignes', []))
            ->filter(fn ($ligne) => is_array($ligne))
            ->values()
            ->all();

        $clientOld = null;
        $clientIdOld = old('client_id');

        if ($clientIdOld) {
            $client = Client::withoutGlobalScopes()
                ->where('institut_id', Auth::user()->currentInstitutId())
                ->find($clientIdOld);

            if ($client) {
                $clientOld = [
                    'id' => $client->id,
                    'nom' => $client->nom_affichage,
                    'telephone' => $client->telephone ?? '',
                ];
            }
        }

        return view('dashboard.restaurant.commandes.create', [
            'menuData' => $menuData,
            'produitsData' => $produitsData,
            'tablesData' => $tablesData,
            'tablePreselectionnee' => old('table_id', $request->input('table_id')),
            'typeServiceOld' => old('type_service', 'sur_place'),
            'lignesOld' => $lignesOld,
            'clientOld' => $clientOld,
            'codeInitial' => $this->codeInitial($lignesOld, $menuData, $produitsData, $clientOld),
        ]);
    }

    /**
     * Recharge un code déjà saisi quand la commande revient en erreur.
     *
     * Le type et la valeur du code ne sont pas dans le formulaire : ils sont
     * redemandés en base pour que le récapitulatif affiche de nouveau la
     * remise. Un code devenu invalide entre-temps est simplement ignoré.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     */
    private function codeInitial(array $lignes, $menu, $produits, ?array $clientOld): ?array
    {
        $code = trim((string) old('code_reduction', ''));

        if ($code === '') {
            return null;
        }

        $prixPlats = collect($menu)->pluck('prix', 'id');
        $prixProduits = collect($produits)->pluck('prix', 'id');

        $brut = 0;

        foreach ($lignes as $ligne) {
            $quantite = max(1, (int) ($ligne['quantite'] ?? 1));

            if (! empty($ligne['produit_id'])) {
                $brut += $quantite * (int) ($prixProduits[$ligne['produit_id']] ?? 0);
            } elseif (! empty($ligne['prestation_id'])) {
                $brut += $quantite * (int) ($prixPlats[$ligne['prestation_id']] ?? 0);
            }
        }

        try {
            $reduction = $this->service->resoudreCodeReduction(
                $code,
                $brut,
                $clientOld['id'] ?? null,
                Auth::user()->currentInstitutId()
            );
        } catch (\InvalidArgumentException $e) {
            return null;
        }

        return $this->payloadCode($reduction, $brut);
    }

    /**
     * Réponse JSON décrivant un code appliqué (vérification et rechargement).
     */
    private function payloadCode(CodeReduction $code, int $brut): array
    {
        $remise = $code->calculerRemise($brut);

        return [
            'id' => $code->id,
            'code' => $code->code,
            'libelle' => $code->libelleRemise(),
            'type' => $code->type,
            'valeur' => (int) $code->valeur,
            'plafond' => $code->plafond_remise,
            'remise' => $remise,
            'total' => max(0, $brut - $remise),
            'description' => $code->description,
        ];
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);

        try {
            $commande = $this->service->ouvrirCommande($data, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage(), true);
        }

        return redirect()
            ->route('dashboard.restaurant.commandes.show', $commande)
            ->with('success', 'Commande '.$commande->numero.' ouverte.');
    }

    public function show(RestaurantCommande $commande)
    {
        return view('dashboard.restaurant.commandes.show', self::donneesShow($commande));
    }

    /**
     * Variables de la fiche d'une commande (page et fragment AJAX).
     *
     * @return array<string, mixed>
     */
    public static function donneesShow(RestaurantCommande $commande): array
    {
        $commande->load([
            'lignes.prestation', 'client', 'tableSalle', 'user', 'statuts.user', 'ventes', 'commandeBoutique',
        ]);

        $controleur = app(self::class);

        return [
            'commande' => $commande,
            'menuData' => $controleur->menu(),
            'produitsData' => $controleur->produits(),
        ];
    }

    /** Réponse commune des actions de la fiche : fragment en AJAX, redirection sinon. */
    private function fragment(Request $request, RestaurantCommande $commande, string $message): \Symfony\Component\HttpFoundation\Response
    {
        if (! $request->expectsJson()) {
            return back()->with('success', $message);
        }

        return response()->json(FragmentPage::charge(
            'dashboard.restaurant.commandes._show',
            self::donneesShow($commande->fresh()),
            $message
        ));
    }

    /** Refus métier : 422 en JSON, redirection avec erreur sinon. */
    private function refus(Request $request, string $message, bool $avecInput = false): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->expectsJson()) {
            return FragmentPage::refus($message);
        }

        return $avecInput ? back()->withInput()->with('error', $message) : back()->with('error', $message);
    }

    /**
     * Commandes en ligne (§3.11) : accepter la commande.
     *
     * Le statut boutique passe « acceptée » et le stock des produits est
     * réservé ; le client voit l'avancement sur son lien de suivi.
     */
    public function enLigneAccepter(Request $request, RestaurantCommande $commande, RestaurantEnLigneService $enLigne)
    {
        if (! $commande->commande_id) {
            return $this->refus($request, 'Cette commande n\'est pas une commande en ligne.');
        }

        try {
            $enLigne->accepter($commande);
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, 'Commande acceptée.');
    }

    /** Commandes en ligne : expédier (départ en livraison). */
    public function enLigneExpedier(Request $request, RestaurantCommande $commande, RestaurantEnLigneService $enLigne)
    {
        $boutique = $this->boutiqueEnLigne($commande);

        if (! $boutique) {
            return $this->refus($request, 'Cette commande n\'est pas une commande en ligne.');
        }

        if (in_array($boutique->statut, ['annulee', 'refusee', 'livree'], true)) {
            return $this->refus($request, 'Cette commande en ligne est terminée.');
        }

        if (! $commande->lignesPretes()) {
            return $this->refus($request, 'Les plats ne sont pas encore tous prêts : la commande ne peut pas partir en livraison.');
        }

        try {
            $enLigne->expedier($commande);
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, 'Commande expédiée en livraison.');
    }

    /** Commandes en ligne : marquer livrée. */
    public function enLigneLivrer(Request $request, RestaurantCommande $commande, RestaurantEnLigneService $enLigne)
    {
        $boutique = $this->boutiqueEnLigne($commande);

        if (! $boutique) {
            return $this->refus($request, 'Cette commande n\'est pas une commande en ligne.');
        }

        if ($boutique->statut !== 'en_livraison') {
            return $this->refus($request, 'La commande doit d\'abord être expédiée en livraison.');
        }

        $enLigne->livrer($commande);

        return $this->fragment($request, $commande, 'Commande marquée livrée.');
    }

    private function boutiqueEnLigne(RestaurantCommande $commande): ?Commande
    {
        if (! $commande->commande_id) {
            return null;
        }

        return $commande->commandeBoutique()->first();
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
            return $this->refus($request, $e->getMessage(), true);
        } catch (\Throwable $e) {
            // Un imprévu ne doit pas rester muet : on journalise et on informe.
            Log::error('Ajout de plat impossible', [
                'commande_id' => $commande->id,
                'erreur' => $e->getMessage(),
            ]);

            return $this->refus($request, "L'ajout a échoué. Réessayez ou vérifiez le menu.", true);
        }

        return $this->fragment($request, $commande, 'Ligne ajoutée à la commande.');
    }

    public function supprimerLigne(Request $request, RestaurantCommande $commande, RestaurantCommandeLigne $ligne)
    {
        if ($ligne->commande_id !== $commande->id) {
            abort(404);
        }

        try {
            $this->service->supprimerLigne($ligne, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, 'Ligne retirée.');
    }

    public function envoyerEnCuisine(Request $request, RestaurantCommande $commande)
    {
        try {
            $nombre = $this->service->envoyerEnCuisine($commande, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, $nombre > 0
            ? $nombre.' plat(s) envoyé(s) en cuisine.'
            : 'Tous les plats sont déjà en cuisine.');
    }

    /** Envoie un seul plat en cuisine (bouton sur la ligne). */
    public function envoyerLigne(Request $request, RestaurantCommande $commande, RestaurantCommandeLigne $ligne)
    {
        if ($ligne->commande_id !== $commande->id) {
            abort(404);
        }

        try {
            $this->service->envoyerLigneEnCuisine($ligne, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, '« '.$ligne->designation.' » envoyé en cuisine.');
    }

    public function servie(Request $request, RestaurantCommande $commande)
    {
        try {
            $this->service->marquerServie($commande, Auth::user());
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, 'Commande marquée servie.');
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
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, 'Encaissement enregistré.');
    }

    public function annuler(Request $request, RestaurantCommande $commande)
    {
        $data = $request->validate([
            'motif_annulation' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->annuler($commande, Auth::user(), $data['motif_annulation'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $this->refus($request, $e->getMessage());
        }

        return $this->fragment($request, $commande, 'Commande annulée.');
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

        return response()->json($this->payloadCode($code, (int) $data['total']));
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
