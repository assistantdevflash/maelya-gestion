# Évolution de la boutique en ligne — document d'implémentation

> Document de conception établi le 29/12/2026, préalable à l'implémentation.
> Il couvre les **5 lots** (0 à 4) validés par le propriétaire : design, fonctionnalités
> et ergonomie de la boutique publique **et** des écrans de pilotage.
>
> Documents liés : [DOCUMENTATION-TECHNIQUE-BOUTIQUE.md](./DOCUMENTATION-TECHNIQUE-BOUTIQUE.md),
> [module-boutique-en-ligne.md](./module-boutique-en-ligne.md),
> [GUIDE-TEST-BOUTIQUE.md](./GUIDE-TEST-BOUTIQUE.md), [CONTEXTE-PROJET.md](./CONTEXTE-PROJET.md).

---

## 1. Objectif

Rendre la boutique en ligne **professionnelle** sur trois axes :

- **Design** — identité, hiérarchie visuelle, réassurance, cohérence entre les pages.
- **Fonctionnalités** — click & collect, recherche et filtres, avis clients, code promo,
  fidélité, suivi de la tournée, pilotage propriétaire.
- **Ergonomie** — parcours mobile, panier lisible, action toujours visible, moins de frictions.

Contraintes : application **en production** (LWS cPanel, pas de Node.js), aucun build côté
serveur, aucune régression sur les écrans existants. Chaque lot est livrable et déployable
**indépendamment** (tests + build + commit + commande de déploiement).

---

## 2. Décisions validées (29/12/2026)

| # | Sujet | Décision | Traduction technique |
|---|---|---|---|
| 1 | Compte client | **Optionnel** | La commande invité reste le chemin par défaut. Un espace « Mon compte » est proposé via un **lien magique** (e-mail signé, sans mot de passe) — **lot 4**. |
| 2 | Click & collect | **Oui** | Mode de réception `livraison` \| `retrait` au checkout ; en retrait : frais = 0, adresse masquée, coordonnées de la boutique affichées — **lot 1**. |
| 3 | Code promo & fidélité | **Actifs dès le lot 2** | Code promo saisi dans le panier (réutilise `CodeReductionService`) ; points fidélité crédités à l'encaissement de la commande — **lot 2**. |
| 4 | Avis produits | **Modération a priori** | Un avis est créé en statut `en_attente` ; il n'est publié qu'après validation dans le dashboard — **lot 2**. |
| 5 | Paiement en ligne | **Inchangé** | Le flux `PaymentGatewayManager` / GeniusPay existant n'est pas modifié ; seuls des tests de non-régression sont ajoutés. |
| 6 | Créneaux de livraison | **Fixes** (Matin 8h-12h, Après-midi 12h-16h, Soir 16h-19h) **mais le propriétaire doit voir le détail** | Le créneau choisi s'affiche partout : fiche commande, liste (avec filtre), tournée du jour, bon de livraison, e-mail, export CSV — **lot 1** (fiche + liste) puis **lot 3** (tournée). Pas de paramétrage des créneaux. |

---

## 3. Principes et contraintes

1. **Production stable** : migrations additives uniquement (colonnes nullables ou avec valeur
   par défaut) ; les anciennes commandes et l'ancien panier `localStorage` restent valides.
2. **Dégradation progressive** : chaque page publique reste **rendue côté serveur** et
   fonctionne sans JavaScript (formulaires GET/POST classiques). Alpine ne sert qu'à améliorer
   (suggestions, panier, toasts).
3. **Build en local** : `npm run build` + commit des assets (`public/build/…`), jamais de build
   sur le serveur. `php artisan view:cache` avant commit pour détecter une vue cassée.
4. **Tests obligatoires** : tests Feature PHPUnit pour chaque comportement ajouté (chemin
   nominal + refus), suite complète avant commit, vérification navigateur (Playwright) pour
   les interactions (panier, checkout, filtres, avis, kanban).
5. **Code promo & fidélité** : ne pas dupliquer les règles — tout passe par les services
   existants (`CodeReductionService`, `FideliteService`).
6. **Toasts** : le système de toast du dashboard (`maelyaAjax.toast` dans
   `resources/js/ajax-crud.js`) **n'est pas chargé** sur les pages publiques (la boutique
   charge `resources/js/public.js`, Alpine seul). Le lot 0 extrait le toast dans un module
   partagé (voir §5.2).
7. **Convention de nommage** : routes publiques `shop.*`, routes tableau de bord
   `dashboard.boutique.*` ; le tableau de bord garde la convention AJAX « fragment serveur »
   (`maelyaAjax.page` + `data-ajax`) pour les nouveaux écrans (avis, kanban).
8. **Sécurité** : liens de suivi/compte signés (`URL::signedRoute` /
   `temporarySignedRoute`), `throttle` sur tous les endpoints publics d'écriture, pas
   d'énumération (message identique en cas de contact inconnu), pas de confiance aux prix
   ou totaux postés par le navigateur (toujours recalculés côté serveur).

---

## 4. État des lieux (référence avant travaux)

### 4.1 Routes publiques actuelles (`routes/web.php`, préfixe `/shop`, nom `shop.*`)

| Méthode | URI | Contrôleur | Nom |
|---|---|---|---|
| GET | `/{slug}` | `BoutiqueController@index` | `shop.index` |
| GET | `/{slug}/produit/{id}` | `BoutiqueController@produit` | `shop.produit` |
| GET | `/{slug}/commander` | `BoutiqueController@commanderForm` | `shop.commander.form` |
| POST | `/{slug}/commander` (throttle:10,1) | `BoutiqueController@commander` | `shop.commander` |
| GET | `/{slug}/commande/{numero}` (signed) | `BoutiqueController@suivreCommande` | `shop.suivi` |
| GET/POST | `/{slug}/mes-commandes` (throttle:5,1) | `BoutiqueController@formulaireCommandes` / `envoyerLiensCommandes` | `shop.commandes.form` / `shop.commandes.envoyer` |
| POST | `/{slug}/commande/{numero}/annuler` (signed) | `BoutiqueController@annulerParClient` | `shop.annuler` |
| GET | `/{slug}/commande/{numero}/paiement/{etat}` (signed) | `BoutiqueController@retourPaiement` | `shop.paiement.retour` |

### 4.2 Routes tableau de bord (`dashboard.boutique.*`)

`config.index`, `config.update`, `config.vider-cache`, `config.marketing`,
`config.facebook.save`, `config.facebook.disconnect`, `commandes.index`, `commandes.export`,
`commandes.count-nouvelles`, `commandes.show`, `commandes.facture`,
`commandes.bon-livraison`, `commandes.statut`, `commandes.payer`, `commandes.notes`,
`commandes.update`, `commandes.destroy`, `commandes.actions-groupees`.

### 4.3 Modèles et tables utiles

| Table | Champs clés |
|---|---|
| `instituts` | `boutique_active`, `boutique_frais_livraison`, `boutique_zones_livraison` (json : `nom`, `frais`, `delai`), `boutique_delai_livraison`, `boutique_conditions`, `facebook_pixel_id`, `adresse`, `ville`, `telephone`, `slug`, `couleur_*` |
| `commandes` | `numero`, `token`, `client_*` (`prenom`, `nom`, `telephone`, `email`, `adresse` **NOT NULL**), `sous_total`, `frais_livraison`, `total`, `statut` (`nouvelle`, `acceptee`, `en_preparation`, `en_livraison`, `livree`, `annulee`, `refusee`), `date_livraison_prevue`, `creneau_livraison`, `stock_decremente_at`, `relance_envoyee_at`, `annulee_par`, `motif_annulation`, `payee`, `mode_paiement`, `notes_*` |
| `commande_items` | `commande_id`, `produit_id`, `prestation_id` (plats), `nom_snapshot`, `prix_snapshot`, `quantite`, `sous_total` |
| `produits` | `prix_vente`, `prix_promo`, `stock`, `actif`, `visible_boutique`, `featured`, `description_courte`, `photo`, `categorie_id` |
| `prestations` | `prix`, `prix_boutique`, `visible_boutique`, `photo`, `categorie_id` |
| `codes_reduction` | `code`, `type`, `valeur`, `plafond_remise`, `montant_minimum`, `date_debut`, `date_fin`, `limite_utilisation`, `nb_utilisations`, `actif`, `client_id` |
| `code_reduction_utilisations` | `code_reduction_id`, `institut_id`, `vente_id`, `client_id`, `code`, `montant_remise` (+ colonnes de rattachement modules) |
| `avis_clients` | avis de l'établissement (RDV / vente) — **table distincte** des futurs avis produits |
| `clients` | `prenom`, `nom`, `telephone`, `email`, `adresse`, `points_fidelite`, `fidelite_token`, `actif` |

### 4.4 Services existants à réutiliser

- `App\Services\CommandeService` : `reserverStock()`, `libererStock()`, `encaisser()`
  (crée la `Vente` + lignes, solde le miroir restaurant), `annuler()` (statut + `libererStock()`
  + annulation du miroir restaurant). **Le stock est réservé à l'acceptation** et remis en
  stock à l'annulation/refus.
- `App\Services\CodeReductionService` : `resoudre($code, $brut, $clientId, $institutId)`,
  `enregistrerUtilisation($code, $attributs, $remise)`, `liberer($colonne, $id)`.
- `App\Services\FideliteService` : `attribuerPointsPourVente(Vente, ?userId)`,
  `retirerPointsPourAnnulation(Vente, ?userId)`, `programmeActif($institutId)`.
  **Aucun appel n'existe aujourd'hui pour les ventes boutique.**
- `App\Models\CodeReduction` : `validerPourTotal(int $total, ?string $clientId): ?string`,
  `calculerRemise(int $total): int`, `libelleRemise()`, `statut()`.
- `App\Console\Commands\RelancerCommandes` (`commandes:relances`, planifié 10h) : relance
  e-mail des commandes `nouvelle` non payées depuis 24 h (champ `relance_envoyee_at`).

### 4.5 Vues et JS

