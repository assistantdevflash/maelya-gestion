<?php

namespace App\Http\Controllers;

use App\Mail\LiensCommandesClient;
use App\Mail\NouvelleCommandeClient;
use App\Mail\NouvelleCommandeEtablissement;
use App\Models\Client;
use App\Models\Commande;
use App\Models\CommandeItem;
use App\Models\Institut;
use App\Models\Prestation;
use App\Models\Produit;
use App\Scopes\InstitutScope;
use App\Services\NotificationService;
use App\Services\PushNotificationService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class BoutiqueController extends Controller
{
    /**
     * Vérifie l'accès public à la boutique d'un établissement.
     *
     * Utilise le propriétaire « effectif » (repli si proprietaire_id est NULL)
     * afin de ne plus renvoyer de 404 erronés sur les comptes anciens.
     */
    private function boutiqueAccessible(Institut $institut): bool
    {
        return $institut->boutiqueAccessible();
    }

    /**
     * Coupe l'accès à une boutique non ouverte.
     *
     * On ne renvoie plus un 404 sec : un client qui a gardé le lien (ou un
     * client qui arrive depuis une conversation WhatsApp) tombait sur une page
     * d'erreur sans explication. La page « boutique fermée » indique la marche
     * à suivre et propose le téléphone / WhatsApp de l'établissement.
     */
    private function verifierAcces(Institut $institut): void
    {
        if ($this->boutiqueAccessible($institut)) {
            return;
        }

        throw new HttpResponseException(
            response()->view('boutique.fermee', [
                'institut' => $institut,
            ], 200)
        );
    }

    /**
     * Requête de base des produits de la boutique PUBLIQUE.
     *
     * - `withoutGlobalScope` : un visiteur connecté (ou un gérant multi-établissements)
     *   ne doit jamais voir la liste filtrée par SON établissement courant.
     * - `visible_boutique` tolère NULL (produits legacy).
     * - `stock` tolère NULL (produits legacy).
     */
    private function produitsBoutique(Institut $institut, bool $exigerStock = true)
    {
        $query = Produit::withoutGlobalScope(InstitutScope::class)
            ->where('produits.institut_id', $institut->id)
            ->where('produits.actif', true)
            ->where(function ($q) {
                $q->whereNull('produits.visible_boutique')
                  ->orWhere('produits.visible_boutique', true);
            });

        if ($exigerStock) {
            $query->where(function ($q) {
                $q->whereNull('produits.stock')
                  ->orWhere('produits.stock', '>', 0);
            });
        }

        return $query;
    }

    /**
     * Plats du restaurant publiés sur la boutique (§3.11).
     *
     * Réservé au module restaurant : un établissement d'un autre type ne voit
     * jamais son catalogue de prestations (pressing, lavage…) dans la boutique.
     */
    private function platsBoutique(Institut $institut)
    {
        return Prestation::withoutGlobalScope(InstitutScope::class)
            ->where('prestations.institut_id', $institut->id)
            ->where('prestations.actif', true)
            ->where('prestations.visible_boutique', true)
            ->whereHas('categorie', function ($q) use ($institut) {
                $q->withoutGlobalScope(InstitutScope::class)
                  ->where('categories_prestations.institut_id', $institut->id)
                  ->where('categories_prestations.module_metier', 'restaurant');
            });
    }

    /**
     * Carte en ligne, groupée par section de carte.
     *
     * Vide hors module restaurant, ou dès qu'un filtre de catégorie produits
     * est actif : la carte et la boutique ne mélangent pas leurs filtres.
     */
    private function platsEnVente(Institut $institut, string $recherche = '', $categorie = null): Collection
    {
        if ($categorie || ! $institut->aModule('restaurant')) {
            return collect();
        }

        return $this->platsBoutique($institut)
            ->when($recherche !== '', function ($q) use ($recherche) {
                $like = '%'.$recherche.'%';
                $q->where(function ($w) use ($like) {
                    $w->where('prestations.nom', 'like', $like)
                      ->orWhere('prestations.description', 'like', $like);
                });
            })
            ->with('categorie')
            ->orderBy('nom')
            ->get()
            ->groupBy(fn ($plat) => $plat->categorie?->nom ?? 'Carte');
    }

    /**
     * Page principale de la boutique d'un établissement
     */
    public function index(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        $recherche = trim((string) $request->input('q', ''));
        $categorie = $request->input('categorie');

        // Un `tri` inconnu (vieux lien, paramètre bricolé) laissait le select
        // sans option sélectionnée tout en gardant le paramètre dans les liens.
        $tri = (string) $request->input('tri', 'reco');
        if (! in_array($tri, ['reco', 'nom', 'prix_asc', 'prix_desc', 'nouveaute', 'populaire', 'promo'], true)) {
            $tri = 'reco';
        }

        // Filtres prix / stock / promotion (tous facultatifs et cumulables).
        // Entiers : un binding texte comparé à une expression SQL (COALESCE…)
        // est toujours « supérieur » en SQLite, ce qui vidait la liste.
        $prixMin = $request->filled('prix_min') && is_numeric($request->prix_min) ? (int) round((float) $request->prix_min) : null;
        $prixMax = $request->filled('prix_max') && is_numeric($request->prix_max) ? (int) round((float) $request->prix_max) : null;
        $enStock = $request->boolean('en_stock');
        $enPromo = $request->boolean('en_promo');

        // Onglet actif : la boutique (produits) ou la carte (restaurant).
        $vue = in_array($request->input('vue'), ['produits', 'carte'], true) ? $request->input('vue') : null;

        $base = $this->produitsBoutique($institut);

        // Catégories réellement disponibles, avec leur nombre de produits
        $compteurs = (clone $base)
            ->selectRaw('categorie_id, COUNT(*) as total')
            ->groupBy('categorie_id')
            ->pluck('total', 'categorie_id');

        $categories = \App\Models\CategorieProduit::whereIn('id', $compteurs->keys())
            ->orderBy('nom')
            ->get();

        $query = (clone $base)
            ->with(['categorie', 'imagePrincipale'])
            ->when($recherche !== '', function ($q) use ($recherche) {
                // Recherche serveur : le lien reste partageable et indexable
                $q->where(function ($w) use ($recherche) {
                    $like = '%' . $recherche . '%';
                    $w->where('produits.nom', 'like', $like)
                      ->orWhere('produits.description_courte', 'like', $like)
                      ->orWhere('produits.description', 'like', $like);
                });
            })
            ->when($categorie, fn ($q) => $q->where('produits.categorie_id', $categorie));

        // Prix réellement facturé (promo prioritaire) pour les filtres et tris
        $prixEffectif = 'COALESCE(NULLIF(produits.prix_promo, 0), produits.prix_vente)';

        if ($prixMin !== null) {
            $query->whereRaw($prixEffectif . ' >= ?', [$prixMin]);
        }
        if ($prixMax !== null) {
            $query->whereRaw($prixEffectif . ' <= ?', [$prixMax]);
        }
        if ($enPromo) {
            $query->whereNotNull('produits.prix_promo')->where('produits.prix_promo', '>', 0);
        }
        if ($enStock) {
            // Un produit legacy sans stock (NULL) reste disponible.
            $query->where(function ($q) {
                $q->whereNull('produits.stock')->orWhere('produits.stock', '>', 0);
            });
        }

        $query = match ($tri) {
            'prix_asc'  => $query->orderByRaw($prixEffectif . ' ASC'),
            'prix_desc' => $query->orderByRaw($prixEffectif . ' DESC'),
            'nom'       => $query->orderBy('produits.nom'),
            'nouveaute' => $query->orderByDesc('produits.created_at'),
            'promo'     => $query->whereNotNull('produits.prix_promo')
                ->where('produits.prix_promo', '>', 0)
                ->orderByRaw('(produits.prix_vente - produits.prix_promo) DESC'),
            // Meilleures ventes : somme des quantités vendues (caisse + boutique)
            'populaire' => $query->leftJoinSub(
                \Illuminate\Support\Facades\DB::table('vente_items')
                    ->selectRaw('item_id, SUM(quantite) as total_vendu')
                    ->where('type', 'produit')
                    ->groupBy('item_id'),
                'ventes_produit',
                fn ($join) => $join->on('ventes_produit.item_id', '=', 'produits.id')
            )->orderByRaw('COALESCE(ventes_produit.total_vendu, 0) DESC')
                ->orderByDesc('produits.featured')
                ->orderBy('produits.nom'),
            default     => $query->orderByDesc('produits.featured')->orderBy('produits.nom'),
        };

        // Cache court : la version change dès qu'un produit est modifié
        $version = max(
            (string) (clone $base)->max('produits.updated_at'),
            (string) \App\Models\AvisProduit::withoutGlobalScope(InstitutScope::class)
                ->where('institut_id', $institut->id)->max('updated_at')
        );
        $cle = 'boutique:' . md5(implode('|', [
            $institut->id, $version, $recherche, (string) $categorie, $tri, (string) $request->input('page', 1),
            (string) $prixMin, (string) $prixMax, $enStock ? '1' : '0', $enPromo ? '1' : '0',
        ]));

        $produits = Cache::remember($cle, now()->addSeconds(60), fn () => $query->paginate(24)->withQueryString());

        // Notes clients (avis publiés) de la page, en une seule requête.
        $notesParProduit = \App\Models\AvisProduit::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->whereIn('produit_id', $produits->getCollection()->pluck('id'))
            ->publies()
            ->selectRaw('produit_id, COUNT(*) as nb, AVG(note) as moyenne')
            ->groupBy('produit_id')
            ->get()
            ->keyBy('produit_id');

        // Données du panier : uniquement la page affichée
        $produitsJson = $produits->getCollection()->map(fn ($p) => [
            'type'               => 'produit',
            'id'                 => $p->id,
            'nom'                => $p->nom,
            'prix'               => $p->prix_promo ?: $p->prix_vente,
            'prix_vente'         => $p->prix_vente,
            'prix_promo'         => $p->prix_promo,
            'stock'              => $p->stock,
            'photo'              => \App\Models\Produit::urlImage($p->imagePrincipale?->chemin ?? $p->photo),
            'categorie'          => $p->categorie?->nom,
            'categorie_id'       => $p->categorie_id,
            'description_courte' => $p->description_courte,
            'featured'           => (bool) $p->featured,
        ]);

        // Carte du restaurant : plats publiés, groupés par section (§3.11)
        $platsParSection = $this->platsEnVente($institut, $recherche, $categorie);

        $platsJson = $platsParSection
            ->flatten(1)
            ->map(fn ($plat) => [
                'type'  => 'plat',
                'id'    => $plat->id,
                'nom'   => $plat->nom,
                'prix'  => $plat->prixBoutique(),
                'stock' => null,
                'photo' => \App\Models\Prestation::urlImage($plat->photo),
            ])
            ->values();

        $zonesLivraison = is_array($institut->boutique_zones_livraison)
            ? $institut->boutique_zones_livraison
            : [];

        // Description partagée par la balise `description` et Open Graph : un
        // texte identique pour toutes les boutiques n'apportait rien en SEO.
        $description = trim(
            'Commandez en ligne chez ' . $institut->nom
            . ($institut->ville ? ' à ' . $institut->ville : '')
            . ' : ' . \App\Helpers\TexteHelper::pluriel($produits->total(), 'produit', 'produits')
            . ', livraison à domicile.'
        );

        return view('boutique.index', [
            'institut'      => $institut,
            'produits'      => $produits,
            'notesParProduit' => $notesParProduit,
            'produitsJson'  => $produitsJson,
            'platsParSection' => $platsParSection,
            'platsJson'     => $platsJson,
            'categories'    => $categories,
            'compteurs'     => $compteurs,
            'recherche'     => $recherche,
            'categorieActive' => $categorie,
            'tri'           => $tri,
            'prixMin'       => $prixMin,
            'prixMax'       => $prixMax,
            'enStock'       => $enStock,
            'enPromo'       => $enPromo,
            // Onglet actif : produits (boutique) ou carte (restaurant).
            'vueActive'     => $this->vueActive($vue, $produits->total(), $platsParSection->isNotEmpty()),
            'aCarte'        => $platsParSection->isNotEmpty(),
            'aProduits'     => $produits->total() > 0,
            // Le récapitulatif du panier ne doit pas promettre le cash quand la
            // boutique accepte aussi le paiement en ligne, ni un frais fixe
            // quand le tarif dépend de la zone de livraison.
            'paiementEnLigne' => $this->moyenPaiementEnLigne() !== null,
            'aZonesLivraison' => $zonesLivraison !== [],
            'description'   => $description,
            'ogTitle'       => $institut->nom . ' - Boutique en ligne',
            'ogDescription' => \Illuminate\Support\Str::limit($description, 155),
            'ogImage'       => \App\Helpers\SeoHelper::imagePourInstitut($institut),
            // La catégorie et la page restent indexables, pas la recherche ni
            // le tri (contenu dupliqué).
            'canonical'     => route('shop.index', array_filter([
                'slug'      => $institut->slug,
                'categorie' => $categorie,
                'page'      => $request->input('page'),
            ])),
            // Filtres, recherche et tri : contenu dupliqué, jamais indexé.
            'robots'        => ($recherche !== '' || $tri !== 'reco' || $enPromo || $enStock || $prixMin !== null || $prixMax !== null)
                ? 'noindex, follow'
                : 'index, follow',
        ]);
    }

    /**
     * Détails d'un produit
     */
    public function produit(Request $request, string $slug, string $id)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        // L'identifiant historique reste accepté ; le slug sert d'URL propre.
        $produit = $this->produitsBoutique($institut, false)
            ->where('produits.id', $id)
            ->with(['categorie', 'images'])
            ->first();

        if (! $produit) {
            $produit = $this->produitsBoutique($institut, false)
                ->where('produits.slug', $id)
                ->with(['categorie', 'images'])
                ->first();
        }

        if (!$produit) {
            return view('boutique.produit-indisponible', [
                'institut' => $institut,
                'ogTitle' => 'Produit indisponible - ' . $institut->nom,
            ]);
        }

        // Produits similaires (même catégorie)
        $produitsSimilaires = $this->produitsBoutique($institut)
            ->where('produits.categorie_id', $produit->categorie_id)
            ->where('produits.id', '!=', $produit->id)
            ->with('imagePrincipale')
            ->orderByDesc('produits.featured')
            ->orderBy('produits.nom')
            ->limit(4)
            ->get();

        $zonesLivraison = is_array($institut->boutique_zones_livraison)
            ? $institut->boutique_zones_livraison
            : [];

        // Avis publiés uniquement (modération a priori) : liste courte + agrégat.
        $avis = \App\Models\AvisProduit::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('produit_id', $produit->id)
            ->publies()
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $nbAvis = \App\Models\AvisProduit::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('produit_id', $produit->id)
            ->publies()
            ->count();

        $noteMoyenne = $nbAvis > 0
            ? round((float) \App\Models\AvisProduit::withoutGlobalScope(InstitutScope::class)
                ->where('institut_id', $institut->id)
                ->where('produit_id', $produit->id)
                ->publies()
                ->avg('note'), 1)
            : null;

        return view('boutique.produit', [
            'institut' => $institut,
            'produit' => $produit,
            'produitsSimilaires' => $produitsSimilaires,
            'avis' => $avis,
            'nbAvis' => $nbAvis,
            'noteMoyenne' => $noteMoyenne,
            'formulaireAvis' => $request->boolean('avis'),
            'avisPrefill' => $this->prefillAvis($institut, $produit, $request->boolean('avis')),
            'paiementEnLigne' => $this->moyenPaiementEnLigne() !== null,
            'aZonesLivraison' => $zonesLivraison !== [],
            'ogTitle' => $produit->nom . ' - ' . $institut->nom,
            // Meta description : texte brut, jamais de balisage.
            'ogDescription' => \App\Support\HtmlRiche::texte($produit->description_courte ?: $produit->description)
                ?: 'Commandez ce produit en ligne',
            'ogImage' => \App\Helpers\SeoHelper::imagePourProduit($produit->photo, $institut),
        ]);
    }

    /**
     * Conditions de commande (CGV simplifiées) de la boutique.
     *
     * Le gérant saisit un texte libre dans `instituts.boutique_conditions` :
     * ce champ n'était affiché nulle part, le client commandait donc sans
     * jamais avoir vu les conditions de vente.
     */
    public function conditions(string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        $zonesLivraison = is_array($institut->boutique_zones_livraison)
            ? $institut->boutique_zones_livraison
            : [];

        return view('boutique.conditions', [
            'institut' => $institut,
            'conditions' => trim((string) ($institut->boutique_conditions ?? '')),
            'paiementEnLigne' => $this->moyenPaiementEnLigne() !== null,
            'aZonesLivraison' => $zonesLivraison !== [],
            'ogTitle' => 'Conditions de commande - ' . $institut->nom,
            'ogDescription' => 'Conditions de vente et de livraison de la boutique ' . $institut->nom,
            'canonical' => route('shop.conditions', $institut->slug),
            'robots' => 'noindex, follow',
        ]);
    }

    /**
     * Inscription à l'alerte de retour en stock (e-mail uniquement : c'est le
     * canal qui permet de prévenir utilement).
     */
    public function alerteStock(Request $request, string $slug, string $id)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (! $this->boutiqueAccessible($institut)) {
            return back()->with('error', 'Cette boutique n\'est pas disponible.');
        }

        $produit = $this->produitsBoutique($institut, false)->where('produits.id', $id)->first();

        if (! $produit) {
            return back()->with('error', 'Produit introuvable.');
        }

        $data = $request->validate([
            'email'    => 'required|email|max:255',
            'site_web' => 'nullable|string|max:0',
        ]);

        $contact = \App\Models\AlerteStock::normaliserContact($data['email'], null);

        \App\Models\AlerteStock::withoutGlobalScopes()->firstOrCreate(
            ['produit_id' => $produit->id, 'contact' => $contact],
            [
                'institut_id' => $institut->id,
                'email' => mb_strtolower(trim($data['email'])),
            ]
        );

        // Message identique que l'inscription existe déjà : on ne divulgue pas
        // quels e-mails sont déjà enregistrés.
        return redirect()
            ->to(route('shop.produit', ['slug' => $institut->slug, 'id' => $produit->id]) . '#alerte-stock')
            ->with('success', 'C\'est noté ! Vous recevrez un e-mail dès que ce produit sera de retour.');
    }

    /**
     * Fiche produit JSON pour la page des favoris (max 50 identifiants).
     */
    public function produitsJson(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (! $this->boutiqueAccessible($institut)) {
            return response()->json(['produits' => []]);
        }

        $ids = collect($request->input('ids', []))
            ->filter(fn ($id) => is_string($id) || is_numeric($id))
            ->take(50)
            ->values();

        if ($ids->isEmpty()) {
            return response()->json(['produits' => []]);
        }

        $produits = $this->produitsBoutique($institut, false)
            ->whereIn('produits.id', $ids)
            ->with('imagePrincipale')
            ->get()
            ->map(fn ($p) => [
                'id'     => $p->id,
                'nom'    => $p->nom,
                'prix'   => (int) ($p->prix_promo ?: $p->prix_vente),
                'prix_vente' => (int) $p->prix_vente,
                'prix_promo' => $p->prix_promo ? (int) $p->prix_promo : null,
                'stock'  => $p->stock === null ? null : (int) $p->stock,
                'photo'  => $p->photo_url,
                'url'    => route('shop.produit', ['slug' => $institut->slug, 'id' => $p->slug ?: $p->id]),
            ])
            ->values();

        return response()->json(['produits' => $produits]);
    }

    /** Page « Mes favoris » (liste conservée dans le navigateur du client). */
    public function favoris(string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        return view('boutique.favoris', [
            'institut' => $institut,
            'ogTitle' => 'Mes favoris - ' . $institut->nom,
            'ogDescription' => 'Vos produits favoris chez ' . $institut->nom,
            'canonical' => route('shop.favoris', $institut->slug),
            'robots' => 'noindex, follow',
        ]);
    }

    /**
     * « Commander à nouveau » : renvoie le panier d'une ancienne commande avec
     * les prix et disponibilités du jour. Aucune écriture.
     */
    public function recommander(Request $request, string $slug, string $numero)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (! $this->boutiqueAccessible($institut)) {
            return response()->json(['items' => [], 'indisponibles' => []], 404);
        }

        $commande = Commande::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('numero', $numero)
            ->with('items')
            ->firstOrFail();

        $produitIds = $commande->items->pluck('produit_id')->filter()->unique();
        $prestationIds = $commande->items->pluck('prestation_id')->filter()->unique();

        $produits = $this->produitsBoutique($institut, false)
            ->whereIn('produits.id', $produitIds)
            ->with('imagePrincipale')
            ->get()
            ->keyBy('id');

        $plats = $prestationIds->isNotEmpty() && $institut->aModule('restaurant')
            ? $this->platsBoutique($institut)->whereIn('prestations.id', $prestationIds)->get()->keyBy('id')
            : collect();

        $items = [];
        $indisponibles = [];

        foreach ($commande->items as $ligne) {
            if ($ligne->prestation_id) {
                $plat = $plats->get($ligne->prestation_id);

                if (! $plat) {
                    $indisponibles[] = $ligne->nom_snapshot;
                    continue;
                }

                $items[] = [
                    'type' => 'plat',
                    'id' => $plat->id,
                    'nom' => $plat->nom,
                    'prix' => (int) $plat->prixBoutique(),
                    'stock' => null,
                    'photo' => \App\Models\Prestation::urlImage($plat->photo),
                    'quantite' => (int) $ligne->quantite,
                ];

                continue;
            }

            $produit = $produits->get($ligne->produit_id);

            if (! $produit || ($produit->stock !== null && $produit->stock <= 0)) {
                $indisponibles[] = $ligne->nom_snapshot;
                continue;
            }

            $items[] = [
                'type' => 'produit',
                'id' => $produit->id,
                'nom' => $produit->nom,
                'prix' => (int) ($produit->prix_promo ?: $produit->prix_vente),
                'stock' => $produit->stock === null ? null : (int) $produit->stock,
                'photo' => $produit->photo_url,
                'quantite' => (int) $ligne->quantite,
            ];
        }

        return response()->json(['items' => $items, 'indisponibles' => $indisponibles]);
    }

    /**
     * Dépôt d'un avis produit (modération a priori).
     *
     * Seuls les clients ayant une commande **livrée** contenant ce produit
     * peuvent laisser un avis : le contact (e-mail ou téléphone) est comparé
     * aux coordonnées de la commande.
     */
    public function storeAvis(Request $request, string $slug, string $id)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (! $this->boutiqueAccessible($institut)) {
            return $this->refusAvis($request, 'Cette boutique n\'est pas disponible.');
        }

        $produit = $this->produitsBoutique($institut, false)->where('produits.id', $id)->first();

        if (! $produit) {
            return $this->refusAvis($request, 'Produit introuvable.');
        }

        try {
            $data = $request->validate([
                'auteur_nom'  => 'required|string|max:100',
                'contact'     => 'required|string|max:255',
                'note'        => 'required|integer|min:1|max:5',
                'commentaire' => 'nullable|string|max:1000',
                'commande_id' => 'nullable|uuid',
                // Honeypot : un humain laisse ce champ vide.
                'site_web'    => 'nullable|string|max:0',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // L'AJAX attend `{ ok: false, message, errors }` comme les autres
            // formulaires de la boutique : on complète la réponse de validation.
            if ($request->expectsJson()) {
                $erreurs = $e->errors();

                return response()->json([
                    'ok' => false,
                    'message' => collect($erreurs)->flatten()->first(),
                    'errors' => $erreurs,
                ], 422);
            }

            throw $e;
        }

        $contact = trim((string) $data['contact']);
        $chiffres = preg_replace('/\D+/', '', $contact);
        $finTelephone = strlen($chiffres) >= 8 ? substr($chiffres, -8) : null;

        $commande = Commande::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('statut', 'livree')
            ->when($data['commande_id'] ?? null, fn ($q, $id) => $q->where('id', $id))
            ->whereHas('items', fn ($q) => $q->where('produit_id', $produit->id))
            ->where(function ($q) use ($contact, $finTelephone) {
                $q->whereRaw('LOWER(client_email) = ?', [mb_strtolower($contact)]);

                if ($finTelephone) {
                    $q->orWhere('client_telephone', 'like', '%' . $finTelephone);
                }
            })
            ->orderByDesc('created_at')
            ->first();

        if (! $commande) {
            return $this->refusAvis($request, 'Seuls les clients ayant acheté ce produit peuvent laisser un avis.');
        }

        // Un seul avis par commande et par produit.
        $dejaVu = \App\Models\AvisProduit::withoutGlobalScope(InstitutScope::class)
            ->where('commande_id', $commande->id)
            ->where('produit_id', $produit->id)
            ->exists();

        if ($dejaVu) {
            return $this->refusAvis($request, 'Vous avez déjà laissé un avis sur ce produit.');
        }

        \App\Models\AvisProduit::create([
            'institut_id' => $institut->id,
            'produit_id'  => $produit->id,
            'commande_id' => $commande->id,
            'client_id'   => $commande->client_id,
            'auteur_nom'  => $data['auteur_nom'],
            'note'        => $data['note'],
            'commentaire' => $data['commentaire'] ?? null,
            'statut'      => \App\Models\AvisProduit::STATUT_EN_ATTENTE,
            'ip_hash'     => hash('sha256', $request->ip() . '|' . $produit->id),
        ]);

        session()->forget($this->clePrefillAvis($institut, $produit->id));

        $message = 'Merci ! Votre avis sera publié après validation par l\'établissement.';

        // Réponse AJAX : pas de rechargement de la fiche, le message part en toast.
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return redirect()
            ->to(route('shop.produit', ['slug' => $institut->slug, 'id' => $produit->id]) . '#avis')
            ->with('success', $message);
    }

    /** Refus du dépôt d'avis : JSON 422 pour l'AJAX, redirection avec message sinon. */
    private function refusAvis(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message], 422);
        }

        return back()->withInput()->with('error', $message);
    }

    /**
     * Formulaire d'avis prérempli depuis le suivi d'une commande livrée.
     *
     * Lien signé : on vérifie que la commande appartient bien à cette boutique,
     * qu'elle est livrée et qu'elle contient le produit, puis on mémorise le
     * contact du client pour préremplir le formulaire (le serveur revalide au
     * dépôt, le préremplissage n'est qu'un confort).
     */
    public function formulaireAvis(Request $request, string $slug, string $id)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        $produit = $this->produitsBoutique($institut, false)->where('produits.id', $id)->first()
            ?: $this->produitsBoutique($institut, false)->where('produits.slug', $id)->first();

        $commande = $produit
            ? Commande::withoutGlobalScope(InstitutScope::class)
                ->where('institut_id', $institut->id)
                ->where('id', (string) $request->query('commande'))
                ->where('statut', 'livree')
                ->whereHas('items', fn ($q) => $q->where('produit_id', $produit->id))
                ->first()
            : null;

        if (! $produit || ! $commande) {
            return redirect()
                ->route('shop.produit', ['slug' => $institut->slug, 'id' => $id])
                ->with('error', 'Seuls les clients ayant acheté ce produit peuvent laisser un avis.');
        }

        $contact = $commande->client_email ?: $commande->client_telephone;

        if ($contact) {
            session()->put($this->clePrefillAvis($institut, $produit->id), [
                'commande_id' => $commande->id,
                'nom' => trim(($commande->client_prenom ?? '') . ' ' . ($commande->client_nom ?? '')),
                'contact' => $contact,
            ]);
        }

        return redirect()
            ->to(route('shop.produit', ['slug' => $institut->slug, 'id' => $produit->id]) . '?avis=1#avis');
    }

    /** Clé de session du préremplissage d'avis (une par produit). */
    private function clePrefillAvis(Institut $institut, string $produitId): string
    {
        return 'avis_prefill_' . $institut->id . '_' . $produitId;
    }

    /**
     * Valeurs de préremplissage du formulaire d'avis : la commande du lien
     * signé sinon le compte client connecté par lien magique.
     */
    private function prefillAvis(Institut $institut, Produit $produit, bool $formulaireAvis): array
    {
        if (! $formulaireAvis) {
            return [];
        }

        $prefill = session()->get($this->clePrefillAvis($institut, $produit->id));

        if (is_array($prefill) && ! empty($prefill['contact'])) {
            return $prefill;
        }

        $client = $this->clientConnecte($institut);

        if (! $client) {
            return [];
        }

        $contact = $client->email ?: $client->telephone;

        if (! $contact) {
            return [];
        }

        return [
            'nom' => trim(($client->prenom ?? '') . ' ' . ($client->nom ?? '')),
            'contact' => $contact,
        ];
    }

    /** Client connecté par lien magique pour cette boutique (session). */
    private function clientConnecte(Institut $institut): ?Client
    {
        $id = session('boutique_client_' . $institut->id);

        if (! $id) {
            return null;
        }

        return Client::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('id', $id)
            ->first();
    }

    /** Page « Mon compte » (lien magique, sans mot de passe). */
    public function compte(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();
        $this->verifierAcces($institut);

        $client = $this->clientConnecte($institut);

        return view('boutique.compte', [
            'institut' => $institut,
            'client' => $client,
            'commandes' => $client ? $this->commandesPourContact($institut, $client->email ?: $client->telephone) : collect(),
            'ogTitle' => 'Mon compte - ' . $institut->nom,
            'canonical' => route('shop.compte.index', $institut->slug),
            'robots' => 'noindex, follow',
        ]);
    }

    /** Demande de lien de connexion : réponse toujours identique (anti-énumération). */
    public function compteLien(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();
        $this->verifierAcces($institut);

        $data = $request->validate(['email' => 'required|email|max:255']);

        $client = Client::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])
            ->first();

        if ($client) {
            $lien = \Illuminate\Support\Facades\URL::temporarySignedRoute(
                'shop.compte.entrer',
                now()->addMinutes(30),
                ['slug' => $institut->slug, 'client' => $client->id]
            );

            try {
                Mail::to($client->email)->send(new \App\Mail\LienCompteClient($institut, $lien));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[Boutique] lien de compte non envoyé : ' . $e->getMessage());
            }
        }

        return back()->with('success', 'Si un compte existe avec cet e-mail, un lien de connexion vient d\'être envoyé.');
    }

    /** Ouverture de session depuis le lien signé (valide 30 minutes). */
    public function compteEntrer(Request $request, string $slug, string $client)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $modele = Client::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institut->id)
            ->where('id', $client)
            ->first();

        if (! $modele) {
            abort(404);
        }

        session()->put('boutique_client_' . $institut->id, $modele->id);

        return redirect()->route('shop.compte.index', $institut->slug);
    }

    public function compteDeconnexion(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        session()->forget('boutique_client_' . $institut->id);

        return redirect()->route('shop.compte.index', $institut->slug);
    }

    /** Inscription à la newsletter (opt-in idempotent). */
    public function newsletterInscrire(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();
        $this->verifierAcces($institut);

        $data = $request->validate(['email' => 'required|email|max:255']);

        \App\Models\AbonneNewsletter::firstOrCreate(
            ['institut_id' => $institut->id, 'email' => mb_strtolower(trim($data['email']))],
            ['optin_le' => now()]
        );

        return back()->with('success', 'Merci ! Vous êtes inscrit aux offres de ' . $institut->nom . '.');
    }

    public function newsletterDesinscrire(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        \App\Models\AbonneNewsletter::where('institut_id', $institut->id)
            ->where('email', mb_strtolower((string) $request->query('email')))
            ->update(['desinscrit_le' => now()]);

        return redirect()->route('shop.index', $institut->slug)
            ->with('success', 'Vous êtes désinscrit de la newsletter.');
    }

    /** Export CSV des abonnés (propriétaire). */
    public function newsletterExport(Request $request)
    {
        $institutId = session('current_institut_id', auth()->user()->institut_id);

        $abonnes = \App\Models\AbonneNewsletter::where('institut_id', $institutId)
            ->whereNull('desinscrit_le')
            ->orderBy('email')
            ->get();

        $callback = function () use ($abonnes) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, ['Email', 'Inscrit le'], ';');

            foreach ($abonnes as $abonne) {
                fputcsv($file, [$abonne->email, $abonne->optin_le?->format('d/m/Y H:i') ?? ''], ';');
            }

            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="newsletter-' . now()->format('Y-m-d') . '.csv"',
        ]);
    }

    /** Capture silencieuse d'un panier non converti (relance ultérieure). */
    public function panierAbandonne(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (! $this->boutiqueAccessible($institut)) {
            return response()->json(['ok' => true]);
        }

        $data = $request->validate([
            'contact' => 'required|string|max:255',
            'panier' => 'required|array|min:1',
            'panier.*.id' => 'required|string',
            'panier.*.nom' => 'required|string|max:255',
            'panier.*.prix' => 'required|numeric|min:0',
            'panier.*.quantite' => 'required|integer|min:1|max:999',
        ]);

        $hash = \App\Models\PanierBoutique::empreinte($data['contact']);

        $panier = \App\Models\PanierBoutique::firstOrNew([
            'institut_id' => $institut->id,
            'contact_hash' => $hash,
        ]);

        $panier->fill([
            'token' => $panier->token ?: \Illuminate\Support\Str::random(40),
            'contact_chiffre' => \Illuminate\Support\Facades\Crypt::encryptString(trim($data['contact'])),
            'panier' => $data['panier'],
            'total' => collect($data['panier'])->sum(fn ($l) => (float) $l['prix'] * (int) $l['quantite']),
            'converti_commande_id' => null,
            'relance_envoyee_at' => null,
        ])->save();

        return response()->json(['ok' => true]);
    }

    /** Restaure un panier depuis le lien d'une relance (lecture seule). */
    public function restaurerPanier(string $slug, string $token)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $panier = \App\Models\PanierBoutique::where('institut_id', $institut->id)
            ->where('token', $token)
            ->first();

        return response()->json([
            'articles' => $panier?->panier ?? [],
        ]);
    }

    /** Page d'une catégorie par son slug (même contenu que `?categorie=`). */
    public function categorie(Request $request, string $slug, string $categorieSlug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $categorie = \App\Models\CategorieProduit::withoutGlobalScopes()
            ->where('institut_id', $institut->id)
            ->where('slug', $categorieSlug)
            ->firstOrFail();

        return $this->index($request->duplicate(['categorie' => $categorie->id]), $institut->slug);
    }

    /** Sitemap de la boutique : accueil, catégories, produits visibles, conditions. */
    public function sitemap(string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();
        $this->verifierAcces($institut);

        $produits = $this->produitsBoutique($institut, false)
            ->orderBy('nom')
            ->get(['id', 'slug', 'nom', 'updated_at']);

        $categories = \App\Models\CategorieProduit::withoutGlobalScopes()
            ->where('institut_id', $institut->id)
            ->orderBy('nom')
            ->get();

        return response()
            ->view('boutique.sitemap', [
                'institut' => $institut,
                'produits' => $produits,
                'categories' => $categories,
            ])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /**
     * Applique un code promo au panier (AJAX).
     *
     * Le sous-total est toujours recalculé à partir des prix en base : un
     * montant envoyé par le navigateur n'est jamais cru. La commande revalide
     * et consomme le code de son côté.
     */
    public function codePromo(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (! $this->boutiqueAccessible($institut)) {
            return response()->json(['ok' => false, 'message' => 'Cette boutique n\'est pas disponible.'], 422);
        }

        $data = $request->validate([
            'code' => 'required|string|max:50',
            'panier' => 'required|array|min:1',
            'panier.*.type' => 'nullable|in:produit,plat',
            'panier.*.produit_id' => 'nullable|uuid',
            'panier.*.prestation_id' => 'nullable|uuid',
            'panier.*.quantite' => 'required|integer|min:1|max:999',
            'telephone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
        ]);

        try {
            $sousTotal = $this->sousTotalPanier($institut, $data['panier']);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        // Client identifié (facultatif) : un code réservé à un client n'est
        // accepté que pour ce client.
        $clientId = null;
        if (! empty($data['telephone']) || ! empty($data['email'])) {
            $clientId = Client::withoutGlobalScope(InstitutScope::class)
                ->where('clients.institut_id', $institut->id)
                ->where(function ($q) use ($data) {
                    if (! empty($data['telephone'])) {
                        $q->where('telephone', $data['telephone']);
                    }
                    if (! empty($data['email'])) {
                        $q->orWhere('email', $data['email']);
                    }
                })
                ->value('id');
        }

        try {
            $code = app(\App\Services\BoutiquePromoService::class)
                ->resoudre($data['code'], $sousTotal, $clientId, $institut->id);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $remise = $code->calculerRemise($sousTotal);

        return response()->json([
            'ok' => true,
            'code' => $code->code,
            'libelle' => $code->libelleRemise(),
            'remise' => $remise,
            'sous_total' => $sousTotal,
            'total' => max(0, $sousTotal - $remise),
        ]);
    }

    /**
     * Sous-total d'un panier, relu en base (prix et disponibilités actuels).
     *
     * @param  array<int, array<string, mixed>>  $panier
     *
     * @throws \Exception article introuvable ou en rupture
     */
    private function sousTotalPanier(Institut $institut, array $panier): int
    {
        $lignes = collect($panier)->map(function (array $item) {
            $item['type'] = $item['type'] ?? (! empty($item['prestation_id']) ? 'plat' : 'produit');

            return $item;
        });

        $produitIds = $lignes->where('type', 'produit')->pluck('produit_id')->filter()->unique();
        $prestationIds = $lignes->where('type', 'plat')->pluck('prestation_id')->filter()->unique();

        $produits = $this->produitsBoutique($institut, false)
            ->whereIn('produits.id', $produitIds)
            ->get()
            ->keyBy('id');

        $plats = $prestationIds->isNotEmpty() && $institut->aModule('restaurant')
            ? $this->platsBoutique($institut)->whereIn('prestations.id', $prestationIds)->get()->keyBy('id')
            : collect();

        $sousTotal = 0;

        foreach ($lignes as $item) {
            $quantite = (int) $item['quantite'];

            if ($item['type'] === 'plat') {
                $plat = $plats->get($item['prestation_id'] ?? null);

                if (! $plat) {
                    throw new \Exception('Plat non trouvé ou indisponible.');
                }

                $sousTotal += $plat->prixBoutique() * $quantite;

                continue;
            }

            $produit = $produits->get($item['produit_id'] ?? null);

            if (! $produit) {
                throw new \Exception('Produit non trouvé ou indisponible.');
            }

            if ($produit->stock !== null && $produit->stock < $quantite) {
                throw new \Exception("Stock insuffisant pour {$produit->nom}. Disponible : {$produit->stock}");
            }

            $sousTotal += ($produit->prix_promo ?: $produit->prix_vente) * $quantite;
        }

        return (int) $sousTotal;
    }

    /**
     * Suggestions instantanées de la recherche (produits, plats, catégories).
     *
     * Appelé en AJAX pendant la frappe ; le formulaire GET reste le repli sans
     * JavaScript. Toujours en lecture seule, aucune écriture.
     */
    public function suggestions(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (! $this->boutiqueAccessible($institut)) {
            return response()->json(['produits' => [], 'categories' => [], 'plats' => []], 200);
        }

        $q = trim((string) $request->input('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['produits' => [], 'categories' => [], 'plats' => []]);
        }

        $like = '%' . $q . '%';

        $produits = $this->produitsBoutique($institut, false)
            ->where(function ($w) use ($like) {
                $w->where('produits.nom', 'like', $like)
                    ->orWhere('produits.description_courte', 'like', $like)
                    ->orWhere('produits.description', 'like', $like);
            })
            ->with('imagePrincipale')
            ->orderByDesc('produits.featured')
            ->orderBy('produits.nom')
            ->limit(8)
            ->get()
            ->map(fn ($p) => [
                'id'    => $p->id,
                'nom'   => $p->nom,
                'prix'  => (int) ($p->prix_promo ?: $p->prix_vente),
                'photo' => \App\Models\Produit::urlImage($p->imagePrincipale?->chemin ?? $p->photo),
                'url'   => route('shop.produit', ['slug' => $institut->slug, 'id' => $p->slug ?: $p->id]),
            ])
            ->values();

        // Plats publiés : uniquement pour un établissement du module restaurant.
        $plats = collect();
        if ($institut->aModule('restaurant')) {
            $plats = $this->platsBoutique($institut)
                ->where(function ($w) use ($like) {
                    $w->where('prestations.nom', 'like', $like)
                        ->orWhere('prestations.description', 'like', $like);
                })
                ->orderBy('prestations.nom')
                ->limit(4)
                ->get()
                ->map(fn ($plat) => [
                    'id'    => $plat->id,
                    'nom'   => $plat->nom,
                    'prix'  => (int) $plat->prixBoutique(),
                    'photo' => \App\Models\Prestation::urlImage($plat->photo),
                    'url'   => route('shop.index', ['slug' => $institut->slug, 'q' => $plat->nom, 'vue' => 'carte']),
                ])
                ->values();
        }

        $categories = \App\Models\CategorieProduit::where('institut_id', $institut->id)
            ->where('nom', 'like', $like)
            ->orderBy('nom')
            ->limit(4)
            ->get()
            ->map(fn ($cat) => [
                'id'  => $cat->id,
                'nom' => $cat->nom,
                'url' => route('shop.index', ['slug' => $institut->slug, 'categorie' => $cat->id]),
            ])
            ->values();

        return response()->json([
            'produits' => $produits,
            'plats' => $plats,
            'categories' => $categories,
        ]);
    }

    /**
     * Moyen de paiement utilisable au checkout de la boutique.
     * Piloté par le super admin (payment_methods.boutique_checkout_enabled),
     * et subordonné à la présence des identifiants du prestataire.
     */
    private function moyenPaiementEnLigne(): ?\App\Models\PaymentMethod
    {
        if (! config('services.geniuspay.api_key')) {
            return null;
        }

        return \App\Models\PaymentMethod::pourCheckoutBoutique()
            ->where('code', 'geniuspay')
            ->first();
    }

    public function commanderForm(string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        $zones = is_array($institut->boutique_zones_livraison) ? $institut->boutique_zones_livraison : [];

        $paiementEnLigneDisponible = $this->moyenPaiementEnLigne() !== null;

        // Catalogue réduit (id → prix/stock/nom) : le panier stocké dans le
        // navigateur peut contenir des articles supprimés, remis en stock ou
        // dont le prix a changé depuis la dernière visite.
        $catalogue = $this->produitsBoutique($institut, false)
            ->select(['produits.id', 'produits.nom', 'produits.prix_vente', 'produits.prix_promo', 'produits.stock'])
            ->get()
            ->mapWithKeys(fn ($p) => [$p->id => [
                'type'  => 'produit',
                'nom'   => $p->nom,
                'prix'  => (int) ($p->prix_promo ?: $p->prix_vente),
                'stock' => $p->stock === null ? null : (int) $p->stock,
            ]]);

        // Carte du restaurant : un plat n'a ni stock ni rupture (§3.11).
        if ($institut->aModule('restaurant')) {
            foreach ($this->platsBoutique($institut)->get() as $plat) {
                $catalogue->put($plat->id, [
                    'type'  => 'plat',
                    'nom'   => $plat->nom,
                    'prix'  => $plat->prixBoutique(),
                    'stock' => null,
                ]);
            }
        }

        // Retrait en boutique (click & collect) : proposé dès que l'adresse ou
        // la ville de l'établissement est connue (le client doit savoir où venir).
        $aRetrait = filled($institut->adresse) || filled($institut->ville);
        $creneaux = \App\Models\Commande::CRENEAUX_LIVRAISON;

        // Client connecté par lien magique : formulaire prérempli.
        $client = $this->clientConnecte($institut);

        return view('boutique.commander', compact(
            'institut', 'zones', 'paiementEnLigneDisponible', 'catalogue', 'aRetrait', 'creneaux', 'client'
        ));
    }

    /**
     * Passer une commande
     */
    public function commander(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        if (!$this->boutiqueAccessible($institut)) {
            return back()->with('error', 'Cette boutique n\'est pas disponible.');
        }

        // Validation
        $data = $request->validate([
            'prenom' => 'required|string|max:255',
            'nom' => 'required|string|max:255',
            'telephone' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
            // Adresse exigée uniquement en livraison : une commande retirée en
            // boutique n'a pas d'adresse (colonne nullable).
            'adresse' => 'required_unless:mode_reception,' . Commande::MODE_RETRAIT . '|nullable|string|max:500',
            'mode_reception' => 'nullable|in:' . Commande::MODE_LIVRAISON . ',' . Commande::MODE_RETRAIT,
            'notes' => 'nullable|string|max:1000',
            'mode_paiement' => 'nullable|string|max:30',
            'panier' => 'required|array|min:1',
            'panier.*.type' => 'nullable|in:produit,plat',
            'panier.*.produit_id' => 'nullable|uuid',
            'panier.*.prestation_id' => 'nullable|uuid',
            'panier.*.quantite' => 'required|integer|min:1|max:999',
            'zone_index' => 'nullable|integer|min:0',
            'date_livraison_prevue' => 'nullable|date|after_or_equal:today',
            'creneau_livraison' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Commande::CRENEAUX_LIVRAISON)],
            'paiement_en_ligne' => 'nullable|boolean',
            'code_promo' => 'nullable|string|max:50',
            'newsletter' => 'nullable|boolean',
        ]);

        // Mode de réception : livraison à domicile par défaut (les anciens
        // formulaires qui ne postent pas le champ restent valides).
        $modeReception = $data['mode_reception'] ?? Commande::MODE_LIVRAISON;
        $estRetrait = $modeReception === Commande::MODE_RETRAIT;
        $adresseClient = $estRetrait ? null : ($data['adresse'] ?? null);

        try {
            DB::beginTransaction();

            // Chaque ligne du panier est soit un produit, soit un plat. `type`
            // est facultatif (ancien panier, fiche produit) : sans type, la
            // présence d'un `prestation_id` suffit à reconnaître un plat.
            $lignesPanier = collect($data['panier'])->map(function (array $item) {
                $item['type'] = $item['type'] ?? (! empty($item['prestation_id']) ? 'plat' : 'produit');

                return $item;
            });

            $produitIds = $lignesPanier->where('type', 'produit')->pluck('produit_id')->filter()->unique();
            $prestationIds = $lignesPanier->where('type', 'plat')->pluck('prestation_id')->filter()->unique();

            // Récupérer tous les produits du panier
            $produits = $this->produitsBoutique($institut, false)
                ->whereIn('produits.id', $produitIds)
                ->get()
                ->keyBy('id');

            // Plats publiés du restaurant : hors module, aucun plat n'est vendable
            $plats = $prestationIds->isNotEmpty() && $institut->aModule('restaurant')
                ? $this->platsBoutique($institut)->whereIn('prestations.id', $prestationIds)->get()->keyBy('id')
                : collect();

            // Créer ou récupérer le client — unicité par téléphone OU email
            // (sans le scope « établissement courant » : commande publique)
            $client = Client::withoutGlobalScope(InstitutScope::class)
                ->where('clients.institut_id', $institut->id)
                ->where(function ($q) use ($data) {
                    $q->where('telephone', $data['telephone']);
                    if (!empty($data['email'])) {
                        $q->orWhere('email', $data['email']);
                    }
                })
                ->first();

            if (!$client) {
                $client = Client::create([
                    'institut_id' => $institut->id,
                    'type_client' => 'personne_physique',
                    'prenom' => $data['prenom'],
                    'nom' => $data['nom'],
                    'telephone' => $data['telephone'],
                    'email' => $data['email'] ?? null,
                    'adresse' => $adresseClient,
                ]);
            }

            // Calculer les montants
            $sousTotal = 0;
            $items = [];

            foreach ($lignesPanier as $item) {
                $quantite = (int) $item['quantite'];

                if ($item['type'] === 'plat') {
                    $plat = $plats->get($item['prestation_id'] ?? null);

                    if (! $plat) {
                        throw new \Exception('Plat non trouvé ou indisponible.');
                    }

                    // Prix relu en base : un prix posté par le navigateur est ignoré.
                    $prixUnitaire = $plat->prixBoutique();
                    $sousTotal += $prixUnitaire * $quantite;

                    $items[] = [
                        'prestation_id' => $plat->id,
                        'nom_snapshot' => $plat->nom,
                        'prix_snapshot' => $prixUnitaire,
                        'quantite' => $quantite,
                        'sous_total' => $prixUnitaire * $quantite,
                    ];

                    continue;
                }

                $produit = $produits->get($item['produit_id'] ?? null);

                if (! $produit) {
                    throw new \Exception('Produit non trouvé ou indisponible.');
                }

                if ($produit->stock < $quantite) {
                    throw new \Exception("Stock insuffisant pour {$produit->nom}. Disponible : {$produit->stock}");
                }

                $prixUnitaire = $produit->prix_promo ?: $produit->prix_vente;
                $sousTotal += $prixUnitaire * $quantite;

                $items[] = [
                    'produit_id' => $produit->id,
                    'nom_snapshot' => $produit->nom,
                    'prix_snapshot' => $prixUnitaire,
                    'quantite' => $quantite,
                    'sous_total' => $prixUnitaire * $quantite,
                ];
            }

            // Calculer les frais de livraison selon la zone choisie
            $zones = is_array($institut->boutique_zones_livraison) ? $institut->boutique_zones_livraison : [];
            $fraisLivraison = $institut->boutique_frais_livraison ?? 0;
            if (isset($data['zone_index']) && isset($zones[$data['zone_index']])) {
                $fraisLivraison = (int) ($zones[$data['zone_index']]['frais'] ?? $fraisLivraison);
            }

            // Retrait en boutique : aucun frais, la zone choisie est ignorée.
            if ($estRetrait) {
                $fraisLivraison = 0;
            }

            // Livraison offerte au-delà du seuil configuré par l'établissement.
            $seuilOffert = (float) ($institut->boutique_seuil_livraison_gratuite ?? 0);
            if (! $estRetrait && $seuilOffert > 0 && $sousTotal >= $seuilOffert) {
                $fraisLivraison = 0;
            }

            // Code promo : revalidé sur le sous-total recalculé en base (jamais
            // sur un montant posté par le navigateur).
            $codeReduction = null;
            $remise = 0;

            if (! empty($data['code_promo'])) {
                try {
                    $codeReduction = app(\App\Services\BoutiquePromoService::class)
                        ->resoudre($data['code_promo'], (int) $sousTotal, $client->id, $institut->id);

                    $remise = $codeReduction->calculerRemise((int) $sousTotal);
                } catch (\InvalidArgumentException $e) {
                    DB::rollBack();

                    return back()->withInput()->with('error', $e->getMessage());
                }
            }

            $total = max(0, $sousTotal - $remise + $fraisLivraison);

            // Créer la commande
            $commande = Commande::create([
                'institut_id' => $institut->id,
                'client_id' => $client->id,
                'client_prenom' => $data['prenom'],
                'client_nom' => $data['nom'],
                'client_telephone' => $data['telephone'],
                'client_email' => $data['email'] ?? null,
                'client_adresse' => $adresseClient,
                'mode_reception' => $modeReception,
                'code_reduction_id' => $codeReduction?->id,
                'code_promo' => $codeReduction?->code,
                'remise' => $remise,
                'sous_total' => $sousTotal,
                'frais_livraison' => $fraisLivraison,
                'total' => $total,
                'statut' => 'nouvelle',
                // Le mode de paiement n'est jamais dicté par le formulaire :
                // une commande est réglée à la livraison. Le paiement en ligne,
                // s'il est activé, bascule ce champ une fois le règlement reçu.
                'mode_paiement' => 'cash',
                'notes_client' => $data['notes'] ?? null,
                'date_livraison_prevue' => $data['date_livraison_prevue'] ?? null,
                'creneau_livraison' => $data['creneau_livraison'] ?? null,
            ]);

            // Créer les items de la commande
            foreach ($items as $itemData) {
                CommandeItem::create([
                    'commande_id' => $commande->id,
                    ...$itemData,
                ]);
            }

            // Le code est consommé dans la même transaction que la commande :
            // si une étape échoue, il reste disponible.
            if ($codeReduction) {
                app(\App\Services\BoutiquePromoService::class)
                    ->enregistrer($codeReduction, $commande, (int) $remise);
            }

            DB::commit();

            // Commande en ligne d'un restaurant : le miroir restaurant est créé
            // pour la préparation, la livraison et l'encaissement (§3.11). Une
            // erreur ici ne doit pas annuler la commande du client.
            try {
                app(\App\Services\RestaurantEnLigneService::class)
                    ->creerDepuisCommande($commande->fresh('items'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('[Boutique] miroir restaurant impossible : '.$e->getMessage(), [
                    'commande' => $commande->numero,
                ]);
            }

            // Newsletter : opt-in explicite du client (case non précochée).
            if ($request->boolean('newsletter') && ! empty($data['email'])) {
                \App\Models\AbonneNewsletter::firstOrCreate(
                    ['institut_id' => $institut->id, 'email' => mb_strtolower(trim($data['email']))],
                    ['optin_le' => now()]
                );
            }

            // Panier abandonné : les paniers du même contact sont marqués convertis.
            \App\Models\PanierBoutique::where('institut_id', $institut->id)
                ->where('contact_hash', \App\Models\PanierBoutique::empreinte($data['email'] ?? $data['telephone']))
                ->whereNull('converti_commande_id')
                ->update(['converti_commande_id' => $commande->id]);

            // Envoyer l'événement Purchase au Pixel Facebook
            \App\Jobs\SendFacebookPurchaseEvent::dispatch($commande);

            // Paiement en ligne : le client règle maintenant, la commande est
            // encaissée dès la confirmation du prestataire.
            $methode = $this->moyenPaiementEnLigne();
            $paiementEnLigne = (bool) ($data['paiement_en_ligne'] ?? false) && $methode;

            if ($paiementEnLigne) {
                {
                    $retourSucces = \Illuminate\Support\Facades\URL::signedRoute('shop.paiement.retour', [
                        'slug'   => $slug,
                        'numero' => $commande->numero,
                        'etat'   => 'succes',
                    ]);

                    $transaction = \App\Models\PaymentTransaction::create([
                        'id'                  => (string) \Illuminate\Support\Str::uuid(),
                        'reference'           => \App\Models\PaymentTransaction::generateReference(),
                        'user_id'             => $institut->proprietaire_id ?? $institut->users()->value('id'),
                        'institut_id'         => $institut->id,
                        'type'                => 'commande',
                        'amount'              => (int) $commande->total,
                        'net_amount'          => (int) $commande->total,
                        'currency'            => 'XOF',
                        'payment_method_id'   => $methode->id,
                        'payment_method_code' => 'geniuspay',
                        'status'              => 'pending',
                        'metadata'            => [
                            'commande_id' => $commande->id,
                            'numero'      => $commande->numero,
                            'success_url' => $retourSucces,
                            'error_url'   => \Illuminate\Support\Facades\URL::signedRoute('shop.paiement.retour', [
                                'slug'   => $slug,
                                'numero' => $commande->numero,
                                'etat'   => 'echec',
                            ]),
                        ],
                    ]);

                    try {
                        $result = app(\App\Services\PaymentGatewayManager::class)->initiate($transaction, $methode);

                        return redirect()->away($result['checkout_url']);
                    } catch (\Throwable $e) {
                        $transaction->update(['status' => 'failed']);
                        \Illuminate\Support\Facades\Log::error('[Boutique] paiement en ligne indisponible : ' . $e->getMessage());
                        // La commande reste valable en paiement à la livraison
                    }
                }
            }

            // Envoyer les emails
            try {
                Mail::to($data['email'] ?? $data['telephone'] . '@temp.maelya.com')
                    ->send(new NouvelleCommandeClient($commande, $institut));

                if ($institut->email) {
                    Mail::to($institut->email)
                        ->send(new NouvelleCommandeEtablissement($commande, $institut));
                }
            } catch (\Exception $e) {
                \Log::error('Erreur envoi email commande: ' . $e->getMessage());
            }

            // Notifications aux admins
            try {
                $admins = $institut->users()->where('role', 'admin')->get();
                $notificationService = new NotificationService();
                $pushService = new PushNotificationService();

                foreach ($admins as $admin) {
                    // Le créneau fait partie de l'information utile au gérant :
                    // il organise sa tournée sur la plage choisie par le client.
                    $detailsCreneau = $commande->creneau_livraison ? ' (' . $commande->creneau_livraison . ')' : '';

                    $notificationService->notifyUser(
                        $admin,
                        'commande_nouvelle',
                        'Nouvelle commande',
                        "Commande {$commande->numero} de {$commande->client_prenom} {$commande->client_nom} - " . number_format($commande->total, 0, ',', ' ') . ' FCFA'
                            . ($estRetrait ? ' - retrait en boutique' : '') . $detailsCreneau,
                        route('dashboard.boutique.commandes.show', $commande)
                    );

                    $pushService->sendToUser(
                        $admin,
                        '🛒 Nouvelle commande boutique',
                        "Commande {$commande->numero} - " . number_format($commande->total, 0, ',', ' ') . " FCFA",
                        route('dashboard.boutique.commandes.show', $commande)
                    );
                }
            } catch (\Exception $e) {
                \Log::error('Erreur envoi notifications commande: ' . $e->getMessage());
            }

            // Compteurs de la liste rafraîchis immédiatement
            \Illuminate\Support\Facades\Cache::forget("cmd_stats:{$institut->id}");

            return redirect(\Illuminate\Support\Facades\URL::signedRoute('shop.suivi', [
                'slug' => $slug,
                'numero' => $commande->numero,
            ]))->with('success', 'Votre commande a été passée avec succès !');

        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Numéro de commande en doublon (race condition entre 2 instituts) — retry
            DB::rollBack();
            return back()->with('error', 'Une erreur technique est survenue. Merci de réessayer.')->withInput();
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /**
     * Retour du prestataire de paiement (lien signé).
     */
    public function retourPaiement(Request $request, string $slug, string $numero, string $etat)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $commande = Commande::withoutGlobalScope(InstitutScope::class)
            ->where('commandes.numero', $numero)
            ->where('commandes.institut_id', $institut->id)
            ->firstOrFail();

        if ($etat === 'succes') {
            // Le webhook peut arriver après le retour : on vérifie directement.
            $transaction = \App\Models\PaymentTransaction::where('type', 'commande')
                ->where('metadata->commande_id', $commande->id)
                ->latest()
                ->first();

            if ($transaction && $transaction->isPending()) {
                try {
                    app(\App\Services\PaymentGatewayManager::class)->verify($transaction);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Boutique] vérification paiement : ' . $e->getMessage());
                }
            }

            $commande->refresh();

            return redirect(\Illuminate\Support\Facades\URL::signedRoute('shop.suivi', [
                'slug'   => $slug,
                'numero' => $commande->numero,
            ]))->with(
                $commande->payee ? 'success' : 'error',
                $commande->payee
                    ? 'Paiement reçu, merci ! Votre commande est confirmée.'
                    : 'Paiement en cours de vérification : votre commande reste enregistrée.'
            );
        }

        return redirect(\Illuminate\Support\Facades\URL::signedRoute('shop.suivi', [
            'slug'   => $slug,
            'numero' => $commande->numero,
        ]))->with('error', 'Le paiement n\'a pas abouti. Votre commande est conservée : vous pouvez régler à la livraison.');
    }

    /**
     * Annulation par le client depuis son lien de suivi signé.
     * Le stock réservé est immédiatement remis en rayon.
     */
    public function annulerParClient(string $slug, string $numero)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $commande = Commande::withoutGlobalScope(InstitutScope::class)
            ->where('commandes.numero', $numero)
            ->where('commandes.institut_id', $institut->id)
            ->firstOrFail();

        if (! $commande->peutEtreAnnuleeParClient()) {
            return back()->with('error', 'Cette commande ne peut plus être annulée. Contactez l\'établissement.');
        }

        app(\App\Services\CommandeService::class)
            ->annuler($commande, 'annulee', 'Annulée par le client', 'client');

        \Illuminate\Support\Facades\Cache::forget("cmd_stats:{$institut->id}");

        return back()->with('success', 'Votre commande a bien été annulée.');
    }

    /**
     * Suivi de commande
     */
    /**
     * Formulaire de récupération des liens de suivi.
     */
    public function formulaireCommandes(string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        return view('boutique.retrouver-commandes', ['institut' => $institut]);
    }

    /**
     * Renvoie par email les liens de suivi des commandes d'un client.
     *
     * Le client n'a pas de compte : on ne peut pas l'authentifier. La parade
     * est de ne RIEN afficher à l'écran (aucune énumération possible) et de
     * n'envoyer les liens que sur l'email déjà enregistré sur la commande.
     */
    public function envoyerLiensCommandes(Request $request, string $slug)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        $this->verifierAcces($institut);

        $data = $request->validate([
            'contact' => 'required|string|min:3|max:255',
        ]);

        // Message strictement identique qu'il y ait des commandes ou non :
        // il ne doit pas permettre de deviner quels numéros sont clients.
        $message = 'Si des commandes correspondent à ces informations, un email vient de vous être envoyé.';

        try {
            $commandes = $this->commandesPourContact($institut, trim($data['contact']));

            $commandes
                ->filter(fn (Commande $c) => filter_var((string) $c->client_email, FILTER_VALIDATE_EMAIL))
                ->groupBy(fn (Commande $c) => mb_strtolower((string) $c->client_email))
                ->each(function (Collection $groupe, string $email) use ($institut) {
                    Mail::to($email)->send(new LiensCommandesClient($institut, $groupe));
                });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error(
                '[Boutique] renvoi des liens de commande : ' . $e->getMessage()
            );
        }

        return redirect()
            ->route('shop.commandes.form', $institut->slug)
            ->with('success', $message);
    }

    /**
     * Commandes d'un établissement correspondant à un email ou un téléphone.
     *
     * Le téléphone est comparé sur les 8 derniers chiffres : cela tolère les
     * formats « 07 01 02 03 04 », « +2250701020304 » ou « 0701020304 ».
     *
     * @return Collection<int, Commande>
     */
    private function commandesPourContact(Institut $institut, string $contact): Collection
    {
        $query = Commande::withoutGlobalScope(InstitutScope::class)
            ->where('commandes.institut_id', $institut->id)
            ->orderByDesc('commandes.created_at')
            ->limit(20);

        if (str_contains($contact, '@')) {
            return $query
                ->whereRaw('LOWER(commandes.client_email) = ?', [mb_strtolower($contact)])
                ->get();
        }

        $chiffres = preg_replace('/\D+/', '', $contact);

        // Moins de 8 chiffres : la recherche serait trop large pour être fiable
        if (strlen((string) $chiffres) < 8) {
            return collect();
        }

        $fin = substr($chiffres, -8);

        return $query->whereRaw(
            "REPLACE(REPLACE(REPLACE(REPLACE(commandes.client_telephone,' ',''),'-',''),'.',''),'+','') LIKE ?",
            ['%' . $fin . '%']
        )->get();
    }

    public function suivreCommande(string $slug, string $numero)
    {
        $institut = Institut::where('slug', $slug)->firstOrFail();

        // Suivi public : ne pas appliquer le scope « établissement courant »
        $commande = Commande::withoutGlobalScope(InstitutScope::class)
            ->where('commandes.numero', $numero)
            ->where('commandes.institut_id', $institut->id)
            ->with('items')
            ->firstOrFail();

        return view('boutique.suivi', [
            'institut' => $institut,
            'commande' => $commande,
        ]);
    }

    private function vueActive(?string $vue, int $nbProduits, bool $aCarte): string
    {
        if ($vue === 'carte' && $aCarte) {
            return 'carte';
        }

        if ($vue === 'produits' && $nbProduits > 0) {
            return 'produits';
        }

        if ($nbProduits > 0) {
            return 'produits';
        }

        return $aCarte ? 'carte' : 'produits';
    }
}
