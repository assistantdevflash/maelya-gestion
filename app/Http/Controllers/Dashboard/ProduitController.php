<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CategorieProduit;
use App\Models\Produit;
use App\Models\ProduitImage;
use App\Support\HtmlRiche;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProduitController extends Controller
{
    public function index(Request $request)
    {
        $recherche = trim((string) $request->input('q'));
        $stock     = (string) $request->input('stock');
        $tri       = (string) $request->input('tri', 'nom');

        $produits = Produit::with(['categorie', 'fournisseur'])->withCount('images')
            ->when($recherche !== '', fn ($q) => $q->where(function ($q) use ($recherche) {
                $like = "%{$recherche}%";
                $q->where('nom', 'like', $like)
                  ->orWhere('reference', 'like', $like)
                  ->orWhere('code_barre', 'like', $like);
            }))
            ->when($request->input('categorie'), fn ($q, $catId) => $q->where('categorie_id', $catId))
            ->when($stock === 'rupture', fn ($q) => $q->where('stock', '<=', 0))
            ->when($stock === 'bas', fn ($q) => $q->whereColumn('stock', '<=', 'seuil_alerte'))
            ->when($request->boolean('masques'), fn ($q) => $q->where('visible_boutique', false))
            ->when(true, function ($q) use ($tri) {
                match ($tri) {
                    'stock'     => $q->orderBy('stock'),
                    'prix'      => $q->orderByDesc('prix_vente'),
                    'recent'    => $q->latest(),
                    default     => $q->orderBy('nom'),
                };
            })
            ->paginate(25)
            ->withQueryString();

        $categories = CategorieProduit::orderBy('nom')->get();

        return view('dashboard.produits.index', compact('produits', 'categories', 'recherche', 'stock', 'tri'));
    }

    // ─── Import CSV ──────────────────────────────────────────────────────

    private const COLONNES_IMPORT = ['nom', 'reference', 'prix_achat', 'prix_vente', 'stock', 'seuil_alerte', 'unite'];

    public function importForm()
    {
        return view('dashboard.produits.import');
    }

    /** Gabarit CSV prêt à remplir (avec la bonne en-tête). */
    public function importModele()
    {
        $contenu = "nom;reference;prix_achat;prix_vente;stock;seuil_alerte;unite\n"
            . "Huile de ricin;HUIL-001;2500;4500;10;3;flacon\n";

        return response($contenu, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="modele-produits.csv"',
        ]);
    }

    /**
     * Import de produits depuis un fichier CSV.
     *
     * La référence sert de clé : une ligne dont la référence existe déjà met
     * le produit à jour, sinon il est créé. Une ligne invalide n'interrompt
     * pas l'import, elle est signalée dans le rapport.
     */
    public function import(Request $request)
    {
        $request->validate([
            'fichier' => ['required', 'file', 'mimes:csv,txt', 'max:4096'],
        ]);

        $handle = fopen($request->file('fichier')->getRealPath(), 'r');
        if (! $handle) {
            return back()->with('error', 'Fichier illisible.');
        }

        // Détection du séparateur sur la première ligne
        $premiere = fgets($handle);
        rewind($handle);
        $separateur = substr_count((string) $premiere, ';') >= substr_count((string) $premiere, ',') ? ';' : ',';

        $entetes = array_map(
            fn ($h) => strtolower(trim(str_replace('\xEF\xBB\xBF', '', $h))),
            (array) fgetcsv($handle, 0, $separateur)
        );

        $manquantes = array_diff(['nom', 'prix_vente'], $entetes);
        if ($manquantes !== []) {
            fclose($handle);

            return back()->with('error', 'Colonnes manquantes : ' . implode(', ', $manquantes) . '.');
        }

        $crees = $maj = 0;
        $erreurs = [];
        $ligne = 1;

        while (($valeurs = fgetcsv($handle, 0, $separateur)) !== false) {
            $ligne++;

            if (count(array_filter($valeurs, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $donnees = [];
            foreach ($entetes as $i => $colonne) {
                $donnees[$colonne] = isset($valeurs[$i]) ? trim((string) $valeurs[$i]) : null;
            }

            $nom = $donnees['nom'] ?? '';
            if ($nom === '') {
                $erreurs[] = "Ligne {$ligne} : nom vide";
                continue;
            }

            $attributs = [
                'nom'          => mb_substr($nom, 0, 150),
                'reference'    => $donnees['reference'] ?: null,
                'prix_achat'   => max(0, (int) ($donnees['prix_achat'] ?? 0)),
                'prix_vente'   => max(0, (int) ($donnees['prix_vente'] ?? 0)),
                'seuil_alerte' => max(0, (int) ($donnees['seuil_alerte'] ?? 0)),
                'unite'        => mb_substr($donnees['unite'] ?: 'unité', 0, 30),
            ];

            if ($attributs['prix_vente'] <= 0) {
                $erreurs[] = "Ligne {$ligne} : prix de vente invalide";
                continue;
            }

            $existant = $attributs['reference']
                ? Produit::where('reference', $attributs['reference'])->first()
                : null;

            if ($existant) {
                $existant->update($attributs);
                $maj++;
                continue;
            }

            // Le stock initial n'est appliqué qu'à la création : un import ne
            // doit pas écraser un stock géré par les mouvements.
            Produit::create($attributs + [
                'stock'            => max(0, (int) ($donnees['stock'] ?? 0)),
                'actif'            => true,
                'visible_boutique' => false,
            ]);
            $crees++;
        }

        fclose($handle);

        Cache::forget('caisse_catalog_' . (session('current_institut_id', Auth::user()->institut_id)));
        Cache::forget('boutique_' . (session('current_institut_id', Auth::user()->institut_id)) . '_produits');

        $message = \App\Helpers\TexteHelper::pluriel($crees, 'produit créé', 'produits créés')
            . ', ' . $maj . ' mis à jour.';

        return redirect()->route('dashboard.produits.index')
            ->with('success', $message)
            ->with('import_erreurs', array_slice($erreurs, 0, 20));
    }

    /**
     * Actions groupées : catégorie, visibilité boutique, activation.
     */
    public function actionsGroupees(Request $request)
    {
        $data = $request->validate([
            'ids'            => ['required', 'array', 'min:1'],
            'ids.*'          => ['uuid'],
            'action'         => ['required', 'in:categorie,boutique_on,boutique_off,activer,desactiver'],
            'categorie_id'   => ['nullable', 'uuid', 'exists:categories_produits,id'],
        ]);

        // Le scope d'établissement garantit qu'on ne touche qu'à ses produits
        $produits = Produit::whereIn('id', $data['ids']);
        $nb = (clone $produits)->count();

        $avertissement = null;

        match ($data['action']) {
            'categorie'    => $produits->update(['categorie_id' => $data['categorie_id'] ?? null]),
            'boutique_on'  => (function () use ($produits, &$nb, &$avertissement) {
                // Seuls les produits avec un visuel peuvent être publiés
                $publies = (clone $produits)
                    ->where(fn ($q) => $q->whereNotNull('photo')->orWhereHas('images'))
                    ->update(['visible_boutique' => true]);

                $ignores = $nb - $publies;
                $nb = $publies;

                if ($ignores > 0) {
                    $avertissement = \App\Helpers\TexteHelper::pluriel($ignores, 'produit sans image ignoré', 'produits sans image ignorés')
                        . ' : ajoutez un visuel pour les publier.';
                }
            })(),
            'boutique_off' => $produits->update(['visible_boutique' => false]),
            'activer'      => $produits->update(['actif' => true]),
            'desactiver'   => $produits->update(['actif' => false]),
        };

        $redirection = back()->with('success', \App\Helpers\TexteHelper::pluriel($nb, 'produit modifié', 'produits modifiés') . '.');

        if ($avertissement) {
            $redirection->with('warning', $avertissement);
        }

        return $redirection;
    }

    /**
     * Fiche produit : la ressource excluait `show`, donc un produit n'avait
     * aucune page de détail — impossible de consulter son historique.
     */
    public function show(Produit $produit)
    {
        $produit->load(['categorie', 'images']);

        $mouvements = $produit->mouvements()
            ->with('user:id,prenom,nom_famille')
            ->latest()
            ->limit(30)
            ->get();

        // Dernières ventes de ce produit (caisse + factures)
        $ventes = \App\Models\VenteItem::query()
            ->where('type', 'produit')
            ->where('item_id', $produit->id)
            ->with('vente:id,numero_facture,created_at,total')
            ->latest()
            ->limit(10)
            ->get();

        $totalSorti = (int) $produit->mouvements()
            ->whereIn('type', ['sortie_vente'])
            ->sum('quantite');

        return view('dashboard.produits.show', [
            'produit'     => $produit,
            'mouvements'  => $mouvements,
            'ventes'      => $ventes,
            'totalSorti'  => $totalSorti,
            'valeurStock' => (int) $produit->stock * (int) ($produit->cout_moyen_pondere ?: $produit->prix_achat),
        ]);
    }

    public function create()
    {
        $categories = CategorieProduit::orderBy('nom')->get();
        $fournisseurs = \App\Models\Fournisseur::where('actif', true)->orderBy('nom')->get(['id', 'nom']);
        return view('dashboard.produits.create', compact('categories', 'fournisseurs'));
    }

    public function store(Request $request)
    {
        $institutId = Auth::user()->currentInstitutId();

        $data = $this->valider($request, $institutId);

        if (isset($data['prix_achat']) && $data['prix_vente'] < $data['prix_achat']) {
            return back()->withErrors(['prix_vente' => 'Le prix de vente ne peut pas être inférieur au prix d\'achat.'])->withInput();
        }

        $data['prix_achat'] = $data['prix_achat'] ?? 0;
        $data['unite'] = filled($data['unite'] ?? null) ? $data['unite'] : 'pièce';
        $data['featured'] = $request->boolean('featured', false);
        $data['visible_restaurant'] = $request->boolean('visible_restaurant', true);

        // Photo : fichier téléversé prioritaire, sinon URL saisie à la main.
        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('produits', 'public');
        } elseif (filled($data['photo_url'] ?? null)) {
            $data['photo'] = trim($data['photo_url']);
        }

        unset($data['photo_url'], $data['photos'], $data['image_urls']);

        // Un produit sans visuel ne s'affiche pas en boutique : la vitrine
        // montrerait un pictogramme gris à la place de la photo.
        $demandeBoutique = $request->boolean('visible_boutique', true);
        $data['visible_boutique'] = $demandeBoutique && filled($data['photo'] ?? null);
        $sansImage = $demandeBoutique && ! $data['visible_boutique'];

        $produit = Produit::create($data);

        // Galerie fournie dès la création (fichiers et/ou adresses).
        $imagesCreees = $this->creerGalerie(
            $produit,
            $request->file('photos', []) ?: [],
            (string) $request->input('image_urls', '')
        );

        // Sans photo principale, la première image de la galerie fait couverture.
        if (! filled($produit->photo) && $imagesCreees > 0) {
            $produit->images()->orderBy('ordre')->first()?->update(['is_principale' => true]);
        }

        $this->viderCaches($produit->institut_id);

        $redirection = redirect()->route('dashboard.produits.index')
            ->with('success', 'Produit ajouté.');

        if ($sansImage) {
            $redirection->with('warning', 'Ajoutez une image au produit pour l\'afficher dans la boutique.');
        }

        return $redirection;
    }

    public function edit(Produit $produit)
    {
        $categories = CategorieProduit::orderBy('nom')->get();
        $fournisseurs = \App\Models\Fournisseur::where('actif', true)->orderBy('nom')->get(['id', 'nom']);
        $images = $produit->images()->orderBy('ordre')->get();
        return view('dashboard.produits.edit', compact('produit', 'categories', 'fournisseurs', 'images'));
    }

    public function update(Request $request, Produit $produit)
    {
        $data = $this->valider($request, $produit->institut_id, $produit);

        if (isset($data['prix_achat']) && $data['prix_vente'] < $data['prix_achat']) {
            return back()->withErrors(['prix_vente' => 'Le prix de vente ne peut pas être inférieur au prix d\'achat.'])->withInput();
        }

        $data['prix_achat'] = $data['prix_achat'] ?? 0;
        $data['featured'] = $request->boolean('featured', false);
        $data['visible_restaurant'] = $request->boolean('visible_restaurant', true);

        // Photo : fichier téléversé prioritaire, sinon URL saisie à la main.
        if ($request->hasFile('photo')) {
            $this->supprimerFichierPhoto($produit->photo);
            $data['photo'] = $request->file('photo')->store('produits', 'public');
        } elseif (filled($data['photo_url'] ?? null)) {
            $this->supprimerFichierPhoto($produit->photo);
            $data['photo'] = trim($data['photo_url']);
        } elseif ($request->input('supprimer_photo')) {
            $this->supprimerFichierPhoto($produit->photo);
            $data['photo'] = null;
        }

        unset($data['photo_url']);

        // Publication possible seulement si le produit a un visuel :
        // photo envoyée, photo conservée, ou galerie existante.
        $auraUneImage = filled($data['photo'] ?? null) || $produit->aUneImage();
        $demandeBoutique = $request->boolean('visible_boutique', true);
        $data['visible_boutique'] = $demandeBoutique && $auraUneImage;
        $sansImage = $demandeBoutique && ! $data['visible_boutique'];

        $produit->update($data);

        $this->viderCaches($produit->institut_id);

        $redirection = redirect()->route('dashboard.produits.index')
            ->with('success', 'Produit mis à jour.');

        if ($sansImage) {
            $redirection->with('warning', 'Ajoutez une image au produit pour l\'afficher dans la boutique.');
        }

        return $redirection;
    }

    /**
     * Règles communes à la création et à la modification.
     *
     * La catégorie est obligatoire (le formulaire, les filtres et la boutique
     * la supposent) et le code-barres doit rester unique par établissement :
     * deux produits partageant un code rendraient le scan de la caisse ambigu.
     */
    private function valider(Request $request, ?string $institutId, ?Produit $produit = null): array
    {
        $ignore = $produit?->id;

        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'],
            'categorie_id' => ['required', 'uuid'],
            'fournisseur_id' => ['nullable', 'uuid', 'exists:fournisseurs,id'],
            'reference' => ['nullable', 'string', 'max:50'],
            'code_barre' => [
                'nullable', 'string', 'max:50',
                Rule::unique('produits', 'code_barre')
                    ->where('institut_id', $institutId)
                    ->whereNull('deleted_at')
                    ->ignore($ignore),
            ],
            'prix_achat' => ['nullable', 'integer', 'min:0'],
            'prix_vente' => ['required', 'integer', 'min:0'],
            'prix_promo' => ['nullable', 'integer', 'min:0', 'lt:prix_vente'],
            'stock' => [$produit ? 'nullable' : 'required', 'integer', 'min:0'],
            'seuil_alerte' => ['required', 'integer', 'min:0'],
            'unite' => ['nullable', 'string', 'max:30'],
            // Description riche : le HTML pèse plus lourd qu'un texte simple.
            'description' => ['nullable', 'string', 'max:20000'],
            'description_courte' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'max:5120'],
            'photo_url' => ['nullable', 'url:http,https', 'max:2048'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['image', 'max:5120'],
            'image_urls' => ['nullable', 'string', 'max:5000'],
        ], [
            'photo_url.url' => 'L\'adresse de l\'image doit commencer par http:// ou https://.',
            'categorie_id.required' => 'Choisissez une catégorie.',
            'code_barre.unique' => 'Ce code-barres est déjà utilisé par un autre produit.',
        ]);

        // La catégorie doit appartenir à l'établissement courant.
        $categorieValide = CategorieProduit::query()->whereKey($data['categorie_id'])->exists();
        if (! $categorieValide) {
            throw ValidationException::withMessages(['categorie_id' => 'Cette catégorie est introuvable.']);
        }

        if (array_key_exists('description', $data)) {
            $data['description'] = HtmlRiche::nettoyer($data['description']);
        }

        // Sur une modification, le stock ne se change pas ici (Entrée / Correction).
        if ($produit) {
            unset($data['stock']);
        }

        return $data;
    }

    /**
     * Crée les images de galerie fournies à la création (fichiers + adresses).
     */
    private function creerGalerie(Produit $produit, array $fichiers, string $adresses): int
    {
        $urls = collect(preg_split('/\r\n|\r|\n/', $adresses) ?: [])
            ->map(fn ($url) => trim((string) $url))
            ->filter(fn ($url) => $url !== '')
            ->filter(fn ($url) => filter_var($url, FILTER_VALIDATE_URL) !== false
                && preg_match('#^https?://#i', $url) === 1)
            ->values();

        $placeRestante = 5;
        $ordre = 1;
        $creees = 0;

        foreach ($fichiers as $fichier) {
            if ($placeRestante <= 0) {
                break;
            }

            ProduitImage::create([
                'produit_id' => $produit->id,
                'chemin' => $fichier->store('produits/galerie', 'public'),
                'ordre' => $ordre++,
                'is_principale' => false,
            ]);

            $placeRestante--;
            $creees++;
        }

        foreach ($urls as $url) {
            if ($placeRestante <= 0) {
                break;
            }

            ProduitImage::create([
                'produit_id' => $produit->id,
                'chemin' => $url,
                'ordre' => $ordre++,
                'is_principale' => false,
            ]);

            $placeRestante--;
            $creees++;
        }

        return $creees;
    }

    private function viderCaches(string $institutId): void
    {
        Cache::forget('caisse_catalog_'.$institutId);
        Cache::forget('boutique_'.$institutId.'_produits');
    }

    /** Supprime le fichier local d'un visuel — jamais une URL distante. */
    private function supprimerFichierPhoto(?string $photo): void
    {
        if (! $photo || preg_match('#^https?://#i', $photo) === 1) {
            return;
        }

        if (\Storage::disk('public')->exists($photo)) {
            \Storage::disk('public')->delete($photo);
        }
    }

    public function destroy(Produit $produit)
    {
        $institutId = $produit->institut_id;
        $produit->delete();

        // Vider le cache de la caisse ET de la boutique
        Cache::forget('caisse_catalog_' . $institutId);
        Cache::forget('boutique_' . $institutId . '_produits');

        return redirect()->route('dashboard.produits.index')
            ->with('success', 'Produit supprimé.');
    }

    /**
     * Recherche d'un produit par code-barres (utilisé par le scan caméra de la caisse).
     */
    public function rechercheParCodeBarre(Request $request)
    {
        $code = trim((string) $request->query('code'));
        abort_if($code === '', 422, 'Code-barres manquant.');

        $institutId = session('current_institut_id', \Illuminate\Support\Facades\Auth::user()->institut_id);

        $produit = Produit::where('institut_id', $institutId)
            ->where('code_barre', $code)
            ->where('actif', true)
            ->first(['id', 'nom', 'prix_vente', 'stock', 'code_barre']);

        if (! $produit) {
            return response()->json(['found' => false], 404);
        }

        return response()->json([
            'found'      => true,
            'id'         => $produit->id,
            'nom'        => $produit->nom,
            'prix'       => (int) $produit->prix_vente,
            'stock'      => (int) $produit->stock,
            'code_barre' => $produit->code_barre,
        ]);
    }

    /**
     * Basculer la visibilité boutique d'un produit
     */
    public function toggleVisible(Request $request, Produit $produit)
    {
        $newValue = ! $produit->visible_boutique;

        if ($newValue && ! $produit->aUneImage()) {
            $message = "« {$produit->nom} » n'a pas d'image : ajoutez-en une pour l'afficher dans la boutique.";

            return $request->wantsJson()
                ? response()->json(['ok' => false, 'message' => $message], 422)
                : back()->with('error', $message);
        }

        $produit->update(['visible_boutique' => $newValue]);
        Cache::forget('boutique_' . $produit->institut_id . '_produits');
        Cache::forget('caisse_catalog_' . $produit->institut_id);

        $message = $newValue
            ? "« {$produit->nom} » visible dans la boutique."
            : "« {$produit->nom} » masqué dans la boutique.";

        // La liste met à jour la ligne sans recharger la page.
        return $request->wantsJson()
            ? response()->json(['ok' => true, 'visible_boutique' => $newValue, 'message' => $message])
            : back()->with('success', $message);
    }

    /**
     * Basculer la visibilité au bar du restaurant.
     *
     * Réservé aux établissements qui ont la couche restaurant : la route est
     * refusée (403) sinon, pour qu'aucune requête forgée ne modifie un réglage
     * qui ne concerne pas l'établissement.
     */
    public function toggleBar(Request $request, Produit $produit)
    {
        if (! Auth::user()->aModule('restaurant')) {
            abort(403, 'Le module restaurant n\'est pas actif pour cet établissement.');
        }

        $newValue = ! $produit->visible_restaurant;
        $produit->update(['visible_restaurant' => $newValue]);

        Cache::forget('caisse_catalog_'.$produit->institut_id);

        $message = $newValue
            ? "« {$produit->nom} » proposé au bar du restaurant."
            : "« {$produit->nom} » retiré du bar (il reste au catalogue).";

        return $request->wantsJson()
            ? response()->json(['ok' => true, 'visible_restaurant' => $newValue, 'message' => $message])
            : back()->with('success', $message);
    }

    /**
     * Basculer le statut "en vedette" d'un produit
     */
    public function toggleFeatured(Request $request, Produit $produit)
    {
        $newValue = ! $produit->featured;
        $produit->update(['featured' => $newValue]);
        Cache::forget('boutique_' . $produit->institut_id . '_produits');

        $message = $newValue
            ? "« {$produit->nom} » mis en vedette."
            : "« {$produit->nom} » retiré des vedettes.";

        return $request->wantsJson()
            ? response()->json(['ok' => true, 'featured' => $newValue, 'message' => $message])
            : back()->with('success', $message);
    }
}
