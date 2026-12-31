# 📋 Contexte Complet du Projet Maëlya Gestion

**Date de dernière mise à jour :** 29 août 2026  
**Version Laravel :** 12.56.0  
**Environnement :** Dev local + Production LWS

---

## 🎯 Vue d'ensemble

**Maëlya Gestion** est une application SaaS de gestion complète pour salons de beauté et instituts en Côte d'Ivoire (devise : FCFA). Elle inclut :

- 💼 Gestion multi-établissements (instituts)
- 👥 Gestion clients avec historique
- 📅 Système de rendez-vous
- 💰 Caisse (ventes produits + prestations)
- 📦 Gestion stocks et produits
- 🛒 **Boutique en ligne** (commandes avec livraison)
- 💳 Système d'abonnements et plans tarifaires
- 🎁 Fidélité clients (points/crédits)
- 📊 Statistiques et rapports
- 🔔 Notifications push (Web Push API)
- 📱 PWA (installable sur mobile/desktop)
- 💳 **Paiements en ligne** (GeniusPay + virement bancaire)
- ✉️ **Vérification email** (code 4 chiffres, blocage à 3 jours)
- 📣 **Bannières administratives** (annonces admin avec stats de lecture)
- 🏷️ **Types d'établissements dynamiques** (CRUD admin)
- 📨 **Messagerie admin ↔ établissements**

---

## 🆕 Modules ajoutés en août 2026

### 💳 Système de paiement en ligne (20-21 août)
- Passerelles : **GeniusPay** (mobile money) + **virement bancaire**
- Architecture orientée interface : `PaymentGatewayInterface`, `PaymentGatewayManager`
- Tables : `payment_methods`, `payment_transactions`, `webhook_logs`
- Flux : initiation → checkout_url → callback (success/error/pending) → webhook de confirmation
- Transactions avec frais (fees), montant net, référence `MGP-XXXXXXXX`
- Pages de retour : `dashboard.payment.success/error/bank-transfer/pending`
- Webhook : `WebhookController/GeniusPayWebhookController`

**Fichiers clés :**
```
app/Services/PaymentGatewayManager.php
app/Services/Gateways/PaymentGatewayInterface.php
app/Services/Gateways/GeniusPayGateway.php
app/Services/Gateways/BankTransferGateway.php
app/Http/Controllers/Dashboard/PaymentController.php
app/Http/Controllers/Webhook/GeniusPayWebhookController.php
app/Models/PaymentMethod.php
app/Models/PaymentTransaction.php
app/Models/WebhookLog.php
```

### ✉️ Vérification email (28 août)
- Code de vérification à 4 chiffres envoyé par email
- Délai de 3 jours avant blocage des accès
- Middleware `EnsureEmailVerifie` : 
  - Propriétaire/gérant → vérifie son propre email après 3 jours
  - Employé → vérifie l'email du propriétaire (blocage si non vérifié)
- Page dédiée `verification.email` avec compte à rebours
- Gestion admin de la vérification des comptes
- Tests : 13 tests dédiés

**Fichiers clés :**
```
app/Http/Middleware/EnsureEmailVerifie.php
app/Http/Controllers/Auth/EmailVerificationController.php
app/Mail/CodeVerificationEmail.php
database/migrations/2026_08_28_160000_add_email_verification_code_to_users.php
```

### 📣 Bannières administratives (28 août)
- Annonces admin avec cible (tous / instituts spécifiques)
- Bouton "C'est compris !" + stats de lecture (`annonce_lectures`)
- Toggle actif/inactif + suppression
- Table `annonces_admin` (colonnes UUID string(36), pas de FK pour compat MySQL)

**Fichiers clés :**
```
app/Models/AnnonceAdmin.php
resources/views/admin/... (bannières)
database/migrations/2026_08_28_105150_create_annonces_admin_table.php
```

### 🏷️ Types d'établissements dynamiques (21 août)
- Remplacement des listes codées en dur par une table `etablissement_types`
- CRUD admin complet
- Code technique auto-généré depuis le libellé (event blur)
- Validation dynamique (`exists:etablissement_types` au lieu de `in:` statique)

**Fichiers clés :**
```
app/Models/EtablissementType.php
app/Http/Controllers/Admin/AdminEtablissementTypeController.php
database/migrations/2026_08_21_113612_create_etablissement_types_table.php
```

### 📱 Adaptation mobile (28-29 août)
- Pages rendues responsive : offres, paiements, établissements, messages, abonnements, types, commerciaux, finance, instituts
- Dialogues/messages déplacés hors des blocs `hidden` pour fonctionner sur mobile
- Fix syntaxe (`@empty`, `@push('scripts')`) sur plusieurs pages admin

---

## 🏗️ Architecture Technique

### Stack
- **Backend :** Laravel 12.56.0 (PHP 8.3+)
- **Frontend :** Blade + Alpine.js 3.x + Livewire 3.x
- **CSS :** Tailwind CSS 3.x
- **Build :** Vite 7.3.2
- **Base de données :** MySQL (c2780050c_maelya_db en prod)
- **Cache :** Redis/File
- **Queue :** Database
- **Email :** SMTP (Mailtrap dev / production SMTP)
- **Storage :** Local/Public (LWS en prod)

### Dépendances principales
```json
{
  "php": "^8.3",
  "laravel/framework": "^12.0",
  "livewire/livewire": "^3.0",
  "barryvdh/laravel-dompdf": "^3.0",
  "maatwebsite/excel": "^3.1",
  "minishlink/web-push": "^9.0"
}
```

### URLs
- **Dev local :** http://127.0.0.1:8000
- **Production :** https://maelyagestion.com
- **Vite dev :** http://localhost:5173

---

## 📂 Structure des Dossiers Clés