| Fichier | Rôle |
|---|---|
| `resources/views/boutique/layouts/app.blade.php` | Layout utilisé par `commander`, `suivi`, `retrouver-commandes` (header/footer **non** inclus : chaque page les porte) |
| `resources/views/boutique/index.blade.php` | Page d'accueil + `x-data="boutique()"` (panier, modale panier, toast local) — **autonome** (`<html>` propre) |
| `resources/views/boutique/produit.blade.php` | Fiche produit + `x-data="ficheProduit()"` (galerie, lightbox) — autonome |
| `resources/views/boutique/commander.blade.php` | Checkout + `x-data="checkout(zones, frais)"` (zones, créneaux, paiement en ligne) |
| `resources/views/boutique/suivi.blade.php` | Suivi signé (timeline, totaux, annulation) |
| `resources/views/boutique/{fermee,produit-indisponible,retrouver-commandes}.blade.php` | Pages annexes |
| `resources/views/boutique/partials/couleurs.blade.php` | Variables CSS + classes `.boutique-*` |
| `resources/views/dashboard/boutique/commandes/{index,_contenu,show,_show}.blade.php` | Gestion des commandes (liste AJAX + fiche) |
| `resources/views/dashboard/boutique/config.blade.php` | Activation, livraison (frais/délai/zones), conditions de vente |
| `resources/views/dashboard/boutique/marketing.blade.php` | Pixel Meta + stats rapides |
| `resources/js/public.js` | Alpine seul (bundle public) — **pas** `app.js` ni `ajax-crud.js` |
| `resources/js/app.js` / `resources/js/ajax-crud.js` | Dashboard (toast `maelyaAjax.toast`, `.maelya-toasts`) |

### 4.6 Manques constatés (motivant les lots)

- Bandeau de réassurance en **bas** de page (après les produits) ; footer minimal ;
  `boutique_conditions` saisie mais **jamais affichée**.
- Pas de badge `-X %` alors que le prix barré est affiché ; pas d'état « Rupture ».
- Panier : ni vignette, ni prix unitaire, ni sous-total par ligne ; total incluant les frais
  fixes **même quand des zones de livraison existent** (« selon votre zone » est écrit mais
  le montant et le total restent `boutique_frais_livraison`).
- Pas de recherche instantanée, filtres limités (catégorie seule), tri sans « Nouveautés »
  ni « Populaires ».
- Pas de click & collect, pas de code promo, pas de fidélité boutique, pas d'avis produits.
- Côté propriétaire : le `creneau_livraison` n'est affiché **que si** `date_livraison_prevue`
  est renseignée (fiche), absent de la liste et de l'export CSV ; pas de tableau de bord
  boutique dédié, pas de tournée, pas de motif de refus guidé, pas de seuil de livraison
  offerte, pas de modération d'avis.

---

## 5. Socle transverse (préparé au lot 0, utilisé ensuite)

### 5.1 Layout public unique

Faire de `boutique/layouts/app.blade.php` **le seul gabarit** des pages publiques
(`index`, `produit`, `commander`, `suivi`, `retrouver-commandes`, `conditions`, `favoris`,
`compte`). Il porte :

- `<head>` : metas communes (description, canonical, robots, Open Graph, Twitter, favicons,
  `@vite([...])`, `@include('boutique.partials.couleurs')`, Meta Pixel) + une section
  `@yield('meta')` / `@push('head')` pour les metas propres (OG image produit, JSON-LD).
- **Header commun** : logo (via `aUnLogo()`), nom + « Boutique en ligne », téléphone/WhatsApp
  de la boutique, bouton partager WhatsApp, lien « Mon compte » (lot 4), bouton panier avec
  badge (branché sur le store panier, §5.3).
- **Bandeau de confiance** (sous le header) : livraison (délai `boutique_delai_livraison`),
  paiement (cash / en ligne si `paiementEnLigne`), retrait en boutique (dès lot 1), suivi.
- `@yield('content')`.
- **Footer complet** : nom, adresse/ville, téléphone, WhatsApp, « Retrouver mes commandes »,
  **CGV** (`shop.conditions`), « Propulsé par Maëlya Gestion ».
- **Drawer panier** (lot 1) + conteneur de toasts (lot 0).
- `@stack('scripts')` + `boutique-toast` global.

Les variables attendues par le layout (`$institut`, `$paiementEnLigne`, etc.) sont fournies
par chaque contrôleur ; prévoir des valeurs par défaut sûres (`??`).

**Piège** : `index.blade.php` et `produit.blade.php` portent aujourd'hui leur propre
`<head>`, `<body>`, JSON-LD et Meta Pixel. La conversion se fait en déplaçant ces blocs vers
les sections du layout, sans changer le contenu rendu (les tests SEO existants doivent
continuer de passer).

### 5.2 Toasts publics — module partagé

Aujourd'hui, `toast()` vit dans `resources/js/ajax-crud.js` (dashboard uniquement). Extraire
l'implémentation dans **`resources/js/toast.js`** (export `toast(texte, type)` — même markup
`.maelya-toasts` / `.maelya-toast-*`, mêmes règles : 5 s succès, 8 s erreur, pause au survol,
doublon remplacé, 4 max) :

```js
// resources/js/toast.js
export function toast(texte, type = 'success') { /* … repris de ajax-crud.js … */ }
```

