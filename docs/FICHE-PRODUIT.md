# Fiche produit — création et édition

Contrat du formulaire `dashboard/produits/form.blade.php` (commun à la création
et à l'édition) et du `ProduitController`.

## Champs et règles

| Champ | Obligatoire | Règle |
|---|---|---|
| `nom` | oui | 150 caractères max |
| `categorie_id` | **oui** | doit appartenir à l'établissement |
| `fournisseur_id` | non | fournisseur actif de l'établissement |
| `reference` | non | 50 caractères max |
| `code_barre` | non | **unique par établissement** (hors produits supprimés) |
| `prix_vente` | oui | entier ≥ 0, ≥ `prix_achat` |
| `prix_achat` | non | entier ≥ 0 (0 par défaut) |
| `prix_promo` | non | entier ≥ 0, **strictement inférieur** à `prix_vente` |
| `stock` | création seulement | entier ≥ 0 ; en édition, le stock n'est **jamais** modifié ici (Entrée / Correction) |
| `seuil_alerte` | oui | entier ≥ 0 |
| `unite` | non | 30 caractères max, « pièce » par défaut ; une unité hors liste (import) est conservée |
| `description` | non | **éditeur riche**, 20 000 caractères max, HTML assaini (voir ci-dessous) |
| `description_courte` | non | 255 caractères max |
| `photo` | non | image ≤ 5 Mo (fichier téléversé) |
| `photo_url` | non | URL `http(s)` ≤ 2048 ; ignorée si un fichier est téléversé |
| `photos[]` | non | 5 images max, 5 Mo chacune (création uniquement) |
| `image_urls` | non | une adresse par ligne (création uniquement) |
| `visible_boutique` | — | forcée à `false` sans visuel (avertissement) |
| `visible_restaurant` | — | proposé au bar du restaurant (module actif) ; bascule aussi disponible depuis la **liste des produits** |
| `featured` | — | mis en avant dans la boutique |

## Description longue (éditeur riche)

- Le champ est un `<textarea name="description">` **remplacé** par un éditeur
  Quill (`resources/js/quill-editor.js`, chargé uniquement sur ce formulaire).
  Le textarea reste le champ soumis : Quill y réécrit son HTML au `submit`.
- Barre d'outils : titres, gras / italique / souligné / barré, listes, alignement,
  citation, lien, effacer la mise en forme.
- **Assainissement à l'enregistrement** (`App\Support\HtmlRiche::nettoyer`) :
  balises autorisées uniquement (`p, br, strong, b, em, i, u, s, ul, ol, li,
  h2, h3, h4, blockquote, a, span`), suppression des attributs `on*`, des liens
  `javascript:` et des résidus Quill (`data-list`, `contenteditable`, `class`,
  `<span class="ql-ui">`, puces `<ol>` converties en `<ul>`).
- **Rendu** (`HtmlRiche::rendre`) : HTML nettoyé ; une description historique en
  texte brut garde ses retours à la ligne (`nl2br`). Classe `.contenu-riche`
  pour rétablir les styles que Preflight neutralise.
- Métadonnées (`og:description`, JSON-LD) : `HtmlRiche::texte()` (texte brut).

## Images

- `produits.photo` et `produit_images.chemin` acceptent un chemin local **ou**
  une URL `http(s)` (colonnes en `TEXT` depuis la migration
  `2026_12_08_100005`, un varchar(255) tronquait les longues adresses).
- `Produit::urlImage()` centralise l'affichage (liste, fiche, caisse, boutique,
  galerie) : URL intacte si `http(s)://`, sinon `/storage/…`.
- `ImageVariants` ne génère aucune vignette pour une URL distante.
- Suppression : le disque n'est touché que pour un fichier local.
- Un fichier téléversé est toujours prioritaire sur `photo_url`.
- Sans photo principale, la première image de la galerie devient la couverture.

## Visibilité au bar depuis la liste

- Icône verre dans la colonne **Actions** (à côté des bascules boutique et
  vedette), sans rechargement de page : `POST dashboard.produits.toggle-bar`
  répond en JSON et met à jour l'état local.
- Le bouton n'est rendu **que** si `auth()->user()->aModule('restaurant')` ;
  sinon l'URL injectée dans le composant vaut `null` et aucune action n'est
  possible.
- La route elle-même répond **403** sans le module : une requête forgée ne peut
  pas modifier un réglage qui ne concerne pas l'établissement.

## Points d'attention (bugs corrigés)

1. `@push('styles')` / `@push('scripts')` doivent rester **à l'intérieur** de
   `<x-dashboard-layout>` : placés après, les stacks sont déjà rendus et
   l'éditeur riche ne se charge pas.
2. Le scanner de code-barres de cette page est le composant **local**
   (`window.scannerCodeBarre` défini dans le formulaire) : il remplit le champ
   et ne soumet jamais le formulaire. Celui de la caisse (qui interroge l'API et
   remplit le panier) n'a rien à faire ici.
3. L'aperçu de la photo principale utilise `photo_url` (galerie ⭐ comprise),
   pas seulement la colonne `photo`.