```
app/
├── app/
│   ├── Http/Controllers/
│   │   ├── Dashboard/           # Contrôleurs du dashboard
│   │   │   ├── ProduitController.php
│   │   │   ├── ProduitImageController.php (AJAX gallery)
│   │   │   ├── PaymentController.php   # Retours paiement
│   │   │   └── ...
│   │   ├── Admin/               # Super admin
│   │   ├── Webhook/             # Webhooks (GeniusPay)
│   │   ├── BoutiqueController.php   # Boutique publique
│   │   └── Auth/
│   ├── Livewire/
│   │   └── Caisse.php           # Caisse en temps réel
│   ├── Models/
│   │   ├── User.php
│   │   ├── Institut.php
│   │   ├── Produit.php
│   │   ├── Commande.php         # IMPORTANT: numérotation globale
│   │   └── ...
│   ├── Mail/                    # Emails transactionnels
│   ├── Notifications/
│   └── Services/
│       ├── PushNotificationService.php
│       ├── PaymentGatewayManager.php   # Paiements
│       └── Gateways/                   # GeniusPay + virement
│           ├── PaymentGatewayInterface.php
│           ├── GeniusPayGateway.php
│           └── BankTransferGateway.php
│
├── resources/
│   ├── views/
│   │   ├── dashboard/           # Interface admin/gérant
│   │   │   ├── produits/
│   │   │   │   ├── index.blade.php
│   │   │   │   ├── form.blade.php  # CREATE + EDIT
│   │   │   │   └── edit.blade.php  # Wrapper
│   │   │   └── ...
│   │   ├── boutique/
│   │   │   ├── index.blade.php  # Liste produits (Alpine.js)
│   │   │   └── produit.blade.php
│   │   ├── livewire/
│   │   │   └── caisse.blade.php
│   │   └── layouts/
│   │       └── dashboard.blade.php
│   ├── css/app.css
│   └── js/app.js
│
├── routes/
│   ├── web.php                  # Routes principales
│   ├── api.php
│   ├── auth.php
│   └── console.php
│
├── public/
│   ├── icons/                   # PWA icons (PNG + maskable)
│   │   ├── icon-192.png?v=4    # Nouveau logo
│   │   ├── badge-72.png        # Notification badge (blanc)
│   │   └── ...
│   ├── sw.js                    # Service Worker v5
│   ├── manifest.json
│   └── storage -> ../storage/app/public
│
├── database/
│   ├── migrations/
│   └── seeders/
│
└── storage/
    └── app/public/              # Uploads (produits, logos, etc.)
```

---

## 🔑 Conventions de Code

### Nommage
- **Routes :** `dashboard.produits.index`, `shop.commander`
- **Contrôleurs :** PascalCase, suffix `Controller`
- **Modèles :** Singular PascalCase (`Produit`, `Commande`)
- **Tables :** Plural snake_case (`produits`, `commandes`)
- **Vues :** kebab-case (`produits/form.blade.php`)
- **Livewire :** PascalCase (`Caisse.php`)