- `resources/js/app.js` / `resources/js/ajax-crud.js` : `export { toast } from './toast.js'`
  (le dashboard garde `window.maelyaAjax.toast`, aucun changement d'API).
- `resources/js/public.js` : `import { toast } from './toast.js'; window.boutiqueToast = toast;`
- Les CSS `.maelya-toasts` / `.maelya-toast` restent dans `resources/css/app.css`
  (déjà dans le bundle public via `@vite`).

Utilisation dans les pages publiques : `window.boutiqueToast('…', 'error')`. Les toasts
locaux actuels (`boutique()`, `ficheProduit()`, `checkout()`) sont remplacés par cet appel
pour un rendu unique.

### 5.3 Store panier Alpine partagé — `resources/js/boutique.js`

Le panier est aujourd'hui calculé dans `index.blade.php` (`boutique()`) et dupliqué dans
`produit.blade.php` (`ficheProduit()`). Pour le drawer (lot 1) et les lots suivants, créer
un **store Alpine unique** :

```js
// resources/js/boutique.js  (importé par public.js)
export function enregistrerBoutique({ institutId, devise = 'FCFA' }) {
    Alpine.store('panier', { /* … */ });
}
```

- **Clé de stockage inchangée** : `panier_{institutId}` (compatibilité avec les paniers déjà
  dans les navigateurs).
- API : `articles`, `charger()`, `sauvegarder()`, `ajouter(produit)`,
  `augmenter(index)`, `diminuer(index)`, `retirer(index)`, `vider()`,
  `synchroniser(catalogue)` (prix/stock/nom à jour depuis le catalogue de la page ou du
  checkout), `totalArticles`, `sousTotal`, `fraisLivraison`, `total`, `stockMax(item)`.
- Le store est instancié par le layout avec les données de l'institut
  (`institutId`, `fraisLivraison`, `seuilLivraisonGratuite` (lot 3), `aZonesLivraison`,
  `modeReceptionDisponible`).
- Les composants locaux `boutique()`, `ficheProduit()`, `checkout()` deviennent de fins
  adaptateurs qui lisent/écrivent `Alpine.store('panier')` (le catalogue de la page reste
  local).
- `public.js` appelle `enregistrerBoutique()` puis `Alpine.start()`.

### 5.4 Migrations : récapitulatif complet

| Lot | Migration (nom indicatif) | Table | Colonnes / index |
|---|---|---|---|
| 0 | — | — | Aucune migration |
| 1 | `2027_01_10_100001_add_mode_reception_to_commandes` | `commandes` | `mode_reception` string(20) défaut `livraison` (`livraison`\|`retrait`) ; `client_adresse` `text` → **nullable** (`->nullable()->change()`) ; index `['institut_id', 'date_livraison_prevue', 'creneau_livraison']` |
| 2 | `2027_01_10_100002_create_avis_produits_table` | `avis_produits` | `id` uuid, `institut_id` FK, `produit_id` FK cascade, `commande_id` uuid nullable, `client_id` uuid nullable, `auteur_nom` string(100), `note` unsignedTinyInteger (1–5), `commentaire` text nullable, `statut` string(20) défaut `en_attente` (`en_attente`\|`publie`\|`refuse`), `reponse_proprietaire` text nullable, `reponse_le` timestamp nullable, `moderateur_id` uuid nullable, `ip_hash` string(64) nullable, timestamps. Index `(produit_id, statut)`, `(institut_id, statut)` |
| 2 | `2027_01_10_100003_add_promo_to_commandes` | `commandes` + `code_reduction_utilisations` | `commandes.code_reduction_id` uuid nullable FK `codes_reduction` nullOnDelete ; `commandes.code_promo` string(50) nullable ; `commandes.remise` decimal(10,2) défaut 0 ; `code_reduction_utilisations.commande_id` uuid nullable + index |
| 2 | `2027_02_01_100008_add_avis_demande_le_to_commandes` | `commandes` | `avis_demande_le` timestamp nullable — garde d'envoi unique de la demande d'avis après livraison |
| 2 | `2027_01_10_100004_create_alertes_stock_table` | `alertes_stock` | `id` uuid, `institut_id` FK, `produit_id` FK cascade, `contact` string(255) (e-mail ou téléphone normalisé), `email` string nullable, `telephone` string(30) nullable, `envoye_le` timestamp nullable, timestamps. Unique `(produit_id, contact)` ; index `(produit_id, envoye_le)` |
| 3 | `2027_02_01_100001_add_boutique_seuil_livraison_gratuite_to_instituts` | `instituts` | `boutique_seuil_livraison_gratuite` decimal(10,0) nullable (vide = pas de seuil) |
| 4 | `2027_02_01_100002_add_banniere_to_instituts` | `instituts` | `boutique_banniere_titre` string(120) nullable, `boutique_banniere_texte` string(255) nullable, `boutique_banniere_image` string nullable, `boutique_banniere_lien` string(255) nullable |
| 4 | `2027_02_01_100003_create_paniers_boutique_table` | `paniers_boutique` | `id` uuid, `institut_id` FK, `token` string(48) unique, `contact_hash` string(64) nullable, `contact_chiffre` text nullable, `panier` json, `total` decimal(10,2), `relance_envoyee_at` timestamp nullable, `converti_commande_id` uuid nullable, timestamps ; index `(institut_id, relance_envoyee_at)` |
| 4 | `2027_02_01_100004_create_abonnes_newsletter_table` | `abonnes_newsletter` | `id` uuid, `institut_id` FK, `email` string, `optin_le` timestamp, `desinscrit_le` timestamp nullable, unique `(institut_id, email)` |
| 4 | `2027_02_01_100005_add_slug_to_produits_and_categories_produits` | `produits`, `categories_produits` | `produits.slug` string nullable + unique `(institut_id, slug)` ; `categories_produits.slug` string nullable + unique `(institut_id, slug)` (backfill dans la migration + génération à l'enregistrement) |
| 4 | `2027_02_01_100006_create_favoris_clients_table` | `favoris_clients` | `id` uuid, `institut_id` FK, `client_id` FK cascade, `produit_id` FK cascade, timestamps, unique `(client_id, produit_id)` |

Chaque migration doit être **réversible** (`down()` cohérent) et idempotente sur les
colonnes ajoutées après coup (`Schema::hasColumn` comme le font les migrations récentes).

### 5.5 Nouvelles routes (récapitulatif)

| Lot | Route | Méthode | Nom |
|---|---|---|---|
| 0 | `/shop/{slug}/conditions` | GET (throttle:60,1) | `shop.conditions` |
| 1 | `/shop/{slug}/suggestions?q=` | GET (throttle:60,1) | `shop.suggestions` |
| 1 | checkout : `mode_reception` (champ POST) | — | — |
| 2 | `/shop/{slug}/code-promo` | POST (throttle:30,1) | `shop.code-promo` |
| 2 | `/shop/{slug}/produit/{id}/avis` (lien signé, ouverture préremplie) | GET (signed) | `shop.avis.form` |
| 2 | `/shop/{slug}/produit/{id}/avis` | POST (throttle:5,1) | `shop.avis.store` |
| 2 | `/shop/{slug}/produit/{id}/alerte-stock` | POST (throttle:5,1) | `shop.alerte-stock` |
| 2 | `/shop/{slug}/favoris` + `/shop/{slug}/produits.json?ids[]=` | GET | `shop.favoris`, `shop.produits.json` |
| 2 | `/shop/{slug}/commande/{numero}/panier` (signed) | GET | `shop.recommander` |
| 3 | `/dashboard/boutique` | GET | `dashboard.boutique.dashboard` |
| 3 | `/dashboard/boutique/commandes/kanban` | GET | `dashboard.boutique.commandes.kanban` |
| 3 | `/dashboard/boutique/commandes/tournee` | GET | `dashboard.boutique.commandes.tournee` |
| 3 | `/dashboard/boutique/avis`, `…/avis/{avis}/approuver`, `…/refuser`, `…/repondre` | GET/POST | `dashboard.boutique.avis.*` |
| 4 | `/shop/{slug}/compte`, `…/compte/lien` (POST), `…/compte/entrer/{client}` (GET signed), `…/compte/deconnexion` | GET/POST | `shop.compte.*` |
| 4 | `/shop/{slug}/panier-abandonne` | POST (throttle:10,1) | `shop.panier-abandonne` |
| 4 | `/shop/{slug}/c/{categorie:slug}`, `/shop/{slug}/produit/{slug}` (en plus de `/{id}`) | GET | `shop.categorie`, `shop.produit.slug` |
| 4 | `/shop/{slug}/sitemap.xml`, `/shop/{slug}/newsletter` | GET/POST | `shop.sitemap`, `shop.newsletter` |

---

## 6. Lot 0 — Quick wins : confiance et cohérence

**Objectif** : supprimer les faiblesses visibles sans toucher à la base de données.
**Dépendances** : aucune. **Risque** : faible (mise en page).

### 6.1 Layout unique, header, footer, bandeau de confiance

| Fichier | Changement |
|---|---|
| `resources/views/boutique/layouts/app.blade.php` | Ajouter header commun, bandeau de confiance, footer complet, sections `meta`/`content`/`scripts`, inclusion du partial panier et du conteneur toast |
| `resources/views/boutique/partials/header.blade.php` (nouveau) | Logo, nom, téléphone/WhatsApp, partage, panier |
| `resources/views/boutique/partials/confiance.blade.php` (nouveau) | 3–4 vignettes : Livraison (`boutique_delai_livraison ?: '2-5 jours ouvrables'`), Paiement (`paiementEnLigne` ? cash ou en ligne : cash), Retrait en boutique (activé au lot 1), Suivi |
| `resources/views/boutique/partials/footer.blade.php` (nouveau) | Coordonnées, CGV, « Retrouver mes commandes », « Propulsé par Maëlya Gestion » |
| `resources/views/boutique/index.blade.php` | `@extends('boutique.layouts.app')` ; déplacer head/JSON-LD dans `@push('head')` ; scripts dans `@push('scripts')` ; retirer header/footer/bandeau du bas (le partial confiance remplace le bloc « Info livraison » en bas de page) |
| `resources/views/boutique/produit.blade.php` | Idem (même header/footer, mêmes classes `boutique-soft`, `x-data="ficheProduit()"`) |

**Critère** : le header, le bandeau de confiance et le footer ne sont plus dupliqués ; toutes
les pages publiques les partagent.

### 6.2 CGV publiques (utilise `boutique_conditions`)

- Route `shop.conditions` → `BoutiqueController::conditions(string $slug)` (même contrôle
  d'accès `verifierAcces`), vue `boutique/conditions.blade.php` (layout public) :
  `$institut->boutique_conditions` rendu avec `nl2br(e(...))`, titre + date, lien retour
  boutique, contact.
- Si `boutique_conditions` est vide : texte par défaut (« Les conditions de vente sont
  communiquées par l'établissement — contact : … »).
- Liens : footer, page produit ("Livraison & conditions"), checkout : phrase « En passant
  commande, vous acceptez les [conditions de vente] » (lien, **pas** de nouvelle case à
  cocher obligatoire pour ne pas casser les tests/parcours existants).
- `robots: noindex, follow` (page de contenu légal masqué aux moteurs si souhaité ; à
  défaut `index, follow`).

### 6.3 Cartes produit : badges et états

- **Badge promo** : si `$p->prix_promo` > 0 et < `$p->prix_vente`, calculer
  `-X %` = `round((1 - prix_promo / prix_vente) * 100)` ; badge rouge en haut à gauche.
- **Badge vedette** : conservé (`★ Vedette`) mais ne doit pas chevaucher le badge promo →
  empiler les badges en colonne (top-left) ; `Plus que X` en top-right (ambre) ;
  **`Rupture`** (gris) en top-right si `stock <= 0` (pas de bouton « Ajouter » actif :
  bouton remplacé par un libellé « Rupture de stock » ou désactivé).
- Même logique sur les plats de la carte (pas de stock).
- Ajouter à `produitsJson` la remise calculée (`remise_pourcent`) pour l'affichage rapide
  dans le panier (lot 0 → calcul simple sur `prix_promo`).

### 6.4 Panier « honnête » (sans drawer pour l'instant)

Dans `boutique/index.blade.php` (composant `boutique()` et modale panier) :

- Chaque ligne : **vignette** (`item.photo`, `object-cover` 40×40), nom, **prix unitaire**,
  **sous-total ligne**, quantité − / +, suppression. (La donnée `photo` existe déjà dans
  `produitsJson` ; l'ajouter à `platsJson` : `photo` = `Prestation::urlImage($plat->photo)`.)
- **Frais de livraison** :
  - zones présentes → libellé « Livraison : selon votre zone (à l'étape suivante) » et
    **total = sous-total** (hors livraison) ; ne plus additionner `boutique_frais_livraison`
    au total affiché. Le bouton flottant « Commander » affiche le sous-total (ou
    « + livraison »).
  - sinon → frais fixes ou « Gratuite » (comportement actuel conservé).
  - Si `prix_promo`, le total reste basé sur les prix du panier (déjà resynchronisés).
- Ajouter un bouton « Continuer mes achats » (ferme le panier), un rappel
  `totalArticles` et un compteur accessible (`aria-live`).
- Le contrôle de `stockMax()` (stock nul = illimité) est conservé.
- Le toast local du panier est remplacé par `window.boutiqueToast(...)` (§5.2).

### 6.5 Tests et validation du lot 0

- `BoutiqueQuickWinsTest` (nouveau) :
  - la page d'accueil contient le bandeau de confiance, le footer avec le lien CGV, une
    seule occurrence du header ;
  - la fiche produit utilise le même layout (header + footer) ;
  - badge promo `-20 %` présent pour un produit `prix_vente=5000`, `prix_promo=4000` ;
  - badge `Rupture` pour un produit `stock=0` ;
  - `shop.conditions` → 200, contient le texte de `boutique_conditions` ; boutique fermée →
    page fermée ;
  - avec zones de livraison, la page ne contient plus le libellé « Gratuite » abusif / le
    total du panier n'inclut plus le frais fixe (vérifier le JS généré : `aZonesLivraison`
    et `total` = `sousTotal`).
- Tests existants à faire passer : `BoutiqueVitrineTest` (dont
  `test_les_frais_de_livraison_annoncent_la_zone_quand_elle_existe`,
  `test_la_livraison_offerte_est_annoncee_comme_telle`,
  `test_les_commandes_du_panier_sont_libellees_pour_les_lecteurs_ecran`), `BoutiqueStabiliteTest`,
  `RetrouverCommandesTest`.
- Playwright : vérifier panier (vignettes + sous-totaux), badge promo, CGV, header/footer.
- Build + commit + déploiement (voir §13).

### 6.6 Critères d'acceptation

- [ ] Toutes les pages publiques partagent le même header / footer / bandeau de confiance.
- [ ] Un produit en promo affiche `-X %` ; un produit en rupture affiche `Rupture`.
- [ ] Le panier montre vignette, prix unitaire et sous-total par ligne.
- [ ] Avec des zones de livraison, aucun montant de livraison fixe n'est promis avant le
      choix de la zone.
- [ ] Les CGV sont accessibles depuis le footer et le checkout.
- [ ] Aucune régression SEO (JSON-LD produit toujours présent, canonical identique).
- [ ] Suite complète verte, build commité.

---

## 7. Lot 1 — Parcours d'achat et Click & collect

**Objectif** : accélérer la recherche, rendre le panier accessible partout, proposer le
retrait en boutique et rendre le créneau visible côté propriétaire.
**Dépendances** : lot 0 (layout unique, store panier, toasts).

### 7.1 Drawer panier (store partagé)

- `resources/views/boutique/partials/panier.blade.php` (nouveau) : **drawer latéral**
  (`fixed inset-y-0 right-0 w-full max-w-md`, overlay, `role="dialog"`, `aria-modal`,
  fermeture Échap + clic extérieur, piège de focus) affiché sur **toutes** les pages
  publiques via le layout.
- Branché sur `Alpine.store('panier')` (§5.3) : liste (vignette, nom, PU, sous-total, quantité,
  supprimer), récapitulatif (sous-total, livraison, total), bouton « Commander » vers
  `shop.commander.form`.
- La barre flottante « Commander » reste sur mobile (avec nombre d'articles + montant).
- Le produit et la boutique partagent le même store : ajouter depuis la fiche produit ouvre
  le drawer (`panierOpen = true`) et met à jour le badge du header partout.
- L'ancienne modale centrée de `index.blade.php` est retirée.
- `?panier=1` (retour de fiche) ouvre le drawer (comportement existant conservé).

### 7.2 Recherche instantanée

- Endpoint `GET /shop/{slug}/suggestions?q=` (`BoutiqueController::suggestions`, throttle 60/min) :
  - `q` < 2 caractères → `{ produits: [], categories: [] }` ;
  - produits : `produitsBoutique` (visibilité + stock non exigé), `LIKE` sur `nom`,
    `description_courte`, `description` ; limit 8 ; champs `id`, `nom`, `prix` (effectif),
    `photo` (thumb), `url` (`shop.produit`) ;
  - plats publiés (module restaurant) : même principe (limite 4) avec `type: 'plat'`,
    `url` = `shop.produit` (ou ancre carte) ;
  - categories : `nom` + `url` (`shop.index?categorie=`).
- UI : composant Alpine `rechercheInstant()` (debounce 250 ms, annulation des requêtes
  obsolètes, `AbortController`) ; liste `role="listbox"`, navigation clavier
  (`↑ ↓ Enter Échap`), bouton « Voir tous les résultats » → `GET /shop/{slug}?q=…`.
- Le `<form method="GET">` reste présent (fallback sans JS) : la soumission classique
  continue de fonctionner (tests existants).
- `noindex` inchangé sur `?q=` (déjà géré dans `BoutiqueController::index`).

### 7.3 Filtres et tris

- Paramètres supplémentaires de `index()` : `prix_min`, `prix_max`, `en_stock=1`,
  `en_promo=1`, `vue` (`produits`|`carte`), `tri` étendu : `reco` (défaut),
  `nouveaute` (`created_at DESC`), `populaire` (ventes cumulées via `vente_items`,
  `type='produit'`, sur `produits.id`, fallback `featured`), `prix_asc`, `prix_desc`,
  `nom`, `promo` (`prix_promo` set, tri par remise décroissante).
- `en_stock` : `stock > 0` ; `en_promo` : `prix_promo IS NOT NULL AND prix_promo > 0` ;
  prix : `COALESCE(NULLIF(prix_promo,0), prix_vente)` entre `prix_min` et `prix_max`.
- **Clé de cache** (`boutique:md5(...)`) : ajouter les nouveaux paramètres + la version
  (`max(produits.updated_at)`).
- UI : panneau filtres (repliable sur mobile : bouton « Filtres » avec compteur de filtres
  actifs), chips actives (retirables), lien « Tout effacer » ; conserve `q`, `categorie`,
  `tri`, `vue`.
- `withQueryString()` sur la pagination (déjà présent).
- Canonical : inchangé (catégorie + page ; filtres/tri/recherche restent `noindex, follow`).

### 7.4 Onglets « Boutique » / « Carte » (restaurant)

- Quand `$platsParSection` et `$produits` sont **tous deux** non vides : onglets serveur
  `?vue=produits` (défaut) / `?vue=carte`. Le contenu non sélectionné est rendu mais masqué
  côté serveur (pas de JS requis) ou deux sections avec ancres.
- Si seule la carte existe : affichage direct de la carte (comportement actuel).
- La recherche (`q`) s'applique aux deux, comme aujourd'hui.

### 7.5 Fiche produit : réassurance et partage

- Sous le bouton « Ajouter au panier » : bloc `réassurance` (livraison estimée
  `boutique_delai_livraison`, retrait en boutique si `mode_reception` activé, paiement,
  CGV).
- **Partage** produit : WhatsApp (`wa.me/?text=…` avec URL produit) + copier le lien
  (`navigator.clipboard`, toast de confirmation).
- Le bouton « Ajouter » bloqué quand `stock <= 0` (état rupture déjà présent).
- **Aucun** changement du JSON-LD `Product` (conservé tel quel).

### 7.6 Checkout : livraison ou retrait en boutique (Click & collect)

**Base de données** (migration lot 1) : `commandes.mode_reception` (défaut `livraison`),
`commandes.client_adresse` nullable, index tournée.

**Modèle `Commande`** :
- `mode_reception` dans `$fillable` ;
- `estRetrait(): bool` → `$this->mode_reception === 'retrait'` ;
- `libelleModeReception(): string` → « Livraison à domicile » / « Retrait en boutique ».

**Contrôleur `BoutiqueController::commander()`** :
- validation : `mode_reception` ∈ `livraison,retrait` (défaut `livraison`) ;
  - `livraison` : `adresse` requis, `zone_index` appliqué (frais de la zone ou frais fixe),
    date/créneau facultatifs ;
  - `retrait` : `adresse` ignorée (stockée `null`), **`frais_livraison = 0`**,
    `zone_index` ignoré ; date/créneau = « date / créneau de retrait souhaités »
    (mêmes champs et mêmes libellés de plage horaire).
- Le reste du flux est inchangé (stock, code promo au lot 2, paiement en ligne inchangé,
  e-mails, notifications, miroir restaurant).

**Vue `boutique/commander.blade.php`** :
- Un bloc « Mode de réception » avec deux cartes radio (Livraison à domicile / Retrait en
  boutique — la seconde n'apparaît que si `$institut->adresse` est renseignée ou
  `boutique_active`… à afficher si `adresse` ou `ville` connues).
- En mode **retrait** : masquer zone + adresse ; afficher l'adresse de la boutique, le
  téléphone, les horaires si disponibles et la mention « Gratuit — votre commande vous
  attend en boutique » ; les libellés date/créneau deviennent « Date de retrait (souhaitée) »
  et « Créneau de retrait ».
- Récapitulatif : lignes avec vignettes, sous-total par ligne, remise (lot 2), livraison
  (ou « Retrait en boutique : gratuit »), total.
- Le catalogue de resynchronisation (`$catalogue`) reste inchangé.

**Affichages et documents à adapter** :
- `boutique/suivi.blade.php` : bloc « Adresse de livraison » → « Retrait en boutique » +
  adresse/téléphone de l'institut ; titre « Livraison prévue » → « Retrait prévu » si
  retrait ; **afficher le créneau même si la date est vide** (voir 7.7).
- `pdf/bon-livraison.blade.php` : badge « Bon de livraison » → « Bon de retrait » si
  retrait ; mention du créneau hors du `@if(date)`.
- E-mails : `emails/commande/nouvelle-client.blade.php`, `nouvelle-etablissement.blade.php`,
  `statut-updated-client.blade.php` → mentionner le mode retrait, l'adresse de retrait et la
  **plage horaire** (déjà absente aujourd'hui) ; `emails/commande/relance-client.blade.php`
  idem.
- Dashboard : `dashboard/boutique/commandes/_show.blade.php` (badge « Retrait » à côté du
  statut, bloc « Mode de réception ») ; `_contenu.blade.php` (pastille « Retrait ») ;
  `CommandeController::export` (colonne `Mode`).
- `RestaurantEnLigneService::creerDepuisCommande` : vérifier qu'une commande en retrait crée
  bien le miroir restaurant (le retrait n'a pas de frais de livraison : pas d'impact sur le
  miroir, à couvrir par un test).

**Sécurité / cas limites** :
- Commande retrait sans adresse : `client_adresse` reste `null` (aucune vue ne doit
  planter sur `$commande->client_adresse` — vérifier les usages : fiche, liste, e-mail,
  PDF, export).
- `mode_reception` invalide → 422.
- Les tests existants de `commander` (payload sans `mode_reception`) restent verts grâce au
  défaut `livraison`.

### 7.7 Créneaux : le propriétaire voit le détail (décision #6)

- **Fiche commande** (`dashboard/boutique/commandes/_show.blade.php`) : afficher un bloc
  « Livraison / Retrait » avec :
  - Date prévue (ou « Non définie ») ;
  - **Créneau / plage horaire** dans son propre champ (ne plus l'imbriquer dans
    `@if($commande->date_livraison_prevue)`) — valeur `Matin (8h-12h)`, `Après-midi
    (12h-16h)`, `Soir (16h-19h)`, ou « Non précisé » ;
  - Mode de réception ;
  - Zone / frais.
- **Liste** (`_contenu.blade.php`) : afficher date + créneau sous le numéro client (ou
  colonne) ; ajouter les filtres :
  - `date_livraison` (`aujourd_hui`, `demain`, `semaine`, ou `YYYY-MM-DD`),
  - `creneau` (une des 3 plages ou `aucun`),
  - `mode_reception` (`livraison`|`retrait`).
  `CommandeController::index()` lit ces filtres (mêmes filtres repris par `export`).
- **Export CSV** (`CommandeController::export`) : ajouter `Date livraison`, `Créneau`,
  `Mode de réception`, `Code promo`, `Remise` (les 2 derniers arrivent au lot 2).
- **Bon de livraison** : le créneau s'affiche même sans date (`@if($commande->creneau_livraison)`).
- **Notifications / e-mails** : inclure date + créneau dans l'e-mail établissement et la
  notification « Nouvelle commande » (le texte de la notification peut porter le créneau).
- La liste des créneaux reste **fixe** : constante partagée (par ex.
  `Commande::CRENEAUX_LIVRAISON = ['Matin (8h-12h)', 'Après-midi (12h-16h)', 'Soir (16h-19h)']`
  ou un helper), utilisée par `commander.blade.php`, `CommandeController::index()` (filtre),
  `_show` (édition) et les tests.

### 7.8 Tests du lot 1

- `BoutiqueClickCollectTest` :
  - commande `mode_reception=retrait` → `frais_livraison = 0`, `client_adresse` null accepté,
    `mode_reception = retrait` ;
  - `mode_reception` invalide → 422 ;
  - la fiche propriétaire montre « Retrait en boutique » + adresse de la boutique ;
  - le suivi public montre « Retrait en boutique » ;
  - le bon de livraison indique « Bon de retrait ».
- `BoutiqueCreneauTest` :
  - commande avec date + créneau → fiche `_show` contient la plage ;
  - commande avec **créneau seul** (sans date) → fiche `_show` affiche quand même la plage ;
  - filtre liste `creneau=Matin (8h-12h)` → ne renvoie que les commandes de ce créneau ;
  - filtre `date_livraison=aujourd_hui` → uniquement les commandes du jour ;
  - export CSV contient les colonnes Date livraison / Créneau / Mode.
- `BoutiqueSuggestionsTest` : `q` court → vide ; `q=vin` → produit attendu (visible
  boutique uniquement, produit masqué absent) ; throttle non déclenché en usage normal.
- `BoutiqueFiltresTest` : `prix_min/prix_max`, `en_stock`, `en_promo`, tri `nouveaute`,
  `populaire`, `prix_asc` (promo prise en compte) ; clé de cache distincte selon les filtres ;
  `?q=` et `?tri=` restent `noindex`.
- Adapter les tests existants : `BoutiqueStabiliteTest`, `BoutiqueVitrineTest`,
  `BoutiquePaiementCaisseTest`, `RestaurantCommandeEnLigneTest`.
- Playwright : drawer panier depuis la fiche produit et l'accueil, suggestions au clavier,
  filtres, checkout en mode retrait (frais 0) puis en mode livraison (frais zone).
- Commandes de build/test/déploiement (voir §13).

### 7.9 Critères d'acceptation

- [ ] Panier accessible en drawer depuis toutes les pages, sans rechargement.
- [ ] Suggestions instantanées + fallback sans JS (formulaire GET).
- [ ] Filtres prix / stock / promo et tris Nouveautés / Populaires opérationnels.
- [ ] Checkout : choix Livraison / Retrait, frais = 0 en retrait, adresse requise seulement
      en livraison.
- [ ] Le créneau choisi est visible sur la fiche, dans la liste (filtrable), le bon et
      l'export CSV, avec ou sans date.
- [ ] Paiement en ligne inchangé (tests `BoutiquePaiementCaisseTest` verts).
- [ ] Aucun régression sur le miroir restaurant.

---

## 8. Lot 2 — Confiance et réachat

**Objectif** : code promo, fidélité, avis produits (modérés a priori), favoris,
re-commande, alerte de retour en stock.
**Dépendances** : lot 0 (toasts), lot 1 (drawer panier, checkout à jour).

### 8.1 Code promo dans le panier

**Base de données** : `commandes.code_reduction_id` (FK nullable), `commandes.code_promo`
(string), `commandes.remise` (decimal défaut 0) ; `code_reduction_utilisations.commande_id`.

**Service** : `BoutiquePromoService` (ou méthodes ajoutées au `BoutiqueController`) qui
enveloppe `CodeReductionService` :

```
resoudre(code, sousTotal, ?clientId, institutId) → CodeReduction (ou exception métier)
calculer = $code->calculerRemise($sousTotal)   // respecte type, plafond, minimum
```

- Endpoint `POST /shop/{slug}/code-promo` (throttle:30,1), corps `{ code, brut }` :
  - brut = sous-total **recalculé côté serveur** à partir du panier posté (jamais confiance au
    montant client) — ou, plus simple : le panier est envoyé comme pour `commander`
    (produits + quantités) et le serveur relit les prix en base. **Recommandé** : renvoyer
    `{ ok, code, libelle, remise, total }`.
  - 422 avec le message de `CodeReduction::validerPourTotal()` (inconnu, expiré, épuisé,
    minimum non atteint, réservé à un autre client).
  - `clientId` : `client_id` du client identifié (compte, lot 4) ou le client retrouvé par
    téléphone/e-mail (même logique que `commander()`), sinon `null` (un code réservé à un
    client est refusé).
- **UI panier / checkout** : champ « Code promo » ; à l'application : ligne « Remise
  (CODE) −X F » ; le code est mémorisé dans le panier localStorage (`panier.codePromo`) et
  renvoyé dans le formulaire checkout (champ caché `code_promo`).
- **`BoutiqueController::commander()`** :
  - si `code_promo` fourni → `resoudre()` avec le sous-total recalculé ; `remise =
    calculerRemise()` ; `total = sousTotal − remise + fraisLivraison` (frais = 0 en retrait
    ou seuil atteint lot 3) ; `total` minimum 0 ;
  - création : `commande.code_promo`, `code_reduction_id`, `remise` ;
  - utilisation : `CodeReductionService::enregistrerUtilisation($code, ['commande_id' =>
    $commande->id, 'client_id' => $commande->client_id], $remise)` dans la même transaction
    que la commande ;
  - à l'encaissement (`CommandeService::encaisser`) : compléter l'utilisation avec
    `vente_id` (mettre à jour la ligne `code_reduction_utilisations` de la commande) et
    renseigner `Vente.remise = $commande->remise` (au lieu de 0).
- **Annulation / refus** (`CommandeService::annuler`) : `CodeReductionService::liberer('commande_id',
  $commande->id)` — le compteur redescend, l'historique est retiré, l'avoir redevient
  utilisable. (Même logique que pressing / restaurant.)
- Affichage : panier, checkout, suivi, fiche admin, e-mails (remise), export CSV (colonnes
  Code promo / Remise prévues au lot 1).

### 8.2 Fidélité

- `CommandeService::encaisser()` : après création de la `Vente` (et avant le retour), appeler
  `app(FideliteService::class)->attribuerPointsPourVente($vente, $vente->user_id)` —
  uniquement si la vente possède un `client_id` (le client boutique est retrouvé/créé par
  `commander()`). Les points sont calculés sur `$vente->total` (net de remise).
- Annulation d'une commande **payée** : aujourd'hui non autorisée par les transitions
  (`livree` → `[]`) ; à vérifier pour les commandes payées annulées par un admin : si le flux
  existe, appeler `retirerPointsPourAnnulation($vente)`.
- `boutique/suivi.blade.php` : si le client a un `fidelite_token`, afficher un encart
  « Fidélité — vous avez X points » avec lien vers `public.carte-fidelite` (lien public
  existant) ; sinon inciter à laisser un e-mail (lot 4) — sans bloquer.
- E-mails de commande : mention « Vous avez gagné X points de fidélité » si le programme est
  actif et des points ont été attribués (variable passée au mail ou recalcul).
- Le programme (`ProgrammeFidelite`, seuil, valeur) est déjà configuré côté dashboard ;
  aucune nouvelle interface propriétaire n'est nécessaire.

### 8.3 Avis produits (modération a priori)

**Base de données** : table `avis_produits` (§5.4). Modèle `App\Models\AvisProduit`
(HasUuids, BelongsToInstitut, casts, relations `produit`, `commande`, `client`, scope
`publies()` / `enAttente()`, accessor `etoiles`).

**Parcours de dépôt d'un avis (implémenté)** :
- **Bouton « Laisser un avis » toujours visible** dans la section « Avis clients » de la
  fiche produit → `?avis=1#avis`. Le formulaire n'est rendu qu'avec ce paramètre (`avis=1`),
  il reste donc masqué tant que le visiteur n'ouvre pas le formulaire.
- **Depuis le suivi d'une commande livrée** (`suivi.blade.php`) : lien « Donner mon avis »
  par produit → `GET /shop/{slug}/produit/{id}/avis?commande={id}` (route **signée**
  `shop.avis.form`, `BoutiqueController::formulaireAvis`) : vérifie que la commande
  appartient à la boutique, est `livree` et contient le produit, mémorise le contact en
  session (`avis_prefill_{institut}_{produit}`), puis redirige vers la fiche produit
  `?avis=1#avis` avec le formulaire **prérempli** (nom, contact, `commande_id` caché).
  Lien non signé → 403 ; commande non livrée → message d'erreur générique.
- **E-mail « Comment s'est passé votre achat ? »** (`DemandeAvisProduitClient`, gabarit
  `emails/commande/demande-avis-client.blade.php`) envoyé **une seule fois** quand la
  commande passe en `livree` : dashboard (`CommandeController::updateStatut`) et livraison
  restaurant (`RestaurantEnLigneService::avancerJusqua`). Chaque produit commandé porte un
  bouton « Noter : {produit} » vers le lien signé `shop.avis.form`, plus un lien vers le
  suivi. Garde : `commandes.avis_demande_le` + `App\Services\DemandeAvisService::envoyerSiLivre()`
  (jamais bloquant : échec SMTP journalisé, e-mail marqué comme envoyé).
- **Préremplissage de confort** : quand le client est connecté par lien magique
  (`boutique_client_{institut}` en session), la fiche produit ouverte avec `?avis=1`
  préremplit nom (prénom + nom) et contact (e-mail sinon téléphone). Le lien signé du
  suivi reste prioritaire. Le serveur revalide toujours au dépôt.
- Formulaire : `auteur_nom` (requis), `contact` (e-mail ou téléphone, requis), `note`
  (1–5, requis), `commentaire` (max 1000), `commande_id` (caché, rempli par le lien signé),
  honeypot anti-spam.
  - **Envoi AJAX** (`formulaireAvis()` en Alpine, `produit.blade.php`) : `fetch` sur la même
    route avec `Accept: application/json` ; la page n'est pas rechargée. Succès →
    `{ ok: true, message }` : le formulaire disparaît, un bloc de confirmation s'affiche en
    place et le message part en toast (`window.boutiqueToast`). Refus / validation →
    `{ ok: false, message, errors }` en 422 : messages listés sous le formulaire + toast.
    Repli POST classique (redirection + message de session) quand JS est désactivé.
  - `POST /shop/{slug}/produit/{id}/avis` (throttle:5,1) : vérifie qu'il existe une
    **commande livrée** (`statut = livree`) de cet institut contenant ce produit
    (`commande_items.produit_id`) dont le `client_email` / `client_telephone` correspond au
    contact (même comparaison que `commandesPourContact` : 8 derniers chiffres du téléphone).
    Sinon → message générique « Seuls les clients ayant acheté ce produit peuvent laisser
    un avis ».
  - Création en `statut = en_attente`, `ip_hash = hash('sha256', ip + produit_id)`, message
    « Merci ! Votre avis sera publié après validation par l'établissement. » (toast).
  - Un seul avis par commande/produit : si un avis existe déjà pour ce `commande_id` +
    `produit_id` → refus doux.
- Sans commande livrée : le dépôt reste refusé côté serveur (le formulaire est visible, le
  contrôle est la vérification du contact).

**Affichage public** :
- Fiche produit : note moyenne (`★ 4,5`), nombre d'avis publiés, liste des 5 plus récents
  (auteur — prénom + initiale ou nom fourni, date, note, commentaire, réponse propriétaire
  éventuelle), pagination « Voir tous les avis » si > 5 (ou liste complète limitée à 20).
- Cartes produit de l'index : `★ 4,5 (12)` si au moins 1 avis publié (agrégat en une requête
  `group by produit_id` sur `avis_produits` `statut = publie`).
- JSON-LD `Product` : `aggregateRating` (ratingValue, reviewCount) et `review` (les 5
  derniers publiés, `author`, `reviewBody`, `reviewRating`) si avis publiés.
- Clé de cache de `index()` : inclure `max(avis_produits.updated_at)` pour invalider dès
  qu'un avis est publié/refusé.
- Avis `en_attente` / `refuse` : **jamais** affichés ni comptés.

**Modération (propriétaire)** — routes `dashboard.boutique.avis.*` :
- `GET /dashboard/boutique/avis` : liste filtrée (`en_attente` par défaut, `publie`,
  `refuse`, recherche produit/auteur), compteur en attente (badge menu), fiche produit.
- Actions (formulaires `data-ajax` + fragment `_contenu`, convention dashboard) :
  `approuver` (statut → `publie`), `refuser` (statut → `refuse`), `repondre` (texte de
  réponse + `reponse_le`), suppression possible.
- Link depuis le menu Boutique (`Badge` en attente) et la fiche produit dashboard.

### 8.4 Favoris (invité, localStorage)

- `localStorage['favoris_{institutId}']` = liste d'ids (produits + plats).
- Cœur sur chaque carte produit et sur la fiche produit (`aria-pressed`), compteur cœur
  dans le header (lien vers `shop.favoris`).
- Page `shop.favoris` (`/{slug}/favoris`) : lit les ids, appelle
  `GET /shop/{slug}/produits.json?ids[]=…` (max 50, visibilité boutique) et affiche les
  cartes (rendu JS) ; état vide « Aucun favori » ; « Tout retirer ».
- Pas de compte requis. Au lot 4, si compte client : synchronisation avec
  `favoris_clients` (migration lot 4) + fusion localStorage → serveur à la connexion.

### 8.5 « Commander à nouveau »

- Sur `suivi.blade.php` (commande livrée ou annulée non payée) : bouton « Commander à nouveau »
  → `GET /shop/{slug}/commande/{numero}/panier` (route **signée** `shop.recommander`) :
  renvoie `{ items: [{ id, nom, prix, stock, type, photo, quantite }], indisponibles: [...] }`
  avec **prix et disponibilités actuels** (produits + plats publiés uniquement).
- JS : remplit le store panier (`synchroniser`), retire les indisponibles, affiche un toast
  « X articles ajoutés au panier » (+ « Y indisponibles »), redirige vers la boutique avec
  le drawer ouvert (`?panier=1`).
- Aucune écriture : c'est la commande suivante qui refera tous les contrôles.

### 8.6 Alerte de retour en stock

- Table `alertes_stock` (§5.4). Sur la fiche produit en rupture (`stock <= 0`) : formulaire
  « Me prévenir quand ce produit revient » (`contact` e-mail ou téléphone, honeypot),
  `POST /shop/{slug}/produit/{id}/alerte-stock` (throttle:5,1) :
  - normalise le contact (e-mail ou 8 derniers chiffres du téléphone), `firstOrCreate`
    par `(produit_id, contact)` (pas de doublon), message de confirmation identique
    qu'il existe déjà ou non ;
- **Déclenchement** : au retour en stock, après une entrée de stock (brancher dans
  `StockService::entrer()` ou dans `ProduitController`/`StockController` après la mise à
  jour, **hors transaction** pour l'envoi) : si le stock passe de ≤ 0 à > 0, charger les
  alertes `envoye_le IS NULL` du produit, envoyer un e-mail `AlerteStockRetour` (au contact
  e-mail ; pour un contact téléphone uniquement, le lien est inutilisable → ne pas stocker
  un téléphone seul, ou accepter et ignorer l'envoi ; **décision recommandée** : n'accepter
  que des e-mails pour cette alerte, message « Laissez votre e-mail »), marquer
  `envoye_le = now()` (anti-doublon).
- Côté propriétaire : compteur « X personnes attendent ce produit » sur la fiche produit
  dashboard (lecture simple, optionnel).

### 8.7 Tests du lot 2

- `BoutiqueCodePromoTest` :
  - code `pourcentage` et `montant_fixe` : remise et total corrects ; plafond, minimum,
    expiration, code inactif/épuisé → 422 avec message ; code réservé à un autre client →
    refus ; code `FID-` (fidélité) accepté comme les autres ;
  - utilisation enregistrée (`nb_utilisations + 1`, ligne `code_reduction_utilisations`
    avec `commande_id`) ; `vente.remise` reportée à l'encaissement ;
  - annulation / refus → code libéré (compteur redescend, avoir ré-émis si lié) ;
  - le total posté par le navigateur est ignoré (le serveur recalcule).
- `BoutiqueFideliteTest` : commande payée (encaissée) → `points_fidelite` crédités +
  `historique_points` créé ; sans programme → 0 ; vente sans client → 0.
- `AvisProduitTest` : dépôt sans commande livrée refusé ; avec commande livrée → créé
  `en_attente` et **non visible** sur la fiche ni compté ; approbation dashboard → visible,
  `aggregateRating` présent dans le JSON-LD, moyenne sur la carte index ; refus → invisible ;
  réponse propriétaire affichée ; anti-doublon (2e avis même commande) ; throttle.
- `AlerteStockTest` : création, doublon, envoi à la remontée de stock, pas de second envoi.
- `BoutiqueFavorisTest` (endpoint `produits.json` : max 50 ids, produits masqués exclus) et
  `RecommanderTest` (route signée : 403 sans signature, ne renvoie que les articles
  disponibles, prix actuels).
- Playwright : code promo dans le panier (remise → total), avis (dépôt → non visible →
  approbation → visible), favoris (cœur + page), « Commander à nouveau ».
- Adapter : `BoutiqueStabiliteTest` (ajout de `remise`), tests `Vente` si `remise` change.

### 8.8 Critères d'acceptation

- [ ] Code promo appliqué dans le panier, revalidé et consommé à la commande, libéré à
      l'annulation.
- [ ] Points fidélité crédités à l'encaissement d'une commande boutique.
- [ ] Avis : création en attente, visible uniquement après approbation, moyenne + JSON-LD.
- [ ] Favoris fonctionnels sans compte ; « Commander à nouveau » préremplit le panier.
- [ ] Alerte retour en stock : un envoi unique au réapprovisionnement.
- [ ] Suite complète verte + build commité.

---

## 9. Lot 3 — Pilotage propriétaire

**Objectif** : donner au propriétaire une vision claire (tableau de bord, tournée, motifs,
modération) et des leviers (seuil de livraison offerte, WhatsApp).
**Dépendances** : lot 1 (créneau, mode de réception), lot 2 (avis, remise).

### 9.1 Tableau de bord boutique

- Route `GET /dashboard/boutique` (`dashboard.boutique.dashboard`, `role:admin,gerant`),
  entrée de menu « Boutique » (à côté de Commandes / Configuration).
- `BoutiqueStatsService` (nouveau, sans cache ou cache court `cmd_stats:{institutId}` déjà
  invalidé à chaque commande) :
  - **CA encaissé** (commandes `payee = true`), jour / 7 jours / mois (exclut `annulee`/`refusee`) ;
  - commandes par statut (les 4 cartes actuelles restent sur la liste des commandes) ;
  - **panier moyen** = CA / nb de commandes payées ;
  - **taux d'acceptation** = commandes acceptées (ou au-delà) / commandes reçues hors
    annulations client ;
  - **top 10 produits** vendus (quantités et CA via `commande_items` + `commandes` livrées/
    payées, ou `vente_items` type produit) ;
  - **commandes à livrer aujourd'hui** et **en retard** (`livraison_en_retard`, scope déjà
    existant) ;
  - **produits en rupture** (`visible_boutique` + `stock <= 0`) et **stock bas** ;
  - **avis en attente** (lot 2), **alertes stock en attente** (lot 2).
- Graphiques : réutiliser le bundle Chart.js déjà présent (assets `chart-dashboard`) sur
  une courbe CA 14 jours.
- Liens rapides : commandes à accepter (badge), tournée du jour, avis à modérer, config.

### 9.2 Kanban des commandes

- `GET /dashboard/boutique/commandes/kanban` (`dashboard.boutique.commandes.kanban`) ou
  `?vue=kanban` sur la liste : 5 colonnes (`nouvelle`, `acceptee`, `en_preparation`,
  `en_livraison`, `livree`), cartes = numéro, client, total, **créneau/date**, mode
  (livraison/retrait), paiement, boutique/restaurant.
- Actions de transition : boutons (comme la fiche) → `commandes.statut` en AJAX avec
  `data-fragment="kanban"` ; le contrôleur renvoie le fragment kanban
  (`CommandeController::fragment()` à étendre, `FragmentCommande` existant à adapter).
- Les transitions restent validées côté serveur (`$transitionsValides` de
  `CommandeController::updateStatut`) ; une transition refusée renvoie un toast d'erreur.
- Optionnel : glisser-déposer (HTML5 DnD) qui appelle la même route — à ajouter seulement
  si les boutons sont livrés et testés (progression incrémentale).

### 9.3 Motif de refus / annulation guidé

- `CommandeController::updateStatut` : accepter un champ `motif` (requis si `statut` ∈
  `refusee, annulee` : `required_if`), liste de motifs prédéfinis
  (`Rupture de stock`, `Zone non desservie`, `Client injoignable`, `Demande du client`,
  `Autre`) + texte libre ; concaténer dans `motif_annulation` (déjà existant) et
  `annulee_par = 'admin'`.
- UI : la modale de confirmation (actions groupées + fiche) demande le motif (select +
  précision) avant l'envoi ; un refus sans motif → 422 avec message.
- Affichage : `suivi.blade.php` affiche le motif au client (bloc « Commande annulée ») ;
  `_show` et `_contenu` l'affichent côté propriétaire.
- Les annulations client (`annulerParClient`) conservent leur motif fixe (« Annulée par le
  client »).

### 9.4 Reprise de stock — vérification / consolidation

- `CommandeService::annuler()` appelle déjà `libererStock()` ; `reserverStock()` est appelé à
  l'acceptation. À couvrir explicitement par un test (déjà partiellement couvert par
  `BoutiqueVitrineTest`/`RestaurantCommandeEnLigneTest`) :
  - acceptation → stock −qty + mouvement de stock tracé ;
  - refus direct depuis `nouvelle` (stock pas encore réservé) → aucun mouvement ;
  - annulation après acceptation → stock remis (entrée tracée) ;
  - annulation après paiement (si un flux le permet) : ne pas remettre deux fois le stock
    (`stock_decremente_at` remis à null après libération).
- `CommandeController::destroy` : vérifier qu'une suppression n'oriente pas une commande
  réservée sans libération (ou interdire la suppression si `stock_decremente_at` non null).

### 9.5 Seuil de livraison offerte

- Migration `instituts.boutique_seuil_livraison_gratuite` (decimal nullable).
- Configuration (`dashboard/boutique/config.blade.php`, bloc Livraison) : champ « Livraison
  offerte à partir de (FCFA, vide = jamais) » + validation `nullable|integer|min:0`.
- Calcul (service `BoutiquePanierService` ou helper partagé, utilisé par `index`,
  `commanderForm`, endpoint code promo et `commander()`) :
  `frais = ($seuil > 0 && $sousTotal >= $seuil) ? 0 : frais($zone / fixe)`.
- Panier : message « Plus que X F pour la livraison offerte » (barre de progression) puis
  « Livraison offerte 🎉 » ; disponible dans le drawer et le checkout.
- Les commandes passées avant le seuil ne sont pas modifiées (le seuil ne s'applique qu'au
  calcul des nouvelles).

### 9.6 WhatsApp sur les commandes

- Sur la fiche commande (`_show.blade.php`) et la liste (`_contenu.blade.php`) : bouton
  WhatsApp `https://wa.me/{tél normalisé}?text={message}`.
- Normalisation du numéro : retirer espaces/points/tirets ; si le numéro commence par `0`,
  préfixer l'indicatif pays (Côte d'Ivoire +225 par défaut ; réutiliser
  `App\Support\PaysAfriqueOuest` si un helper existe, sinon helper local testé).
- Message prérempli selon le statut (ex. « Bonjour {prénom}, votre commande {numero} est
  prête. Vous pouvez la retirer en boutique / elle sera livrée aujourd'hui {créneau}. »).
- Bouton visible uniquement si le téléphone est valide.

### 9.7 Tournée du jour / par créneau

- Route `GET /dashboard/boutique/commandes/tournee?date=YYYY-MM-DD` (défaut aujourd'hui) :
  - section par **créneau** (les 3 plages fixes + « Non précisé »), uniquement les commandes
    en `livraison` (les retraits ont leur propre section « Retraits en boutique »),
    statuts `acceptee`, `en_preparation`, `en_livraison` ;
  - chaque carte : numéro, client, téléphone (+ WhatsApp), adresse, articles, montant à
    encaisser, créneau, lien fiche, bouton « Marquer livrée ».
- Impression : bouton « Imprimer la feuille de tournée » (PDF ou `window.print()` avec CSS
  `@media print`) — `bonLivraison` existant réutilisé pour un document unique ? Préférer un
  PDF `feuille-tournee` propre (liste par créneau).
- Filtres associés sur la liste (`date_livraison`, `creneau`, `mode_reception` — prévus au
  lot 1) : la tournée est la vue dédiée de ces filtres.
- Les créneaux restent fixes (décision #6) : la constante `Commande::CRENEAUX_LIVRAISON`
  sert ici aussi.

### 9.8 Gestion des avis (écrans propriétaire)

Incluse dans le lot 2 côté routes/écrans (voir §8.3) ; le lot 3 ajoute le lien depuis le
tableau de bord boutique et le badge de compteur dans la navigation.

### 9.9 Tests du lot 3

- `BoutiqueDashboardTest` : accès admin/gerant ; valeurs (CA, panier moyen, top produits,
  ruptures, en retard) sur un jeu de commandes ; un gérant ne voit que son institut.
- `BoutiqueKanbanTest` : rendu des 5 colonnes ; action `commandes.statut` avec
  `?fragment=kanban` renvoie le kanban ; transition invalide refusée (422).
- `BoutiqueMotifRefusTest` : refus sans motif → 422 ; avec motif → enregistré dans
  `motif_annulation` ; motif visible dans `suivi` et `_show`.
- `BoutiqueLivraisonOfferteTest` : sous le seuil → frais de la zone ; au seuil → 0
  (commander) ; seuil vide → comportement normal.
- `BoutiqueTourneeTest` : filtre date + créneau ; section par créneau ; retrait dans sa
  section ; accès protégé.
- `BoutiqueWhatsappTest` : lien `wa.me` généré, numéro normalisé (0… → 225…), absent si
  numéro invalide.
- `BoutiqueStockAnnulationTest` : stock réservé à l'acceptation, libéré au refus/annulation,
  jamais deux fois.
- Playwright : kanban (action de statut), motif de refus, tournée, seuil de livraison
  offerte dans le panier.

### 9.10 Critères d'acceptation

- [ ] Un tableau de bord boutique donne CA, panier moyen, top produits, retards, ruptures.
- [ ] Le kanban permet de faire avancer les commandes sans rechargement.
- [ ] Un refus demande un motif, stocké et visible par le client.
- [ ] Le seuil de livraison offerte est pris en compte dans le panier et la commande.
- [ ] La tournée du jour liste les commandes par plage horaire et est imprimable.
- [ ] WhatsApp accessible depuis la fiche commande.

---

## 10. Lot 4 — Croissance

**Objectif** : fidéliser (compte optionnel, panier abandonné, newsletter) et consolider le
SEO.
**Dépendances** : lots 0 à 3.

### 10.1 Compte client optionnel (lien magique, sans mot de passe)

- **Principe** : la commande invité reste possible. Le client peut créer/accéder à son espace
  en saisissant son **e-mail**.
  - `GET /shop/{slug}/compte` : formulaire e-mail (+ message « Si un compte existe, un lien
    vient d'être envoyé » — message **toujours identique**, anti-énumération ;
    throttle:5,1).
  - `POST /shop/{slug}/compte/lien` : si l'e-mail correspond à un `Client` de l'institut
    (ou à une commande avec cet e-mail), envoi d'un e-mail contenant un lien
    **signé temporaire** (`URL::temporarySignedRoute('shop.compte.entrer', now()->addMinutes(30),
    ['slug' => $slug, 'client' => $client->id])`) — réutiliser le Mailer existant.
  - `GET /shop/{slug}/compte/entrer/{client}` (signed, 30 min) : vérifie la signature,
    `session()->put("boutique_client_{$institut->id}", $client->id)` puis redirige vers
    `/compte`. Aucun mot de passe stocké.
  - Déconnexion : `POST /shop/{slug}/compte/deconnexion` (oublie la clé de session).
- **Contenu de l'espace** (`shop.compte.index`) : commandes du client (liens de suivi
  signés), points de fidélité + lien carte, favoris, ses avis ; bouton « Mes adresses »
  (préremplissage depuis `Client.adresse`).
- **Intégration** :
  - header : icône « Mon compte » (remplace ou complète « Retrouver mes commandes ») ;
  - checkout : si connecté, préremplissage (prénom, nom, téléphone, e-mail, adresse) et
    `client_id` forcé sur ceux du client connecté ;
  - favoris : fusion localStorage → `favoris_clients` à la connexion, puis lecture/écriture
    serveur ;
  - un client sans e-mail ne peut pas utiliser le lien magique : l'inviter à renseigner un
    e-mail à la commande (champ déjà présent, optionnel).
- Sécurité : lien signé à durée courte, invalide si l'e-mail du client change (option : ajouter
  l'e-mail dans la query signée), pas de fuite d'existence d'un compte (message identique),
  throttling.

### 10.2 Panier abandonné (relance)

- **Existant** : `commandes:relances` (relance J+1 des commandes `nouvelle` non payées, e-mail,
  10 h). Ce lot ajoute la relance **avant commande** (panier non converti).
- Capture : à la saisie d'un e-mail/téléphone au checkout (ou après application d'un code
  promo), `POST /shop/{slug}/panier-abandonne` (throttle:10,1, silencieux/404 tolérant)
  enregistre un `paniers_boutique` (token aléatoire, contact hashé + chiffré, panier json,
  total) ; mise à jour si le même contact revient (hash).
- Commande planifiée `commandes:relances-paniers` (horaire ou quotidienne) : paniers âgés de
  2 h à 7 jours, non convertis, sans relance → e-mail `PanierAbandonneClient` avec un lien
  signé qui **restaure le panier** (`?paniers={token}` → le JS applique les articles au
  store), puis `relance_envoyee_at`.
- Conversion : à la confirmation d'une commande, marquer les paniers du même contact comme
  convertis (`converti_commande_id`).
- Purge : supprimer les paniers > 30 jours (RGPD / base de données) via la même commande
  ou `command:cleanup`.

### 10.3 Newsletter (opt-in)

- Champ « Je souhaite recevoir les offres de {boutique} » (case non précochée) au checkout
  et sur le compte → `abonnes_newsletter` (inscription idempotente).
- Désinscription : lien signé dans les e-mails marketing (`shop.newsletter.desinscrire`).
- Propriétaire : export CSV des abonnés (écran simple dans la configuration marketing).

### 10.4 SEO et partage

- **Slugs** : `produits.slug` et `categories_produits.slug` (migration lot 4), générés à
  l'enregistrement (helper `Str::slug` + suffixe en cas de doublon) + backfill des
  existants. Nouvelles routes :
  - `GET /shop/{slug}/produit/{produit:slug}` → même vue que `shop.produit` (l'ancienne URL
    `/produit/{id}` **reste active** et redirige en 301 vers l'URL slug, ou sert directement
    avec canonical vers le slug) ;
  - `GET /shop/{slug}/c/{categorie:slug}` → même page que `?categorie={id}` (canonical vers
    l'URL propre, les liens de catégorie pointent désormais vers cette URL) ;
  - conserver la recherche et les filtres en `noindex, follow`.
- **Sitemap** : `GET /shop/{slug}/sitemap.xml` (produits visibles, catégories, page d'accueil,
  conditions) — déclaré dans `robots.txt` / le sitemap global si existant.
- **Breadcrumb JSON-LD** (`BreadcrumbList`) sur la fiche produit et la catégorie.
- `AggregateRating` (lot 2) déjà en place.
- **OG par produit** : vérifier que `og:image` de la fiche produit utilise l'image du produit
  (sinon, l'ajouter), `og:type=product` si pertinent.

### 10.5 Bannière d'accueil & pixels complémentaires

- Migration `instituts.boutique_banniere_*` ; configuration dans `config.blade.php` (titre,
  texte, image via `Storage`, lien) ; affichage en tête de `index` (hero) si titre renseigné
  — avec fallback : aucune bannière = page actuelle.
- Marketing : champs optionnels `google_analytics_id`, `tiktok_pixel_id` (config marketing)
  injectés dans `boutique/layouts/app` ; aucun impact si vides.

### 10.6 Tests du lot 4

- `CompteBoutiqueTest` : demande de lien pour e-mail inconnu → même message, aucun e-mail ;
  e-mail connu → e-mail avec lien signé ; lien valide → session ouverte + accès aux
  commandes ; lien expiré/falsifié → refus ; déconnexion ; cloisonnement par institut.
- `PanierAbandonneTest` : capture, non-doublon, relance unique, conversion, purge.
- `NewsletterTest` : inscription, doublon, désinscription signée, export.
- `BoutiqueSlugTest` : slug généré, unicité par institut, ancienne URL produit redirige,
  catégorie par slug, sitemap liste les produits visibles uniquement, canonical correct.
- `BanniereTest` : rendu conditionnel, absence de bannière → page inchangée.
- Playwright : connexion magic link (mail simulé en test), « Mon compte », restauration de
  panier via lien de relance.

### 10.7 Critères d'acceptation

- [ ] Un client peut retrouver ses commandes, points et favoris via un lien e-mail signé,
      sans créer de mot de passe ; la commande invité reste intacte.
- [ ] Un panier laissé au checkout est relancé une seule fois, avec lien de restauration.
- [ ] Newsletter avec consentement explicite et désinscription.
- [ ] URLs produits/catégories lisibles, sitemap, breadcrumb, redirections conservées.
- [ ] Bannière activable/désactivable sans régression de la page d'accueil.

---

## 11. Récapitulatif des migrations par ordre d'exécution

| Ordre | Migration | Lot |
|---|---|---|
| 1 | `2027_01_10_100001_add_mode_reception_to_commandes` | 1 |
| 2 | `2027_01_10_100002_create_avis_produits_table` | 2 |
| 3 | `2027_01_10_100003_add_promo_to_commandes` | 2 |
| 4 | `2027_01_10_100004_create_alertes_stock_table` | 2 |
| 5 | `2027_02_01_100001_add_boutique_seuil_livraison_gratuite_to_instituts` | 3 |
| 6 | `2027_02_01_100002_add_banniere_to_instituts` | 4 |
| 7 | `2027_02_01_100003_create_paniers_boutique_table` | 4 |
| 8 | `2027_02_01_100004_create_abonnes_newsletter_table` | 4 |
| 9 | `2027_02_01_100005_add_slug_to_produits_and_categories_produits` | 4 |
| 10 | `2027_02_01_100006_create_favoris_clients_table` | 4 |

Règles : chaque migration est livrée **avec son lot** (pas de migration « en avance »),
réversible, et testée sur SQLite (tests) + MySQL (production). Pour un `->change()` (colonne
`client_adresse` nullable), vérifier la compatibilité MySQL et SQLite (Laravel 12 gère le
changement natif ; à défaut, recréer la colonne).

---

## 12. Plan de tests (vue d'ensemble)

| Lot | Nouveaux fichiers de test | Sujets |
|---|---|---|
| 0 | `tests/Feature/Boutique/BoutiqueQuickWinsTest.php` | layout unique, bandeau confiance, badges promo/rupture, CGV, panier sans frais fixes |
| 1 | `BoutiqueClickCollectTest.php`, `BoutiqueCreneauTest.php`, `BoutiqueSuggestionsTest.php`, `BoutiqueFiltresTest.php` | retrait, créneau (fiche/liste/export), suggestions, filtres/tris |
| 2 | `BoutiqueCodePromoTest.php`, `BoutiqueFideliteTest.php`, `AvisProduitTest.php`, `AlerteStockTest.php`, `BoutiqueFavorisTest.php`, `RecommanderTest.php` | promo, points, avis modérés, alerte stock, favoris, re-commande |
| 3 | `BoutiqueDashboardTest.php`, `BoutiqueKanbanTest.php`, `BoutiqueMotifRefusTest.php`, `BoutiqueLivraisonOfferteTest.php`, `BoutiqueTourneeTest.php`, `BoutiqueWhatsappTest.php`, `BoutiqueStockAnnulationTest.php` | pilotage, kanban, motifs, seuil, tournée, WhatsApp, stock |
| 4 | `CompteBoutiqueTest.php`, `PanierAbandonneTest.php`, `NewsletterTest.php`, `BoutiqueSlugTest.php`, `BanniereTest.php` | compte magic link, relance, newsletter, SEO, bannière |

À maintenir verts à chaque lot : `BoutiqueStabiliteTest`, `BoutiqueVitrineTest`,
`BoutiquePaiementCaisseTest`, `RetrouverCommandesTest`, `SonNouvelleCommandeTest`,
`RestaurantCommandeEnLigneTest`, `FicheMenuPubliqueTest`, `FlashUniqueTest`, et la suite
complète (`php -d memory_limit=1G vendor/bin/phpunit`).

**Vérifications navigateur** (Playwright, local) à chaque lot pour les interactions :
panier/drawer, suggestions, checkout (livraison + retrait), promo, avis, favoris, kanban,
tournée, compte. Aucune erreur JS console ne doit apparaître.

---

## 13. Ordre d'exécution, estimations et déploiement

| Lot | Effort estimé | Livrable |
|---|---|---|
| 0 | ~1 jour | layout unique, CGV, badges, panier honnête |
| 1 | ~3 jours | drawer, suggestions, filtres, click & collect, créneaux propriétaire |
| 2 | ~4 jours | promo, fidélité, avis, favoris, re-commande, alerte stock |
| 3 | ~4 jours | tableau de bord, kanban, motifs, seuil, tournée, WhatsApp |
| 4 | ~4 jours | compte optionnel, panier abandonné, newsletter, SEO, bannière |

**Boucle de travail par lot** :

1. migrations + modèles + services + contrôleurs ;
2. vues partielles + JS/CSS (spécifiques à la boutique : `public.js`/`boutique.js`/`toast.js`) ;
3. `npm run build` (local, Node 20 — jamais sur le serveur) ;
4. tests ciblés puis **suite complète** :
   `export PATH="/opt/homebrew/bin:$PATH" && php -d memory_limit=1G vendor/bin/phpunit` ;
5. `php artisan view:cache` (détecte une vue cassée) ;
6. commit + push (`main`), assets `public/build/` inclus ;
7. vérification Playwright (lot concerné) ;
8. afficher la commande de déploiement **sur une seule ligne**.

**Commandes de déploiement** (fin de chaque lot) :

- Lot 0 (pas de migration) :
  `cd ~/maelya && git pull origin main && php artisan view:clear && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan queue:restart`
- Lots 1 à 4 (avec migrations) :
  `cd ~/maelya && git pull origin main && php artisan migrate --force && php artisan view:clear && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan queue:restart`

> Penser à redémarrer la planification (cron Laravel déjà en place sur LWS) uniquement si une
> nouvelle commande planifiée est ajoutée (lot 4 : `commandes:relances-paniers`).

---

## 14. Risques et points de vigilance

| Sujet | Risque | Parade |
|---|---|---|
| **Tests existants** | La refonte du layout ou l'ajout de champs modifient le HTML attendu par des tests (`BoutiqueVitrineTest`, `BoutiqueStabiliteTest`, `RestaurantCommandeEnLigneTest`) | Lancer la suite complète à chaque étape ; ne pas changer les textes/attributs testés sans raison |
| **SEO** | Réorganisation du `<head>` → perte de canonical/robots/JSON-LD | Conserver strictement les mêmes balises dans le layout ; ajouter un test de présence (déjà existants) |
| **Panier existant** | Anciens paniers `localStorage` (sans vignette/prix à jour) | Clé inchangée + `resynchroniserPanier()` (existant) ; ignorer les articles inconnus |
| **Code promo** | Course / double consommation / total falsifié | Recalcul serveur du sous-total, consommation dans la transaction de création, libération à l'annulation, tests de concurrence simple (double requête) |
| **Fidélité** | Points attribués sur une commande annulée | Attribution uniquement à l'encaissement ; retrait si la vente est annulée |
| **Avis** | Spam, faux avis, XSS | Vérification d'une commande livrée, modération a priori, `throttle`, échappement Blade, `commentaire` limité |
| **Magic link** | Fuite de session, énumération | Lien signé court (30 min), message identique, throttle, session liée à l'institut |
| **Stock** | Double libération / double réservation | `stock_decremente_at` (déjà) + tests dédiés ; pas de libération si non réservé |
| **Créneaux** | Créneau affiché nul part côté propriétaire (bug actuel si pas de date) | Bloc dédié + tests « créneau sans date » |
| **Build** | Oublier `npm run build` → CSS/JS non mis à jour en prod | Checklist §13 + test `BuildAssetsTest` existant |
| **Migrations MySQL/SQLite** | `->change()` sur `client_adresse` | Tester les deux moteurs ; `Schema::hasColumn` ; plan B recréation de colonne |
| **Retrait + restaurant** | Miroir restaurant incohérent (pas de livraison) | Vérifier `RestaurantEnLigneService::creerDepuisCommande` et couvrir par un test |

---

## 15. Hors périmètre (v2+, non planifié)

- Paiement fractionné, portefeuille client, remboursement automatique en ligne.
- Multi-entrepôts, variantes produit (tailles/couleurs).
- Programme de parrainage boutique, cartes cadeaux.
- Géolocalisation / calcul de frais par distance, tournée optimisée (itinéraire).
- Application mobile dédiée (la boutique reste web/PWA).
- Paramétrage dynamique des créneaux (restent fixes, décision #6).

---

*Fin du document — à valider avant le démarrage du lot 0.*