### UUID
**IMPORTANT :** Tous les IDs sont des UUIDs v7 (pas d'auto-increment).
```php
use Illuminate\Database\Eloquent\Concerns\HasUuids;

protected $keyType = 'string';
public $incrementing = false;
```

### Relations
```php
// belongsTo
public function institut(): BelongsTo

// hasMany
public function produits(): HasMany

// belongsToMany
public function prestations(): BelongsToMany
```

### Cache
```php
Cache::remember('boutique_' . $institut->id . '_produits', 3600, fn() => ...);
Cache::forget('boutique_' . $institut->id . '_produits');
```

**Clés de cache à vider ensemble :**
- `boutique_{institut_id}_produits`
- `caisse_catalog_{institut_id}`

---

## 🚨 Points Critiques et Décisions Architecturales

### 1. Numérotation des Commandes
**PROBLÈME RÉSOLU :** La contrainte `UNIQUE` sur `commandes.numero` est **globale** (tous instituts), mais le générateur cherchait par `institut_id` → doublons.

**Solution :** `Commande::genererNumero()` recherche maintenant **globalement** avec `lockForUpdate()`.

```php
// app/Models/Commande.php
public static function genererNumero(string $institutId): string
{
    $lastCommande = self::where('numero', 'like', "CMD-$date-%")
        ->lockForUpdate()
        ->orderByRaw('CAST(SUBSTRING_INDEX(numero, \'-\', -1) AS UNSIGNED) DESC')
        ->first();
    // ...
}
```

### 1 bis. Code client (CL-0001)
**PROBLÈME RÉSOLU :** la fiche et le PDF affichaient `substr(clients.id, 0, 12)` — les
12 premiers caractères d'un UUID v7, donc un horodatage hexadécimal tronqué : deux
clients créés le même jour avaient un « code » quasi identique, illisible au téléphone
et introuvable par la recherche (aucune colonne `code_client` n'existait).

**Solution :** colonne `clients.code_client` (`CL-0001`, séquentiel **par établissement**,
unique `(institut_id, code_client)`), générée par `Client::genererCodeClient()` dans le
hook `creating` (migration `2027_02_01_100009` + reprise des clients existants dans
l'ordre de création). Un client supprimé logiquement garde son code (pas de réattribution).
Le code est repris dans `Client::scopeRecherche` (liste + caisse), dans la recherche
globale (`SearchController`), la fiche client, le PDF `fiche-client` et la carte de
fidélité ; le sélecteur de client l'affiche sous le nom.

### 1 ter. Contrôle du nom d'établissement
**PROBLÈME RÉSOLU :** l'inscription n'imposait qu'une longueur (`min:2|max:100`) :
« Test », « azerty » ou « Lavage auto » (le libellé du type) passaient, et la liste
des établissements se retrouvait polluée de comptes de test.

**Solution :** `App\Support\NomEtablissement::raisonRejet()` (exposé par la règle
`App\Rules\NomEtablissementValide`) refuse, après normalisation (sans accent ni
ponctuation) : caractères non autorisés (emoji, URL, e-mail), moins de 3 lettres, pas
de voyelle, texte répété (« aaaaa », « testtest »), suite clavier (« azerty »),
nom composé uniquement de mots de remplissage (« Test 1 », « Mon Institut », « Ma
boutique »), et nom égal au libellé du type d'activité (« Lavage auto »).

Branchements : `InscriptionController::store`, `MesInstitutsController::store` et
`update` (la règle ne s'applique qu'au **changement** de nom — une fiche existante
garde son nom historique quand on modifie son adresse), et `AdminInstitutController::renommer`
(route `admin.instituts.renommer`, champ « Renommer » sur la fiche admin : le super
admin corrige un « Test » laissé en production).

Côté inscription, l'étape 2 est bloquée **avant l'envoi** : au clic sur « Étape suivante »,
`POST /inscription/verifier-nom` (`inscription.nom`, throttle 30/min) applique la même
règle et renvoie `{ok, message}` ; en cas de refus, l'étape 1 reste affichée avec le
message + les recommandations sous le champ (`nomInvalide` dans l'état Alpine).
⚠️ Dans un attribut `x-data="…"` (délimité par des guillemets doubles), ne jamais écrire
de guillemet double dans le JS : utiliser des apostrophes ou un sélecteur sans
guillemets (`input[name=_token]`).

### 1 quater. Vœux de nouvel an (bannière + e-mail)
**Bannière** : composant `resources/views/components/banniere-voeux-nouvel-an.blade.php`
inclus dans `layouts/dashboard.blade.php` (hors caisse). Affiché à tous les utilisateurs
du 1er au 7 janvier 2027 (`App\Support\VoeuxNouvelAn::estActif()`, constantes `ANNEE`,
`DEBUT`, `FIN`), une seule fois par utilisateur et par appareil (`localStorage`,
clé `maelya-voeux-{annee}-{userId}`), fermable au clic / Échap.

**E-mail** : `App\Mail\VoeuxNouvelAn` + `resources/views/emails/voeux-nouvel-an.blade.php`
(gabarit HTML festif, nom de l'établissement, 3 vœux, bouton « Accéder à mon espace »).
Envoi par la commande `voeux:nouvel-an` (options `--annee=`, `--institut=`, `--dry-run`,
`--force`), planifiée chaque jour de janvier à 08:00 (`routes/console.php`, `when(month === 1)`),
refusée avant le 1er janvier sauf `--force`. Un seul e-mail par établissement et par année :
table `voeux_envoyes` (unique `institut_id, annee`), destinataire =
`Institut::proprietaireEffectif()`.

### 2. Galerie Photos Produits (AJAX)
**Architecture :** Séparée du formulaire principal pour éviter imbrication HTML invalide.

**Fichiers clés :**
- `ProduitImageController.php` : toutes méthodes retournent JSON
- `form.blade.php` : composant Alpine.js `galerieManager()`
- Upload max : **5 Mo** par image, **5 images max** par produit

**Bug résolu :** `@json()` avec `(bool)` cast + `fn()` confondait le parser Blade → utiliser `@php` pour pré-calcul.

```php
@php
    $imagesData = ($images ?? collect())->map(function($img) {
        return [
            'id' => $img->id,
            'url' => asset('storage/' . $img->chemin),
            'is_principale' => $img->is_principale ? true : false,
        ];
    })->values()->toArray();
@endphp
<div x-data="galerieManager({ images: {{ json_encode($imagesData) }}, ... })">
```

### 2 bis. Formulaires AJAX — motif « fragment serveur »
Modules équipés : **Prestations** (création / édition / bascule / suppression de
prestations et de catégories), **Clients** (création / édition / archivage /
suppression, approuver / rejeter un avis), **Rendez-vous** (liste + fiche),
**Produits** (modale produit, actions groupées, suppression, catégories),
**Devis & Factures** (fiches devis et facture), **Crédits** (fiche et
paramètres), **Fiche vente** (annulation, avoir, sondage), **Bons de commande**,
**Commandes boutique** (liste + fiche), **Fournisseurs**, **Employés**,
**Avis clients**, **Stock** (entrée / correction), **Dépenses** et **Finances**,
**Inventaire** (validation), **Cuisine** et **Salle** (restaurant), **fiche
commande restaurant**, **Menu du restaurant** (sections + plats), **Lavage**
(file d'attente, fiche passage, formules, véhicules, carnets), **Pressing**
(retraits du jour, fiche dépôt, tarifs et catégories), **Sport** (formules,
fiche abonnement, accueil / pointage, planning des cours), **Remises & Avoirs**
(codes de réduction : création, édition, duplication, activation, suppression,
génération en lot, avoirs), **Fidélité** (programme, récompense, ajustement),
**Mes établissements** (vitrine, réservation, logo, réactivation) et **fiche
client** (photos, régénération de la carte de fidélité), sans rechargement.

Pour les pages au gabarit simple, préférer le composant générique
`maelyaAjax.page('[data-xxx-zone]')` (voir plus bas) : la vue se résume alors à
une zone `[data-xxx-zone class="space-y-…"]` qui inclut un partiel `_contenu`,
et `data-ajax` sur les formulaires. Les retours d'action s'affichent en toast
global (plus de bandeau en tête de page).

Encarts partagés : `App\Support\FragmentPage::charge($vue, $donnees, $message, $cible)`
construit la charge utile générique — les contrôleurs exposent alors une méthode
statique `donnees()` / `donneesShow()` réutilisée par la page et par le fragment
(ex. `LavageFileController::donnees()`, `PressingDepotController::donneesShow()`).
Quand une action est partagée entre une liste et une fiche, la liste envoie
`data-fragment="…"` (`retraits`, `file`, `finances`…) et le contrôleur choisit la
vue partielle correspondante.

Tous les écrans prévus par les lots 1 à 3 sont convertis. Restent
volontairement en rechargement classique : les pages de création / édition
dédiées, le paramétrage, les exports / PDF et **le changement d'établissement**
(`mes-instituts.switch`, qui recharge toute l'application dans le nouveau
contexte).

**Principe** — le serveur reste seul maître du rendu :
1. un formulaire marqué `data-ajax` est envoyé en `fetch` (`Accept: application/json`,
   `X-CSRF-TOKEN`) par `window.maelyaAjax.envoyer(url, { body })`
   (`resources/js/ajax-crud.js`, exposé dans `app.js`) ;
2. la route répond la **même chose qu'au rendu initial** — mêmes règles de
   validation, mêmes messages `lang/fr/validation.php` — mais en JSON :
   `{ ok, message, html, … }` où `html` est le fragment Blade re-rendu ;
3. en cas de succès, la page remplace la zone (`[data-prestations-zone]`) par
   `html` et affiche `message` en toast (`window.maelyaAjax.toast(...)`) ;
4. en 422 (modale), `errors` est affiché champ par champ dans la modale ;
   en 403 / 419 / 500 / réseau, `message` est affiché tel quel.

**Composant générique** (`resources/js/ajax-crud.js`) :
```blade
<div x-data="maelyaAjax.page('[data-xxx-zone]')">
    <div data-xxx-zone class="space-y-5">@include('dashboard.xxx._contenu')</div>
</div>
```
Il branche par délégation tous les `form[data-ajax]` de la page, lit
`form.getAttribute('action')` (un champ `name="action"` masque `form.action`),
ajoute `?fragment=…` si le formulaire porte `data-fragment`, navigue si la
réponse porte `redirect`, referme la modale désignée par `data-fermer="#id"`,
remplace la zone par `html` (et met en évidence `cible`), affiche `message`
en toast et émet `maelya-ajax-succes` (bubbles) — les modales `x-show`
s'y abonnent (`@maelya-ajax-succes="show = false"` ou
`window.addEventListener('maelya-ajax-succes', …)`) pour se refermer.
`data-selection-requise` empêche l'envoi d'une action groupée sans case cochée.

**Pourquoi ce choix** (plutôt qu'un JSON « métier » + rendu JS) : rien n'est
réécrit en JavaScript (lignes, badges, compteurs, filtres restent dans Blade),
aucun message de validation n'est dupliqué, et le site fonctionne sans
JavaScript (les contrôleurs gardent la redirection + flash si la requête n'est
pas JSON : toutes les actions se replient sur le comportement historique).

**Points d'attention :**
- `app/Support/FragmentPrestations.php`, `FragmentClients.php`,
  `FragmentRdv.php`, `FragmentProduits.php`, `FragmentDevis.php` et
  `FragmentFacture.php` portent les données de la page (`donnees()`) et la
  charge utile (`charge()`) — la vue et le fragment partagent exactement les
  mêmes variables ;
- **Produits** : la modale « Catégories » et le sélecteur de catégorie de la
  modale produit vivent **hors** de la zone → la charge utile renvoie en plus
  `html_categories` (liste de la modale) et `categories` (`[{id, nom}]`, pour
  reconstruire les `<option>` de la modale via un événement
  `produits-categories`) ; `ids` resynchronise la sélection des actions
  groupées (une ligne supprimée ne reste pas cochée) ;
- **Devis & Factures** : la zone remplacée est la fiche entière (badge de
  statut, boutons de décision, totaux, paiements, modales) car accepter un
  devis ou encaisser un paiement change tout l'écran ; les modales qui portent
  des montants (paiement, annulation, « marquer payée ») sont **dans** le
  fragment pour rester à jour (le `max` du champ montant suit le reste à
  payer) ; les actions qui changent de page (`devis.transformer`,
  `devis.destroy`) répondent `{ ok, message, redirect }` et le JS navigue ;
- **pages à composant Alpine maison** (`remisesAvoirs()`, `formulesPage()`,
  `vehiculesPage()`, `carnetsPage()`, `pressingTarifsPage()`) : le composant
  enveloppe `maelyaAjax.page(...)` (`const page = maelyaAjax.page(...)`,
  `return { ...page, init() { page.init.call(this); this.initMetier(); }, ... }`)
  pour ne pas écraser `init()` ; les modales `x-show` restent pilotées par
  l'état du conteneur et se referment sur `@maelya-ajax-succes` ;
- **Remises & Avoirs** : le bloc JSON `#codes-donnees` (données de la modale
  d'édition) et la liste des clients vivent **hors** de la zone (un `<script>`
  injecté par `innerHTML` ne s'exécute pas) ; chaque réponse JSON porte donc
  `donnees` (carte des codes) et `clients`, et la page les recopie
  (`@maelya-ajax-succes="donnees = $event.detail.data.donnees; …"`) ;
- **fiche client** : l'onglet affiché (`tab`, `setTab`), les sous-onglets
  (`sous`, `setSous`) et le filtre d'activité (`filtreActivite`) sont des états
  Alpine du conteneur de la page : le fragment `_show` re-rendu garde donc le
  même état après une action ; la fiche comporte **6 onglets groupés** (Achats,
  RDV, Documents, Finances, Activité, Photos) — les anciens liens
  `?onglet=devis|factures|commandes|credits|remises|timeline` sont ramenés vers
  leur groupe dans `show.blade.php` ; le compteur de l'onglet Photos et la
  galerie sont dans la zone ; le formulaire d'archivage vit **hors** du menu
  téléporté (`x-teleport="body"`) : téléporté, son `data-ajax` n'était pas
  intercepté et la page se rechargeait ;
- **menu du restaurant** : les bascules « menu du jour » et « activer /
  désactiver » gardent leur appel JSON local (`platLigneMenu`, sans
  rechargement) ; seul le reste (plats, sections) passe par le fragment. Les
  états sont relus des attributs `data-*` après chaque re-rendu ;
- **sport** : le paiement d'un passage est partagé entre l'accueil et le
  planning des cours (`data-fragment="cours"`, `?fragment=cours`) ;
- **un partiel rendu seul ne voit pas les `@php` de la vue parente** : toute
  variable calculée dans la page (ex. `$typeDemande` des formules de sport,
  `$tabs` de la fiche client, `$lienTri` des remises) doit être recalculée dans
  le partiel ;
- un formulaire `data-ajax` peut porter `data-fragment="…"` : les actions
  partagées entre une liste et une autre page ne renvoient le fragment que dans
  ce cas — `?fragment=clients` pour `avis.approuver` / `avis.rejeter` (page
  Avis autonome sinon), `?fragment=index` pour `rdv.confirmer` / `rdv.terminer`
  / `rdv.annuler` (fiche du RDV sinon) ; les autres pages gardent leur
  redirection ;
- les formulaires `data-confirm` (terminer / annuler un RDV) passent par la
  modale de confirmation habituelle puis `requestSubmit()` : l'événement
  `submit` arrive bien jusqu'au gestionnaire AJAX ;
- dans une page à deux vues (Clients : grille + tableau), la même entité existe
  deux fois : `surligner()` met en évidence **toutes** les occurrences et ne
  fait défiler que la visible ;
- les filtres de la page (`search`, `categorie_id`) sont renvoyés dans l'URL de
  la mutation (query string conservée) : la liste re-rendue reste filtrée ;
- aucune `session()->flash()` sur le chemin JSON : elle s'afficherait au
  prochain rechargement (message « fantôme ») ;
- **ligne ajoutée / modifiée** : la charge utile porte
  `cible: { type, id, etat: 'nouvelle'|'modifiee' }` ; les lignes et cartes du
  fragment portent `data-prestation="…"` / `data-categorie="…"` et
  `maelyaAjax.surligner(zone, cible)` ajoute `maelya-ligne-nouvelle` (fondu +
  glissement + surlignage) ou `maelya-ligne-modifiee` (surlignage seul), puis
  la retire à la fin de l'animation. La ligne hors écran est ramenée au centre ;
- **toast de message** : `maelyaAjax.toast(texte, type)` crée (à la demande)
  un conteneur fixe `.maelya-toasts` (bas à droite, `z-index: 120`) et y empile
  des `.maelya-toast-succes` / `.maelya-toast-erreur` — le message reste
  visible même quand l'action se fait en bas d'une longue liste ou dans une
  modale. Succès : disparaît après 5 s ; erreur : 8 s. Le minuteur est suspendu
  au survol / focus, la fermeture est manuelle (✕), et un même message déjà
  affiché est remplacé au lieu d'être empilé (4 toasts maximum). Les toasts
  Produits et le « code copié » de Remises & Avoirs passent par lui aussi ;
- la modale de confirmation globale (`layouts/dashboard.blade.php`,
  `proceed()`) utilise `form.requestSubmit()` : `form.submit()` ne déclenche
  pas l'événement `submit`, les formulaires `data-ajax` n'auraient pas été
  interceptés. Elle se ferme aussi immédiatement (aucune navigation) ; le
  composant `x-modal-confirm` accepte `ajax="true"` (ajoute `data-ajax` et
  `data-fermer="#<id>"` sur son formulaire) pour les fiches Devis & Factures ;
- `data-fermer="#modal-paiement"` sur un formulaire : la modale visée est
  refermée après un succès (`#modal-paiement` est masquée par `hidden`, pas
  par Alpine) ;
- **piège DOM** : un champ `name="action"` masque `form.action` (le formulaire
  des actions groupées Produits en a un) → lire `form.getAttribute('action')` ;
- le déclencheur AJAX de la modale produit est le bouton « Ajouter un produit »
  du catalogue vide (`$dispatch('open-produit')`) ; le bouton « Nouveau
  produit » de l'en-tête reste un lien vers la page de création ;
- le composant Alpine `prestationsPage` est enregistré
  dans `@push('scripts')` (avant `alpine-app.js`, comme le module restaurant) ;
- `AbonnementActif` renvoie déjà un 403 JSON aux requêtes JSON (mode lecture
  seule) : le message s'affiche en toast d'erreur, sans rechargement.

**Ne pas généraliser sans le prévoir :** téléchargements (PDF/CSV) et
impressions restent en `GET` classique ; un `fetch` qui suit une redirection
vers `/login` renvoie du HTML en 200 (détecté par `ajax-crud.js`).

### 3. Formulaires Imbriqués (DANGER !)
**BUG CRITIQUE CORRIGÉ :** Ne JAMAIS imbriquer `<form>` dans `<form>`.

```html
<!-- ❌ INTERDIT -->
<form id="produit-form">
    <form id="delete-form"></form>
</form>

<!-- ✅ CORRECT -->
<form id="produit-form">
    ...
</form>
<form id="delete-form" style="display:none">
    ...
</form>
```

### 4. Boutique : Modal Commander
**BUG RÉSOLU :** `:disabled="submitting"` sur `<button type="submit">` annulait la soumission.

**Solution :** Pas de `disabled`, uniquement flag `submitting` pour UI + `event.preventDefault()` dans handler.

```javascript
handleSubmit(event) {
    if (this.submitting) { event.preventDefault(); return; }
    this.submitting = true;
    // Le formulaire se soumet normalement
}
```

**Réouverture automatique du modal si erreur serveur :**
```php
commandeOpen: {{ session('error') || $errors->any() ? 'true' : 'false' }},
```

### 5. Service Worker et Cache
**Version actuelle :** `maelya-v11`

> ℹ️ `CACHE_VERSION` est incrémentée à **chaque modification de `public/sw.js`**
> (même un simple changement du handler `push`), pas seulement lors d'un
> changement de `PRECACHE_ASSETS` ou de la stratégie de cache : la nouvelle
> version est ainsi activée immédiatement et l'ancien cache purgé.

**Assets versionés :** `?v=4` pour bypass cache (icons, manifest)

**Fichiers :**
- `public/sw.js` : gestion offline + push notifications
- `resources/views/partials/pwa-update.blade.php` : enregistrement, détection
  d'une mise à jour et bannière « Une nouvelle version est disponible »
- Cache strategy : `cacheFirst` pour assets statiques

**Mise à jour (partial `pwa-update`) :**
- `updateViaCache: 'none'` et `reg.update()` (focus, visibilité, réseau, 30 min) ;
- nouveau SW qui s'auto-active (`skipWaiting`) → `controllerchange` →
  rechargement automatique (garde anti-boucle 15 s ; si le rechargement est
  différé, la bannière est proposée) ;
- SW en attente → bannière ; clic « Télécharger » → la bannière disparaît
  aussitôt, `SKIP_WAITING` au worker, rechargement forcé (filet 1,5 s) ;
- si le worker est **encore** en attente au chargement suivant alors que
  l'utilisateur vient de cliquer (< 10 s) : `unregister()` + purge des caches
  + rechargement, au lieu d'une bannière qui revient indéfiniment ;
- `?reset-pwa=1` reste la réparation manuelle.

### 6. Notifications Push
**Service :** `PushNotificationService.php`

**Icônes :**
- `icon-192.png?v=4` : logo principal
- `badge-72.png?v=4` : silhouette blanche (Android status bar)

**Méthodes :**
```php
PushNotificationService::sendToUser($user, $titre, $corps, $url);
PushNotificationService::sendToAdmins($titre, $corps, $url);
```

**Son de nouvelle commande :** le service worker relaie chaque push aux onglets
ouverts (`{ type: 'maelya:notification-son' }`) ; `partials/sound-commande.blade.php`
joue `public/sounds/nouvelle-commande.wav` et interroge toutes les 15 s
`dashboard.boutique.commandes.count-nouvelles` en secours (sans permission
push). Détails : `docs/module-boutique-en-ligne.md` §9.4.

### 6 bis. Messages flash : une seule fois, par le layout
Les messages `session('success')`, `session('error')` et `session('warning')` sont
rendus **par le layout** (`layouts/dashboard.blade.php`, `layouts/admin.blade.php`,
`layouts/commercial.blade.php`) : une page ne doit **pas** les réafficher dans son
propre gabarit, sinon le message apparaît deux fois (ex. « Échéance reportée
au … » en haut de la fiche crédit). Les vues `boutique/` (leur layout n'affiche
rien) et `auth/login` gardent leur bandeau local. Verrouillé par
`tests/Feature/Dashboard/FlashUniqueTest.php`.

### 7. Blade vs Alpine.js
**Règle :** Pré-calculer les données complexes dans `@php` avant de passer à Alpine.

```php
// ❌ Ne fonctionne pas bien
@json(($data)->map(fn($x) => ['val' => (bool)$x->field]))

// ✅ Fonctionne
@php $prepared = $data->map(fn($x) => ['val' => $x->field ? true : false])->toArray(); @endphp
{{ json_encode($prepared) }}
```

---

## 🐛 Bugs Récemment Corrigés (Juillet 2026)

| Date | Bug | Solution | Commit |
|------|-----|----------|--------|
| 13/07 | Produits page non centrée | Ajout `mx-auto` | 7fdb1da |
| 13/07 | Toggles CSS invisibles | Remplacement par Alpine.js | 7fdb1da |
| 13/07 | Upload galerie imbriqué | Formulaire sorti du form principal | 7fdb1da |
| 13/07 | Logo push ancien | Icons versionés ?v=4 + SW v5 | 4b161ed |
| 13/07 | Parse error commentaire PHP | Bloc `/** */` réparé | 407c324 |
| 13/07 | Méthodes dupliquées | Suppression doublons store/destroy | cc23495 |
| 13/07 | Images galerie vides | Pré-calcul @php au lieu de @json | 4821a5b |
| 13/07 | Bouton Catégories x2 | Doublon supprimé | a2335c4 |
| 13/07 | Boutique cache non vidé | Cache::forget ajouté | 07ed291 |
| 13/07 | Bouton Enregistrer = suppression | delete-form déplacé hors form | 4d9f16c |
| 13/07 | Modal commande silencieuse | Réouverture + erreur inline | e947880 |
| 13/07 | Bouton disabled bloque submit | Retrait :disabled | e67874a |
| 13/07 | Doublon CMD-YYYYMMDD-XXXX | Numérotation globale + lock | 1f70a2e |

---

## 🔧 Configuration Environnement

### .env (Dev Local)
```env
APP_NAME="Maëlya Gestion"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=maelya_dev
DB_USERNAME=root
DB_PASSWORD=

VITE_DEV_SERVER_URL=http://localhost:5173
```

### .env (Production LWS)
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://maelyagestion.com

DB_DATABASE=c2780050c_maelya_db
```

### Commandes Utiles

**Démarrage local :**
```bash
cd "/Volumes/Dev Disk/maelya-gestion/app"
php artisan serve              # Terminal 1
npm run dev                    # Terminal 2
```

**Tests avant push :**
```bash
php -l path/to/file.php        # Vérifier syntaxe
php artisan view:clear         # Vider cache Blade
php artisan config:clear       # Vider config
```

**Déploiement LWS :**
```bash
git push origin main

# Puis sur le serveur LWS :
cd ~/maelya && git pull origin main && php artisan view:clear && php artisan cache:clear

# Si nouvelle migration :
php artisan migrate --force
```

---

## 📦 Modules et Fonctionnalités

### Système d'Abonnements
**Plans disponibles :**
- `essai` : Gratuit 30j, boutique offerte
- `starter` : 5000 FCFA/mois
- `pro` : 15000 FCFA/mois
- `premium` : 50000 FCFA/mois

**Vérification accès boutique :**
```php
$user->hasBoutiqueAccess() // true pour plan essai + plans avec option boutique
```

### Boutique en Ligne
**Architecture :**
- Catalogue public : `/shop/{slug}`
- Panier localStorage + Alpine.js
- Commande : formulaire AJAX avec modal
- Paiement : Cash à la livraison uniquement
- Notifications : Email + Push au gérant

**Contraintes :**
- Stock > 0 requis
- `visible_boutique = true`
- `actif = true`
- `hasBoutiqueAccess()` validé

### Caisse (Livewire)
**Composant :** `app/Livewire/Caisse.php`

**Features :**
- Recherche produits/prestations temps réel
- Panier réactif
- Application crédits/codes promo
- Multi modes paiement
- Historique ventes

### Gestion Stocks
**Mouvements automatiques :**
- Vente → décrémente stock
- Retour → incrémente stock
- Correction manuelle → historique mouvement

### Statistiques des modules métier (super admin)
Sur la fiche d'un établissement dans l'espace super admin
(`admin.instituts.show`), en plus des statistiques générales (ventes,
commandes, clients…), un bloc **« Module métier »** affiche les indicateurs du
module actif de l'établissement (pressing, lavage auto, restaurant, salle de
sport) — calculés par `App\Services\ModuleMetierStatistiqueService::pour()`
avec le même sélecteur Jour / Mois / Total que les autres cartes :

- chaque requête est cadrée sur `institut_id` (sans le scope multi-tenant) :
  le super admin consulte un établissement hors de sa session ;
- mêmes indicateurs que l'écran du module (mêmes dates de référence, mêmes
  règles de calcul) : par exemple restaurant = commandes, couverts, ticket
  moyen, recette encaissée, commandes en ligne / annulées ; pressing =
  dépôts, pièces, recette ; lavage = passages, recette, abonnements ; salle
  de sport = passages, membres, abonnements, recette ;
- quelques **instantanés** non filtrés par période (en cours, tables
  occupées, impayés, abonnements actifs, cours actifs…) ;
- rien n'est affiché (et aucune requête n'est lancée) pour un établissement
  sans module métier ou dont les tables ne sont pas encore migrées.

### Aide & FAQ (source unique)
La page **Aide & FAQ** (`dashboard.faq`) et la **documentation PDF**
(`dashboard.faq.pdf`, `dashboard/faq-pdf.blade.php`) sont générées depuis la
même source : `App\Support\Faq`.

- `Faq::categories(?Institut $institut)` retourne les catégories visibles pour
  l'utilisateur courant ; `Faq::totalQuestions()` et `Faq::nbModulesMetier()`
  alimentent les compteurs affichés (aucun chiffre figé dans les vues).
- **Réponses liées à l'offre** : la question « Comment changer de plan » et
  l'entrée « Multi-établissements » sont construites depuis la table
  `plans_abonnement` (nom, prix, `max_instituts`, `max_employes`, `duree_jours`)
  et la matrice `config/plans-features.php` (fonctionnalités incluses). Modifier
  un plan dans l'espace super admin met donc la FAQ à jour sans toucher au code.
  Repli sur des plans par défaut si la table est vide (base non seedée).
- **Modules métier** : `Faq::categorieModule($institut?->moduleMetier())` ajoute,
  juste après « Prise en main », une catégorie par module (pressing, restaurant,
  salle de sport, lavage auto) — libellé, emoji et questions propres au module.
  Un établissement sans module actif (ou dont le type ne porte pas de module) ne
  voit aucune de ces catégories.
- Ajouter une question : compléter le tableau dans `Faq`
  (`questionsSupplementaires()` pour une catégorie existante, méthode dédiée
  pour une nouvelle catégorie). Page et PDF suivent automatiquement.
- Garde-fou : `tests/Feature/Dashboard/FaqTest.php` (catégories de module
  conditionnelles, prix/limites lus en base, PDF issu de la même source).

---

## 🎨 Design System

### Couleurs (Tailwind)
- **Primary :** Purple 600 (`bg-primary-600`, `text-primary-600`)
- **Success :** Emerald
- **Warning :** Amber
- **Danger :** Red

### Composants Réutilisables
```blade
{{-- Boutons --}}
<button class="btn-primary">...</button>
<button class="btn-outline">...</button>

{{-- Cards --}}
<div class="card">
    <div class="card-header">...</div>
    <div class="card-body">...</div>
</div>

{{-- Inputs --}}
<input type="text" class="form-input">
<select class="form-select">...</select>

{{-- Confirmation avant action sensible --}}
<form method="POST" action="..." data-confirm="Supprimer cet élément ?">
    @csrf @method('DELETE')
    <button class="btn-danger">Supprimer</button>
</form>
```

**Ne jamais utiliser `window.confirm()` / `onsubmit="return confirm(...)"`** : le
partial `partials/confirm-modal.blade.php` (inclus dans les layouts dashboard,
admin, commercial et boutique) affiche une modale maison. Il suffit de poser
`data-confirm="message"` sur le `<form>` ; options : `data-confirm-titre`,
`data-confirm-bouton`, `data-confirm-danger="false"` (confirmation neutre). En
JS : `await window.maelyaConfirm('message', { titre, confirmer, danger })`
renvoie un booléen.

### Dark Mode
Supporté via classes Tailwind `dark:` — basé sur la préférence système.
Sur le site public, le thème est mémorisé via `localStorage['maelya-theme']`
(`light` / `dark` / `system`).

### Site public (landing) — design system `lp-*`
Les pages vitrine (`resources/views/landing/*`, layout
`resources/views/layouts/landing.blade.php`) utilisent un design system dédié,
défini dans `@layer components` de `resources/css/app.css` :

| Classe | Rôle |
| --- | --- |
| `lp-container` | Largeur de contenu (max-w-6xl) + gouttières responsives |
| `lp-section` / `lp-section-alt` | Rythme vertical des sections / fond alterné |
| `lp-eyebrow`, `lp-h1`, `lp-h2`, `lp-h3`, `lp-lead`, `lp-muted` | Typographie |
| `lp-card`, `lp-card-hover` | Cartes (bordure fine, ombre douce) |
| `lp-btn-primary`, `lp-btn-secondary`, `lp-link` | Actions et liens |
| `lp-cta-panel` | Panneau d'appel à l'action de fin de page |
| `lp-field`, `lp-label` | Champs de formulaire |

Règles à respecter :
- design sobre et clair : **pas de larges bandes en dégradé** dans les en-têtes
  et pieds de page (les anciennes classes `.hero-fade` et le bloc d'overrides
  « DARK MODE — Landing pages » sur `body.landing` ont été supprimés) ;
- chaque vue publique porte elle-même ses variantes `dark:` (tout ajout de
  classe doit être doublé d'un `dark:`) — garde-fou :
  `tests/Feature/Landing/DesignPublicTest.php` ;
- les classes `lp-*` sont compilées : après toute nouvelle classe, lancer
  `npm run build` et commiter `public/build/` (le test vérifie que les classes
  du design system sont bien présentes dans le CSS compilé) ;
- la couche `utilities` de Tailwind passe après `components` : une classe
  utilitaire posée sur le même élément surcharge `lp-*` sans `!important`.

---

## 📱 PWA

**Fichiers :**
- `public/manifest.json` : config PWA
- `public/sw.js` : Service Worker
- Icons : `/public/icons/` (192, 512, maskable)

**Installation :**
- Chrome/Edge : bouton "Installer" automatique
- iOS : "Ajouter à l'écran d'accueil"

**Offline :**
- Page `/offline.html` servie si hors ligne
- Cache assets statiques (stratégie cacheFirst)

---

## 🔐 Authentification et Rôles

**Rôles :**
- `super_admin` : Accès complet système
- `proprietaire` : Propriétaire d'établissement(s)
- `gerant` : Gérant d'un institut
- `employe` : Employé d'un institut

**Middleware :**
```php
Route::middleware(['auth', 'role:proprietaire'])->group(function() {
    // Routes réservées propriétaires
});
```

**Relations :**
- User → owns many Instituts (proprietaire_id)
- User → works at Institut (via employes table)

**Inscription (`GET/POST /inscription`) :**
- parcours en **2 étapes** (Établissement puis Compte) dans une seule page Alpine :
  l'étape 1 est validée côté navigateur avant de passer à l'étape 2 (et à la
  touche Entrée) ; en cas d'erreur serveur, la page rouvre l'étape concernée ;
- la bascule entre étapes est un **fondu croisé** : les deux panneaux occupent la
  même cellule de grille et le conteneur anime sa hauteur (mesurée sur l'étape
  active, suivie par `ResizeObserver`), pour éviter que la page saute ;
- création transactionnelle : `instituts` + `users` (admin, propriétaire) +
  **essai gratuit** (plan d'essai par slug `essai`, ou à défaut plan actif de
  type `essai` ; durée lue dans `duree_jours`) + `Auth::login` ;
- **pays** obligatoire (`App\Support\PaysAfriqueOuest` : 15 pays d'Afrique de
  l'Ouest dans l'ordre alphabétique + « Autre », stocké dans `instituts.pays`) et
  **téléphone obligatoire** : l'indicatif du pays choisi s'affiche à côté du champ
  et est préfixé côté serveur (`+225 07 …`) ; « Autre » conserve le numéro
- **présélection du pays par IP** : `GET /inscription/pays` (`InscriptionController::paysDepuisIp`
  → `App\Services\GeolocalisationPaysService`, API `get.geojs.io`, résultat mis en
  cache 24 h par IP condensée en MD5, aucun appel pour une IP privée) renvoie le
  pays du visiteur ; la page l'applique au chargement (`Alpine` `init()`) sauf si
  un pays est déjà saisi (retour de validation) ou choisi à la main. Hors Afrique
  de l'Ouest → « Autre » ; en cas d'échec → pays par défaut (Côte d'Ivoire). Le
  Service Worker ne met jamais cette réponse en cache (elle dépend de l'IP) ;
  international saisi tel quel ;
- les établissements créés avant l'ajout du champ sont repris par la migration
  `2026_12_17_130000_backfill_pays_on_instituts_table` (pays déduit du préfixe
  international du téléphone, sinon « Côte d'Ivoire ») ; le pays est affiché sur
  la fiche établissement de l'espace admin ;
- **parrainage** optionnel par code (commercial prioritaire sur parrain) ;
- `POST /inscription` est limité en débit (`throttle:5,1`) et protégé par un
  **honeypot** (`website`, champ invisible qui doit rester vide) ;
- les e-mails (bienvenue, notification super admins) sont envoyés après commit
  dans un `try/catch` : un incident SMTP ne fait pas échouer l'inscription ;
- l'ancienne route Breeze **`/register` redirige vers `/inscription`**.

**Type d'établissement (type d'activité) :**
- choisi à la **création** de l'établissement (inscription, « Créer un établissement ») ;
- **figé ensuite côté utilisateur** : la page d'édition (`dashboard/mes-instituts/edit`)
  l'affiche en lecture seule et `MesInstitutsController::update` ignore le champ
  `type` — sinon un propriétaire pourrait basculer d'une activité à l'autre sur
  le même établissement au lieu de souscrire une formule multi-établissements ;
- **seul le super admin peut le changer** : fiche établissement de l'espace admin
  (`PATCH admin/instituts/{institut}/type`, `AdminInstitutController::changerType`,
  liste des types actifs). Le module métier suit automatiquement le nouveau type.

---

## 📊 Base de Données

### Tables Principales
```
users
instituts
clients
produits
  └── produit_images (galerie)
prestations
commandes
  └── commande_items
ventes
  └── vente_items
rdvs (rendez-vous)
abonnements
push_subscriptions
```

### Migrations Importantes
- `visible_boutique` sur `produits` : défaut `true`
- `numero` sur `commandes` : UNIQUE global (pas par institut !)
- UUIDs v7 partout (pas d'auto-increment)

---

## 🧪 Tests et Validation

**Avant chaque push :**
1. Vérifier syntaxe : `php -l file.php`
2. Tester fonctionnalité en local
3. Vérifier logs : `storage/logs/laravel.log`
4. Clear caches : `php artisan view:clear && php artisan config:clear`

**En cas d'erreur 500 en prod :**
```bash
# SSH sur LWS
tail -100 ~/maelya/storage/logs/laravel.log
```

---

## 📝 Notes pour le Prochain Agent

### Préférences Utilisateur (depuis /memories/)
- Toujours répondre en **français**
- Projet déployé sur **LWS** (pas Vercel/Railway)
- Commande de déploiement complète obligatoire après chaque tâche
- Ne pas rappeler commandes si explicitement en dev local

### Patterns à Suivre
1. **Jamais d'auto-increment**, toujours UUIDs
2. **Cache double** : boutique + caisse (les 2 ensemble)
3. **Validation serveur + client** pour formulaires critiques
4. **JSON responses** pour AJAX (pas de redirect)
5. **Anti double-clic** sur tous les formulaires de paiement/commande
6. **lockForUpdate()** pour numérotations séquentielles
7. **Pré-calcul @php** avant Alpine.js pour data complexes

### Erreurs Fréquentes à Éviter
❌ `@json()` avec cast `(bool)` et `fn()` → parser Blade confus  
❌ Formulaires imbriqués `<form><form>` → HTML invalide  
❌ `:disabled` sur `<button type="submit">` → bloque soumission  
❌ Filter par `institut_id` si contrainte UNIQUE globale  
❌ Oublier de vider cache boutique ET caisse ensemble  

### Workflow Git
```bash
# Faire modifications
php -l fichier.php              # Test syntaxe
git add -A
git commit -m "🐛/✨/📝 Message"
git push origin main

# Ne jamais push sans test local !
```

### Structure des Commits
- `🐛 Fix:` Bug correction
- `✨ Feature:` Nouvelle fonctionnalité
- `📝 Docs:` Documentation
- `🎨 Style:` UI/UX
- `♻️ Refactor:` Code cleanup
- `⚡ Perf:` Performance

---

## 🚀 Checklist Démarrage Nouvel Ordinateur

```bash
# 1. Clone du repo
git clone [URL] maelya-gestion
cd maelya-gestion/app

# 2. Dépendances
composer install
npm install

# 3. Environnement
cp .env.example .env
php artisan key:generate

# 4. Base de données
# Créer DB locale
php artisan migrate
php artisan db:seed  # optionnel

# 5. Storage link
php artisan storage:link

# 6. Lancer serveurs
php artisan serve    # Terminal 1
npm run dev          # Terminal 2

# 7. Accès
# http://127.0.0.1:8000
```

---

## 📞 Support et Ressources

**Documentation Laravel :** https://laravel.com/docs/12.x  
**Alpine.js :** https://alpinejs.dev  
**Tailwind CSS :** https://tailwindcss.com  
**Livewire :** https://livewire.laravel.com

**Logs Production :**
```bash
ssh user@lws-server
tail -f ~/maelya/storage/logs/laravel.log
```

---

## ✅ État Actuel (17 Juillet 2026)

**Fonctionnalités Stables :**
- ✅ Multi-instituts
- ✅ Gestion clients/RDV
- ✅ Caisse Livewire complète
- ✅ Boutique en ligne + commandes
- ✅ Abonnements SaaS
- ✅ Notifications push
- ✅ PWA installable
- ✅ Galerie produits AJAX
- ✅ Système de crédits/fidélité

**En Cours / À Faire :**
- ⏳ Tests unitaires
- ⏳ Migration PostgreSQL (optionnel)
- ⏳ API mobile (si nécessaire)
- ⏳ Internationalisation (actuellement FR uniquement)

**Bugs Connus :**
- Aucun critique à ce jour

---

**🎯 Prêt à continuer le développement ! Bon courage ! 🚀**
