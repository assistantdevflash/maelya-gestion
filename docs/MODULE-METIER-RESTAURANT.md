# Couche « modules métier » — Restaurant

**Version :** 1.0
**Date :** 8 décembre 2026
**Périmètre :** module `restaurant` du registre `config/modules-metier.php`
**Prérequis de lecture :** [MODULE-METIER-PRESSING.md](./MODULE-METIER-PRESSING.md) (socle générique), [MODULE-METIER-LAVAGE-AUTO.md](./MODULE-METIER-LAVAGE-AUTO.md)

---

## 1. Objectif

Un restaurant ne se gère pas comme un salon de coiffure : on n'y prend pas un
rendez-vous pour un acte à durée fixe, on y ouvre une **commande sur une table**,
on l'envoie en **cuisine**, on la **sert**, puis on l'**encaisse**. Le module
Restaurant ajoute ces quatre gestes au socle existant (caisse, clients, stocks,
finances), sans les dupliquer.

Ce document décrit :

1. ce que le module apporte et ce qu'il n'apporte pas ;
2. son fonctionnement technique (résolution, tables, service, routes) ;
3. la procédure d'implémentation, étape par étape ;
4. les tests attendus et la procédure de déploiement LWS.

> **Règle absolue de non-régression** : un établissement dont le type n'est pas
> rattaché au module `restaurant` ne voit **aucun** nouvel écran, et reçoit un
> **404** sur les routes `dashboard.restaurant.*`. L'application en production
> doit continuer à fonctionner exactement comme avant pour tous les autres
> types (salon, pressing, lavage, boutique…).

---

## 2. Principe directeur : module ≠ feature

Le socle distingue deux portes indépendantes :

| Porte | Dépend de | Effet si fermée |
|---|---|---|
| `feature:*` (middleware) | plan d'abonnement | page d'upgrade ou message « nécessite un plan supérieur » |
| `module:*` (middleware) | **type d'établissement** | **404**, menu masqué, aucune trace dans l'interface |

Le module Restaurant se greffe donc sur la seconde porte uniquement : un
restaurant en essai gratuit dispose de tous ses écrans, un salon de coiffure en
Premium n'en voit aucun.

Résolution du module (déjà en place, inchangée) :

```
User::aModule('restaurant')
  → User::institutActif
    → Institut::moduleMetier()
      → etablissement_types.module_metier  (cache 30 min)
        → config('modules-metier.restaurant')
          → vérification de Schema::hasTable() sur les tables déclarées
```

Le **contrôle des tables** est ce qui rend le déploiement sûr : si le code part
en production avant la migration, `moduleMetier()` renvoie `null`, le menu
disparaît et les routes tombent en 404 — au lieu de provoquer une erreur SQL.

---

## 3. Ce que le module apporte

### 3.1. Salle et tables

- `restaurant_tables` : nom libre (`T1`, `Terrasse 2`, `Bar 3`), **zone**
  (`salle`, `terrasse`, `bar`, `étage`…), capacité, ordre d'affichage, actif.
- L'écran **Salle** affiche les tables en grille, avec :
  - l'état **libre** / **occupée** (déduit des commandes ouvertes, aucun champ
    à maintenir à la main) ;
  - la commande en cours et son montant ;
  - les actions *Ouvrir une commande*, *Modifier*, *Désactiver*.
- Une table désactivée reste lisible sur les commandes passées : elle n'est
  simplement plus proposée à l'ouverture.

### 3.2. Commandes

Une commande porte :

| Champ | Rôle |
|---|---|
| `numero` | `R-YYMMDD-0001`, unique par établissement |
| `type_service` | `sur_place`, `emporter`, `livraison` |
| `table_id` | obligatoire pour `sur_place`, nul sinon |
| `couverts` | nombre de couverts (indicateur de tickets moyens) |
| `client_id` | facultatif (client identifié, historique, crédit) |
| `statut` | `en_cours` → `servie` → `payee`, ou `annulee` |
| `montant_total` / `montant_paye` | recalculés depuis les lignes |

Les **lignes** (`restaurant_commande_lignes`) portent le plat, la quantité, le
prix figé au moment de la commande, une note libre (« sans oignon », « bien
cuit ») et un **statut de préparation** :

```
en_attente → en_preparation → pret → servi
```

Le statut de la commande se déduit des lignes : elle passe à `servie` quand
toutes ses lignes sont prêtes ou servies. L'encaissement, lui, reste une action
explicite (on ne sait pas quand le client demande l'addition).

`servie` signifie « les plats ne sont plus au passe, ils sont arrivés à table » :
c'est distinct de `pret`, que la cuisine renseigne elle-même. Le bouton de la
fiche commande s'appelle donc **Plats remis au client** ; il apparaît tant que
la commande est `en_cours` et marque d'un coup les lignes restantes comme
servies. Il ne touche pas à l'argent et ne libère pas la table : la table reste
occupée tant que la commande n'est pas payée ou annulée.

### 3.3. Envoi en cuisine et écran Cuisine

- **Envoyer en cuisine** fait passer les lignes `en_attente` à
  `en_preparation` et horodate `envoye_le`.
- L'écran **Cuisine** (KDS) liste uniquement les lignes `en_preparation` et
  `pret`, regroupées par commande et par table, triées par ancienneté — les
  plus vieilles en haut, comme un bon de cuisine.
- Deux boutons par ligne : **Prêt**, puis retour arrière possible tant que la
  commande n'est pas servie.
- Rafraîchissement automatique de la page toutes les 30 secondes : l'écran peut
  rester affiché en cuisine sans manipulation.

### 3.4. Menu

Le menu réutilise le catalogue existant (`categories_prestations` +
`prestations`), comme le pressing et le lavage :

- une **section de carte** = une `CategoriePrestation` (`Entrées`, `Plats`,
  `Grillades`, `Boissons`, `Desserts`…) ;
- un **plat** = une `Prestation` de la section, avec prix et temps de
  préparation (`duree`, en minutes).

L'écran **Menu** reprend l'ergonomie des pages Formules / Tarifs :

- **aucun formulaire visible au chargement** : la création passe par deux
  fenêtres modales (Alpine), ouvertes à la demande — **« Ajouter une section »**
  et **« Nouveau plat »** (bouton dans l'en-tête de la page). La modale de
  section porte deux onglets : **Nouvelle section** et, si le catalogue
  contient des sections non rattachées, **Rattacher une section existante**.
  Les modales se ferment par la croix, « Annuler », `Échap` ou un clic à
  l'extérieur ; le focus est placé sur le premier champ à l'ouverture ;
- une **erreur de validation** rouvre la modale concernée avec la saisie
  conservée (champ caché `_formulaire` : `plat`, `section` ou `rattacher`) ;
- une carte encore vide affiche un état vide qui propose de **créer les
  sections standard** (Entrées, Plats, Grillades, Boissons, Desserts) ;
- sections de la carte présentées en puces : chacune porte deux boutons
  **libellés et visibles** — **« Retirer de la carte »** (détache la section
  du module, la catégorie et ses plats sont conservés) et **« Supprimer »** ;
  une section sans plat n'est retirée que par ces actions explicites ;
- liste groupée par section, avec **Modifier**, **Désactiver / Activer**,
  **Supprimer** (l'édition d'un plat reste un formulaire déplié dans la
  ligne) ;
- un plat désactivé n'apparaît plus dans le formulaire de commande mais reste
  lisible sur les commandes passées (le libellé et le prix sont figés sur la
  ligne).

**Cadrage de la carte.** Un établissement peut exercer plusieurs activités
(salon + pressing + restaurant) : son catalogue de prestations contient alors
des lignes qui n'ont rien à faire sur une carte. La colonne
`categories_prestations.module_metier` désigne donc les sections qui
appartiennent à un module :

- une section créée depuis l'écran **Menu** est automatiquement marquée
  `restaurant` ;
- l'écran **Menu** propose de **rattacher une section existante** (`Entrées`
  déjà créée côté Prestations, par exemple) plutôt que de la recréer ;
- la commande et l'écran Menu ne listent que les sections du module ;
- **repli de compatibilité** : si aucune section n'est encore marquée, tout le
  catalogue reste proposé, exactement comme avant la mise à jour. Un
  établissement existant ne perd donc aucun plat en déployant.

Les autres modules peuvent utiliser la même colonne (`pressing`,
`lavage_auto`) : elle n'est ni propre au restaurant, ni exclusive.

### 3.5. Bar et produits (vente avec stock)

Un restaurant ne vend pas que des plats : le vin, la bière, le soda sont des
**produits du catalogue** (`produits`), avec un stock à suivre. Le module les
rend vendables dans la commande, sans créer un second catalogue.

- Une ligne de commande est **soit un plat, soit un produit** :
  `prestation_id` **ou** `produit_id` (jamais les deux).
- Prix relu **en base** : `prix_promo ?: prix_vente`, comme en caisse et en
  boutique. Un prix posté par le navigateur est ignoré.
- Un produit **ne part pas en cuisine** : la ligne naît `servi` (il n'y a rien
  à préparer), donc elle n'apparaît jamais sur l'écran Cuisine et ne retarde
  pas le bouton « Plats remis au client ». Un badge `Bar` la distingue sur la
  fiche commande.
- **Le stock sort à l'ajout**, pas au paiement : le serveur enregistre « 1
  Beaujolais », `StockService::sortir()` décrémente et trace le mouvement. La
  rupture est donc connue au moment de la commande — pas après que le client a
  bu la bouteille — et le stock affiché reflète le frigo pendant le service.
- **Retour en stock** si la ligne est retirée ou la commande annulée
  (`StockService::entrer()`, type `annulation_vente`).
- Les produits en **rupture** sont grisés et non sélectionnables dans le
  formulaire. Seul le réglage `stock_negatif_autorise` de l'établissement
  autorise la vente à découvert, exactement comme en caisse.
- L'**encaissement ne change pas** : il reste un item de vente agrégé. Les
  produits sont tracés par `mouvements_stock` et par les lignes de commande.

- **Visibilité au bar** : `produits.visible_restaurant` (défaut `true`). Le
  réglage « Visible au bar » de la fiche produit est indépendant de `actif` et
  de `visible_boutique` : un produit masqué au bar reste au catalogue, dans le
  stock et vendable en caisse ou en boutique. Il n'est simplement plus proposé
  au serveur. La carte n'apparaît que si le module restaurant est actif.

L'écran **Menu** reste celui de la carte (plats) ; les produits se gèrent dans
**Produits** (catalogue, stock, seuil d'alerte), qui existait déjà.

**Visuels par URL.** La fiche produit accepte un visuel téléversé *ou* une
adresse (`photo_url` pour l'image principale, champ « ajouter par adresse »
pour la galerie). L'adresse est stockée telle quelle dans `produits.photo` /
`produit_images.chemin` :

- `Produit::urlImage()` renvoie l'URL intacte si elle commence par `http(s)://`,
  sinon l'URL du disque public — un seul point de vérité pour toutes les vues
  (liste, fiche, caisse, boutique) ;
- `ImageVariants` ne génère aucune variante pour une adresse distante (elle est
  servie telle quelle) ;
- la suppression d'un visuel ne touche au disque que s'il s'agit d'un fichier
  local ;
- un fichier téléversé reste **prioritaire** sur l'adresse saisie.

### 3.6. Encaissement

L'encaissement réutilise `Vente` (comme le pressing et le lavage) : le chiffre
d'affaires, l'historique, les tickets et les rapports existants restent
cohérents, sans second système de paiement.

- `ventes.restaurant_commande_id` (nullable) rattache la vente à la commande.
- Encaissement **total** ou **partiel** ; la commande reste `servie` jusqu'au
  paiement complet, puis passe `payee`.
- **Annulation** : les ventes validées deviennent des avoirs
  (`AvoirService`), la commande passe `annulee`. Une commande déjà payée ne
  peut plus être annulée : il faut passer par un avoir manuel.

### 3.6.1. Code de réduction et avoirs

Un client peut présenter un code promo ou un **avoir** (retour, geste
commercial) au moment de l'addition, comme au pressing.

- **À l'ouverture** (`Nouvelle commande`) : un bloc « Code de réduction ou
  avoir » vérifie le code côté serveur et affiche sous-total, remise et net.
- Le total de la commande devient le **net** (`montant_total = brut − remise`,
  comme un dépôt pressing) ; les lignes gardent leur prix plein, donc le ticket
  peut détailler « sous-total / remise / total ».
- Le rapprochement suit l'évolution de l'addition : un **pourcentage** se
  recalcule quand on ajoute ou retire un plat, un **montant fixe** reste
  acquis ; dans les deux cas le plafond et le brut servent de limite.
- Le code est **consommé** une fois : compteur `nb_utilisations`, ligne
  d'historique (`code_reduction_utilisations`), avoir lié passé en `utilise`.
- À l'encaissement, l'historique est rattaché à la **vente** ; une **annulation
  libère** le code (compteur redescend, l'avoir redevient utilisable).
- Si l'avoir couvre toute l'addition, la commande passe **payée** d'office :
  sans cela la table resterait occupée alors qu'il n'y a plus rien à encaisser
  (l'encaissement refuse un montant nul).

La vérification ne dépend pas de la feature de plan `caisse_code_promo` : le
module a sa propre route `dashboard.restaurant.commandes.code-reduction`.
Les règles de résolution sont partagées avec le pressing
(`App\Services\CodeReductionService`).

### 3.7. Ticket

Ticket PDF au format rouleau 80 mm, identique aux autres modules : en-tête de
l'établissement, numéro, table ou type de service, couverts, lignes, total,
payé / reste à payer. Quand une remise s'applique, le ticket détaille
**sous-total**, **remise** (avec le code) et **total**. Impression via
`printButton()` (iframe sur poste de travail, partage natif du PDF sur mobile).

### 3.8. Statistiques

- commandes du jour, couverts servis, ticket moyen ;
- répartition **en ligne**, sur place, à emporter, livraison : une commande
  en ligne (miroir d'une commande boutique, §3.11) a une ligne à part, même si
  son miroir est rangé en `livraison` ; les livraisons saisies à la main
  restent dans « Livraison » ;
- **plats les plus vendus** (quantités et chiffre d'affaires) ;
- recette du jour et du mois ;
- tables les plus utilisées.

### 3.9. Poste de prise de commande (sélection des articles)

Une liste déroulante ne tient pas devant une carte de 80 lignes : au service,
le serveur doit voir les plats, pas les faire défiler. L'écran **Nouvelle
commande** reprend donc le langage visuel de la caisse (catalogue POS déjà
utilisé pour la vente) :

- **Recherche instantanée** en haut (nom de plat, de produit, nom de section),
  100 % côté navigateur : aucune requête pendant le service ;
- **Onglets « Carte » / « Bar »** : la carte part en cuisine, le bar sort du
  stock ;
- **Puces de section** (Entrées, Plats, Grillades / Vins, Bières, Sodas) pour
  restreindre la grille d'un geste ;
- **Tuiles** : nom, prix, section, et pour le bar le **stock restant** ;
  une tuile en rupture est grisée, désactivée, avec l'infobulle « rupture » ;
- **Un clic = une unité** : cliquer une tuile ajoute l'article ; recliquer sur
  la même tuile **incrémente la ligne existante** au lieu de créer un doublon ;
- la tuile déjà commandée porte un **badge de quantité** (repère immédiat) ;
- à droite (en bas sur mobile) : les lignes avec `−` / `+` / corbeille, le badge
  `Bar` sur les produits, la note pour la cuisine réservée aux plats, et le
  total recalculé en direct ;
- **clavier** : la recherche est le premier champ, `Entrée` ajoute le premier
  résultat — un serveur tape « pou » puis valide ;
- **« Plat hors carte »** reste un lien discret, réservé aux admin / gérant.

Sur la **fiche commande** (ajout en cours de service), le même principe est
appliqué en plus compact : un champ de recherche, une liste de résultats
(plat ou produit, avec prix et stock), un clic ajoute la ligne.

### 3.10. Intégrations transverses

- **Tableau de bord** : widget « 🍽️ Restaurant » (commandes en cours, en
  cuisine, servies non payées, tables occupées, recette du jour) ;
- **Recherche globale** : groupe « Commandes restaurant » (numéro, table,
  client) ;
- **Fiche client** : la timeline existante n'est pas modifiée ; les commandes
  apparaissent via la vente rattachée et la recherche.
- **Espace super admin** : la fiche établissement affiche un bloc « Module
  Restaurant » (commandes, couverts, ticket moyen, recette encaissée,
  commandes en ligne / annulées + instantanés en cours, tables occupées,
  impayés) calculé hors session par `ModuleMetierStatistiqueService`.

### 3.11. Commandes en ligne (vendre les plats sur la boutique)

Un restaurant dont la **boutique en ligne est active** peut proposer ses plats
en plus de ses produits. La commande en ligne reste une `Commande` boutique
(paiement, suivi signé, e-mails, Pixel, zones de livraison) et reçoit un
**miroir** `RestaurantCommande` pour la préparation, la livraison et
l'encaissement : le restaurant traite tout dans **Commandes**, jusqu'à la
livraison.

**Côté Menu** — chaque plat porte quatre réglages :

- `prestations.visible_boutique` : « Proposer en ligne » (désactivé par défaut) ;
- `prestations.prix_boutique` : prix en ligne optionnel (repli sur `prix`) ;
- `prestations.description` : description lisible par le client (ingrédients,
  accompagnement, allergènes…), affichée sur la carte en ligne ;
- `prestations.photo` : visuel du plat — fichier téléversé (`plats/xxx.jpg` sur
  le disque public) **ou** adresse `https://…`, comme `produits.photo`
  (`Prestation::urlImage()` renvoie l'URL intacte pour une adresse distante).
  Un plat sans photo s'affiche avec un pictogramme de remplacement ; le fichier
  remplacé ou retiré est supprimé du disque.

Un bouton **« En ligne »** sur la ligne du plat bascule la visibilité sans
ouvrir de formulaire ; la modale « Nouveau plat » et le formulaire d'édition
portent la description, la photo (fichier ou adresse, case « Retirer la photo
actuelle ») et le prix en ligne. La vignette du plat apparaît dans la liste du
menu. La page Menu rappelle l'état de la boutique (active ou non, droit
d'accès).

**Côté boutique publique**

- la page d'accueil affiche une section **« Notre carte »** avec les plats
  publiés, groupés par section de la carte, en plus de la grille de produits :
  chaque carte porte le visuel (vignette `ImageVariants`, ou pictogramme),
  le nom, la description et le prix ;
- catalogue des plats : `prestations` des sections
  `categories_prestations.module_metier = 'restaurant'`, `actif = true` et
  `visible_boutique = true` ;
- un plat n'a **pas de stock** : la ligne du panier porte un `type`
  (`produit` ou `plat`) en plus de son `id` ;
- la recherche filtre produits **et** plats ; un filtre de catégorie produits
  masque la carte ;
- le prix est **relu en base** (`prix_boutique` si défini, sinon `prix`) — un
  prix posté par le navigateur est ignoré ;
- un établissement sans module restaurant (ou sans plat publié) garde la
  boutique exactement comme avant.

**Côté restaurant** — à la validation du panier, dès que l'établissement a le
module `restaurant` actif, un miroir est créé dans `restaurant_commandes` :

- `commande_id` (lien unique vers la commande boutique), `type_service =
  livraison`, `statut = en_cours`, `statut_paiement` = `impaye` (ou `paye` si le
  paiement en ligne a déjà été encaissé) ;
- une ligne par article : plat `en_attente` (part en cuisine), produit `servi`
  (le bar ne prépare rien) ;
- une ligne « Frais de livraison » (`servi`) si la boutique facture la
  livraison : le total restaurant est donc **égal au total payé par le client** ;
- **aucune sortie de stock côté restaurant** : le stock d'un produit est réservé
  par la boutique (`CommandeService::reserverStock`) à l'acceptation ;
- les lignes d'une commande en ligne ne sont pas modifiables (ni ajout ni
  retrait) : le client a commandé une liste précise.

La fiche commande restaurant affiche un badge **« En ligne »**, le numéro
boutique (`CMD-…`), le client, le téléphone, l'adresse, la date et le créneau,
les notes, et un **fil d'étapes** qui pilote le statut de la commande boutique
(visible par le client sur son lien de suivi). Tant que la commande est au
statut **Nouvelle**, seule l'action **« Accepter la commande »** est proposée :
« Envoyer en cuisine » et « Commande prête » n'apparaissent qu'après
l'acceptation (et « Commande prête » seulement une fois les plats sortis de
« en attente »), pour éviter toute confusion sur l'action à mener :

| Étape restaurant | Effet boutique |
|---|---|
| Accepter la commande | `nouvelle → acceptee` + réservation du stock des produits |
| Envoyer en cuisine | `acceptee → en_preparation` (accepte d'abord si besoin) |
| Commande prête (ou toutes les lignes prêtes) | statut restaurant `servie` |
| Expédier en livraison | `en_preparation → en_livraison` |
| Marquer livrée | `en_livraison → livree` ; si la commande était payée, statut restaurant `payee` |

**Paiement**

- **À la livraison** : l'encaissement reste celui du module (`encaisser()` crée
  la `Vente`, reliée par `ventes.restaurant_commande_id`) ; la commande boutique
  est marquée payée (`payee = true`, `payee_at`, `vente_id`).
- **En ligne (GeniusPay)** : `CommandeService::encaisser` crée la vente, renseigne
  `ventes.restaurant_commande_id` et solde la commande restaurant **sans**
  seconde vente (`montant_paye = montant_total`, `statut_paiement = paye`). La
  recette du jour n'est donc comptée qu'une fois. La commande reste `en_cours`
  pour que la cuisine continue de la voir.

**Annulation**

- Côté restaurant : la commande boutique est annulée
  (`CommandeService::annuler`), le stock réservé est libéré, le miroir passe
  `annulee` sans second mouvement de stock. Une commande déjà entièrement payée
  garde la règle existante (avoir obligatoire).
- Côté client (lien signé) : l'annulation de la commande boutique annule le
  miroir.

**Non-régression** : les commandes boutique sans miroir (autres types
d'établissement, restaurants sans module métier) suivent le flux d'avant, sans
changement.

**Alerte sonore** : une commande en ligne déclenche le son
`sounds/nouvelle-commande.wav` dans les onglets ouverts de l'établissement
(relais du push par le service worker + polling du compteur, voir
`docs/module-boutique-en-ligne.md` §9.4).

**Badge compteur dans la sidebar** : l'entrée **Commandes** du module porte un
badge rouge (`data-sidebar-badge-commandes`) égal au nombre de commandes en
ligne **reçues à accepter** — miroirs `restaurant_commandes` reliés à une
commande boutique encore au statut `nouvelle` (`RestaurantEnLigneService::nombreAValider()`,
cache 1 min `sidebar_restaurant_commandes_{institut}` purgé par `purgerCaches()`
à chaque étape du pont). Il reste masqué quand le compte est nul. Le badge est
rendu par la sidebar à l'ouverture de la page, puis **réactualisé en direct**
par le polling 15 s de `partials/sound-commande.blade.php` : la réponse de
`dashboard.boutique.commandes.count-nouvelles` contient un champ `restaurant`
(chiffre, ou `null` hors module restaurant). Les commandes boutique sans miroir
(antérieures au module, ou saisies hors boutique) ne sont pas comptées : elles
n'apparaissent pas dans la liste du restaurant. Affichage plafonné à `99+`.

### 3.12. Fiche de menu publique et QR code

La carte d'un restaurant doit pouvoir s'ouvrir sur le téléphone d'un client
sans compte, sans application, et sans que la boutique en ligne soit active.
La **fiche de menu** est une page publique en lecture seule ; le **QR code**
est le même sésame que celui de la vitrine, appliqué à la carte.

**Page publique** — `GET /menu/{slug}` (`route('public.menu', $slug)`).

- **Conditions d'accès** : établissement `actif` et module `restaurant`
  actif ; partout ailleurs la route répond **404** comme les autres routes du
  module. Aucune authentification, aucun lien signé : l'adresse ne contient
  que le slug public de l'établissement.
- **Contenu** : en-tête aux couleurs de l'établissement (logo, nom, ville,
  bouton d'appel si un téléphone est renseigné), ancres de section, puis les
  sections de la carte dans l'ordre (`categories_prestations.ordre` puis
  `nom`) et leurs **plats actifs** triés par nom : photo (vignette
  `ImageVariants`, ou rien), nom, description, temps de préparation, **prix
  de la carte** (`prestations.prix`).
- **Même cadrage que l'écran Menu** : seules les sections marquées
  `module_metier = 'restaurant'` sont publiées ; tant qu'aucune section n'est
  marquée, la carte n'est pas cadrée et **tout le catalogue** est publié
  (même repli de compatibilité). Une section sans plat actif est masquée ; un
  plat désactivé n'apparaît jamais. Carte vide → message « La carte est en
  cours de préparation. » (200).
- **Commande en ligne** : le bouton **« Commander en ligne »** (vers
  `/shop/{slug}`) n'apparaît que si l'établissement a l'**option boutique en
  ligne active** (`Institut::hasBoutiqueOption()` : option payée et non
  expirée), que la boutique est réellement ouverte
  (`Institut::boutiqueAccessible()`, la règle de `shop.*`) **et** qu'au moins
  un plat publié est marqué « En ligne » (`visible_boutique`). Un compte en
  essai gratuit (boutique ouverte, option non souscrite) ou une option expirée
  n'affichent donc pas le bouton : la fiche reste une carte à consulter.
- **Impression** : une feuille de style `@media print` masque les ancres et
  le bouton de commande — la fiche s'imprime proprement depuis le navigateur.
- **SEO / partage** : page indexable (`canonical`, `description`, Open Graph
  + Twitter Card avec le logo de l'établissement via `SeoHelper`).

**QR code** — même générateur que le QR de vitrine (`api.qrserver.com`,
`size=160x160&margin=0`, image blanche de 120 px) :

- **Écran Menu** (`dashboard.restaurant.menu`) : carte **« Fiche de menu »**
  en bas de page — lien public cliquable, bouton **« Ouvrir la fiche »**,
  bouton **« Copier le lien »** (presse-papiers), bouton **« Télécharger »**
  et QR code légendé « Scannez pour ouvrir la carte » ;
- **Fiche établissement** (`dashboard.mes-instituts.show`, carte
  « Page publique ») : bloc **« Fiche de menu »** avec le lien, le QR et
  **« Télécharger PNG »**, réservé aux établissements dont le module
  restaurant est actif — indépendant de l'état de la vitrine.

**Téléchargement PNG** — comme pour le QR de la vitrine
(`dashboard.mes-instituts.index`), le bouton pointe sur la version
**600 × 600** du générateur (`bgcolor=ffffff&color=1a1a1a&margin=20`), prête
à imprimer, avec le nom de fichier `qr-menu-{slug}.png`. Le générateur étant
externe (CORS autorisé), l'attribut `download` seul est ignoré par les
navigateurs sur une URL cross-origin : `partials/telecharger-qr.blade.php`
définit `window.maelyaTelechargerQr()` qui récupère l'image en `Blob` puis
déclenche un vrai téléchargement nommé (repli : ouverture de l'image dans un
nouvel onglet si la requête échoue).

Seule l'adresse publique du menu est encodée dans le QR code : aucune donnée
de client, aucun jeton.

**Non-régression** : les établissements sans module restaurant n'ont ni page
(`/menu/{slug}` → 404) ni bloc QR ; la boutique, la vitrine et le QR de
vitrine restent inchangés.

### 3.13. Menu du jour

Un restaurant veut mettre en avant quelques plats du jour : sur la fiche de
menu publique, ils doivent apparaître **en tête**, avant le reste de la carte.

**Donnée** — `prestations.menu_du_jour` (booléen, défaut `false`, migration
idempotente). La colonne est portée par le catalogue partagé des prestations,
comme `visible_boutique` et `photo` : les autres modules l'ignorent.

**Écran Menu**

- **bouton étoile** sur la ligne de chaque plat (comme la bascule « En
  vedette » des produits) : plein et ambre quand le plat est au menu du jour,
  gris sinon ; bascule `PATCH dashboard.restaurant.menu.plats.menu-du-jour`
  (`RestaurantMenuController::toggleMenuDuJour`). L'appel se fait **en AJAX**
  (JSON : `{ ok, menu_du_jour, message }`) : l'étoile, le badge et les
  libellés d'accessibilité se mettent à jour **sans recharger l'écran**
  (composant Alpine `platLigneMenu`, état initial dans `data-url-jour` /
  `data-jour`, erreur affichée en ligne le cas échéant). Un appel non JSON
  (formulaire, tests) retombe sur un retour arrière avec message flash ;
- le bouton **activer / désactiver** (⏸ / ▶) suit le même chemin **AJAX** :
  `PATCH dashboard.restaurant.menu.plats.toggle` en JSON
  (`{ ok, actif, message }`), `data-url-actif` / `data-actif` sur la même
  ligne ; l'emoji, le libellé et le style du nom (barré quand le plat est
  désactivé) basculent sans rechargement (`togglePlat` garde le retour arrière
  pour les appels classiques) ;
- un plat marqué porte un **badge « ★ Menu du jour »** à côté de son nom ;
- case à cocher **« Menu du jour »** dans la modale « Nouveau plat » et dans
  le formulaire d'édition (comme « Proposer en ligne ») ; `storePlat` et
  `updatePlat` enregistrent le champ.

**Fiche de menu publique** (`/menu/{slug}`)

- un bloc **« ★ Menu du jour »** (encadré ambre) est rendu **en tête**, avant
  les sections : il liste les plats actifs marqués `menu_du_jour = true`, de
  toutes les sections (ordre des sections puis nom du plat) ; sous le nom de
  chaque plat du jour figure **le nom de sa section en tout petit**
  (`text-[10px]`, ambre, majuscules espacées) — hors bloc du jour, le titre de
  section suffit et ce rappel n'est pas affiché ;
- les **autres plats** suivent, par section dans l'ordre habituel : les plats
  déjà affichés dans « Menu du jour » sont **retirés de leur section** (pas de
  doublon) ; une section devenue vide est masquée ;
- si aucun plat n'est marqué, la fiche est **strictement identique** à avant ;
- ancres : une puce **« Menu du jour »** précède les sections quand le bloc
  existe ; l'impression (`@media print`) masque les ancres comme d'habitude ;
- un plat **désactivé** n'apparaît pas au menu du jour, même marqué.

**Non-régression** : la boutique en ligne (« Notre carte »), la prise de
commande et le reste du module ne changent pas ; les plats sans le nouveau
champ restent `false` par défaut.

---

## 4. Ce que le module n'apporte pas (volontairement)

| Absent | Raison |
|---|---|
| Plan de salle graphique (glisser-déposer) | la grille par zone suffit à un service ; un éditeur visuel est un chantier à part |
| Impression automatique en cuisine | dépend d'une imprimante thermique réseau ; l'écran Cuisine le remplace |
| Gestion des recettes et du coût matière | la vente de produits avec stock est là (§3.5) ; la fiche technique d'un plat (ingrédients, coût matière) est un chantier à part |
| QR code de table | le parcours en ligne (§3.11) couvre la vente à livrer ; commander à table sans serveur est une autre fonctionnalité |
| Pourboire par serveur | le pourboire est déjà encaissé par la caisse |

---

## 5. Non-régression : ce qui est touché dans l'existant

1. **`ventes`** : une seule colonne nullable ajoutée, `restaurant_commande_id`,
   avec index et `nullOnDelete`. Aucune colonne existante modifiée.
2. **`etablissement_types`** : la colonne `module_metier` (déjà présente) reçoit
   `restaurant` pour les types dont le code correspond. Les autres types ne
   sont pas touchés.
3. **Routes** : uniquement des ajouts, dans un groupe protégé par
   `module:restaurant`.
4. **Menu** : la section module est pilotée par `config/modules-metier.php` ;
   un type sans module garde exactement le menu actuel.
5. **Dashboard** : le widget n'est calculé que si `aModule('restaurant')` **et**
   `Schema::hasTable('restaurant_commandes')`.
6. **`restaurant_commande_lignes`** : une seule colonne nullable ajoutée,
   `produit_id` (index, `nullOnDelete`). Les lignes existantes restent des
   plats : `produit_id` NULL.
7. **`produits` / `mouvements_stock`** : aucune modification de schéma. Toute
   sortie et toute entrée de stock passent par `StockService`, déjà utilisé par
   la caisse, la boutique et les factures : les règles (verrou, refus si
   insuffisant, traçabilité avant/après) sont identiques.
8. **`prestations`** : deux colonnes nullables ajoutées, `visible_boutique`
   (défaut `false`) et `prix_boutique`. Un plat existant reste donc non publié
   tant que l'utilisateur ne l'a pas coché ; les modules pressing / lavage /
   salon ignorent ces colonnes.
9. **`commande_items`** : une colonne nullable ajoutée, `prestation_id` (index,
   `nullOnDelete`). Un article sans `prestation_id` reste un produit : le
   tunnel d'avant est inchangé.
10. **`restaurant_commandes`** : une colonne nullable ajoutée, `commande_id`
    (unique, `nullOnDelete`). Les commandes existantes ont `commande_id` NULL :
    elles se comportent exactement comme avant.
11. **`BoutiqueController` / `CommandeService`** : le comportement ne diffère
    que lorsqu'une `Commande` est reliée à une commande restaurant (miroir
    existant) ; sinon, rien ne change.

---

## 6. Modèle de données

### 6.0. `categories_prestations.module_metier`

| Colonne | Type | Description |
|---|---|---|
| `module_metier` | string(30) nullable | module auquel la section appartient (`restaurant`, `pressing`, `lavage_auto`…) |

Nullable : une section « générique » (utilisée par la caisse) reste valable.
Index sur la colonne. Le **repli** est la clé de la non-régression : tant
qu'aucune section n'est marquée pour un module, la commande continue de
proposer tout le catalogue.

### 6.1. `restaurant_tables`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `institut_id` | uuid | établissement |
| `nom` | string(30) | `T1`, `Terrasse 2`… |
| `zone` | string(30) | `salle`, `terrasse`, `bar`, `etage`… |
| `capacite` | integer | nombre de couverts (défaut 2) |
| `position` | integer | ordre d'affichage |
| `active` | boolean | proposée à l'ouverture d'une commande |
| `timestamps`, `softDeletes` | | |

Contraintes : unique `(institut_id, nom)`, index `(institut_id, active)`.

### 6.2. `restaurant_commandes`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `institut_id` | uuid | établissement |
| `client_id` | uuid nullable | client identifié |
| `table_id` | uuid nullable | table (sur place) |
| `user_id` | uuid | serveur / caissier ayant ouvert la commande (propriétaire pour une commande en ligne) |
| `numero` | string(30) | `R-YYMMDD-0001`, unique par établissement |
| `commande_id` | uuid nullable | commande boutique d'origine (§3.11), unique, `nullOnDelete` |
| `type_service` | string(20) | `sur_place`, `emporter`, `livraison` |
| `couverts` | integer | nombre de couverts |
| `statut` | string(20) | `en_cours`, `servie`, `payee`, `annulee` |
| `statut_paiement` | string(20) | `impaye`, `partiel`, `paye` |
| `montant_total` | integer | **net à payer** (brut − remise) |
| `montant_paye` | integer | total encaissé |
| `remise` | integer | remise accordée (code de réduction ou avoir) |
| `code_reduction_id` | uuid nullable | code utilisé (`nullOnDelete`) |
| `notes` | text nullable | instructions de service |
| `ouverte_le` | timestamp | ouverture |
| `servie_le` | timestamp nullable | passage à `servie` |
| `encaissee_le` | timestamp nullable | passage à `payee` |
| `annule_le`, `annule_par`, `motif_annulation` | | annulation |
| `timestamps`, `softDeletes` | | |

Index : `(institut_id, statut)`, `(institut_id, ouverte_le)`, `(table_id)`,
`(client_id)`, unique `(institut_id, numero)`.

`montant_brut` est calculé (somme des lignes) : il n'est pas stocké, afin
qu'aucune désynchronisation ne soit possible entre les lignes et le total.

`code_reduction_utilisations` reçoit une colonne nullable
`restaurant_commande_id` (indexée) : une commande peut exister plusieurs jours
avant son encaissement, et l'annulation doit pouvoir retrouver puis libérer le
code.

### 6.3. `restaurant_commande_lignes`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `commande_id` | uuid | commande |
| `prestation_id` | uuid nullable | plat du menu (NULL si produit) |
| `produit_id` | uuid nullable | produit du bar (NULL si plat) |
| `designation` | string(150) | libellé figé |
| `quantite` | integer | quantité |
| `prix_unitaire` | integer | prix figé |
| `sous_total` | integer | quantité × prix (recalculé au `saving`) |
| `statut` | string(20) | `en_attente`, `en_preparation`, `pret`, `servi` |
| `notes` | string(255) nullable | « sans oignon », « bien cuit » |
| `envoye_le` | timestamp nullable | envoi en cuisine |
| `timestamps` | | |

Contraintes : index `(commande_id, statut)`, index `produit_id`. Une ligne est
**soit** un plat (`prestation_id`), **soit** un produit (`produit_id`), **soit**
une désignation libre (les deux NULL, réservé aux admin / gérant). Une ligne
produit est créée directement `servi` : elle n'a rien à faire en cuisine.

### 6.4. `restaurant_commande_statuts`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `commande_id` | uuid | commande |
| `statut` | string(20) | statut atteint |
| `user_id` | uuid nullable | auteur |
| `commentaire` | text nullable | motif (annulation notamment) |
| `timestamps` | | |

### 6.4.1. Piège Eloquent : la relation `table`

`table` est le nom de la propriété protégée d'Eloquent (`$table`, qui contient
`restaurant_commandes`). Une relation nommée `table()` est donc **masquée** dès
qu'on l'appelle depuis l'intérieur du modèle : `$this->table` renvoie la chaîne
« restaurant_commandes », pas la table de salle. La relation s'appelle
`tableSalle()` ; le nom affiché reste « Table » partout dans l'interface.

### 6.5. `ventes.restaurant_commande_id`

Colonne nullable, indexée, `nullOnDelete` : la vente survit à la suppression de
la commande, comme pour le pressing et le lavage.

### 6.6. Colonnes des commandes en ligne

| Table | Colonne | Type | Description |
|---|---|---|---|
| `prestations` | `visible_boutique` | boolean nullable | plat publié sur la boutique (défaut faux) |
| `prestations` | `prix_boutique` | integer nullable | prix en ligne ; NULL → `prix` |
| `prestations` | `photo` | string nullable | visuel du plat : chemin disque public ou URL `https://…` |
| `commande_items` | `prestation_id` | uuid nullable | plat commandé en ligne (`nullOnDelete`), exclusif avec `produit_id` |
| `restaurant_commandes` | `commande_id` | uuid nullable | commande boutique d'origine (unique, `nullOnDelete`) |

`Prestation::prixBoutique()` renvoie `prix_boutique ?: prix` : un seul point de
vérité pour la boutique et pour les tests.

---

## 7. Flux techniques

### 7.1. Ouvrir une commande

1. Validation : type de service, table (si sur place), au moins une ligne.
2. `RestaurantService::ouvrirCommande()` dans une transaction :
   - contrôle que la table appartient à l'établissement, est active et **libre**
     (aucune commande `en_cours` ou `servie` non payée) ;
   - génération du numéro `R-YYMMDD-0001` (verrou de lecture) ;
   - création de la commande et de ses lignes ;
   - prix relus **en base** (le prix du formulaire n'est jamais retenu, sauf
     ajustement explicite d'un admin / gérant) ;
   - recalcul du total ;
   - écrire la première ligne d'historique.
3. Si un `code_reduction` est fourni : résolution
   (`CodeReductionService::resoudre()`), remise calculée sur le brut, code et
   remise enregistrés, utilisation tracée (`enregistrerUtilisation()`). Un code
   invalide annule toute l'opération (aucune commande créée).
4. Si une table est utilisée, elle devient **occupée** (déduit, pas stocké).

### 7.1.1. Remise et évolution de l'addition

`ajouterLigne()` et `supprimerLigne()` appellent `rafraichirRemise()` avant le
recalcul du total : la remise suit les lignes (pourcentage) ou reste figée
(montant fixe), la ligne d'historique est mise à jour, et
`cloturerSiSoldee()` ferme la commande si l'addition tombe à zéro.

### 7.1.2. Reprise de la saisie après une erreur

La composition vit dans le navigateur (Alpine) : un simple `back()` aurait
laissé un formulaire vide et obligé le serveur à tout retaper (cas typique :
table oubliée). `create()` relaie donc à la vue :

| Variable | Contenu |
|---|---|
| `lignesOld` | `old('lignes')` — identifiants, quantités, notes |
| `typeServiceOld` | type de service choisi |
| `tablePreselectionnee` | `old('table_id', ?table_id)` |
| `clientOld` | client résolu en base (id, nom, téléphone) |
| `codeInitial` | code de réduction revérifié, avec type / valeur / plafond |

Côté navigateur, `restaurerLignes()` reconstruit les lignes en relisant **prix
et libellés dans le catalogue transmis** (jamais depuis le formulaire), et
`restaurantClientPicker(clientOld)` réaffiche le client sélectionné. Un code
devenu invalide entre-temps est ignoré : il est simplement à ressaisir.

Le message d'erreur est affiché en haut **et** sous le champ concerné
(`@error('table_id')`).

### 7.1.3. Contrôle de la table côté navigateur

Oublier la table est l'erreur la plus fréquente au service. Un aller-retour
serveur (POST + redirection + re-rendu de la page, ~35 requêtes) donnait
l'impression que le bouton ne répondait pas, surtout sur mobile.

`soumettre()` tranche donc dans le navigateur : si le service est « sur place »
sans table choisie, le message s'affiche immédiatement sous le bloc des tables
(et le bloc est cadré en rouge), sans aucune requête. Dès qu'une table est
touchée ou que le type de service change, le message disparaît. Le serveur
continue de valider (`@error('table_id')` couvre les cas qu'il est seul à
connaître : table occupée, table supprimée entre-temps).

Deux pièges traités :

- le script global `app.js` désactive le bouton et lance la barre de
  progression sur `submit` ; il ignore désormais les envois annulés
  (`event.defaultPrevented`), sinon un formulaire bloqué côté navigateur
  restait avec un bouton mort et une barre qui tournait dans le vide ;
- pendant un vrai envoi, le bouton passe en « Ouverture… » avec un spinner,
  pour que l'attente réseau soit lisible.

### 7.2. Ajouter une ligne à une commande ouverte

Possible tant que la commande est `en_cours` ou `servie` et non payée. La ligne
naît `en_attente` : elle apparaît dans le bouton « Envoyer en cuisine ».

### 7.2.1. Ajouter un produit (bar) et sortir le stock

`POST dashboard.restaurant.commandes.ligne.store` accepte un troisième mode :
`produit_id` + `quantite`. Il est traité comme un plat pour le prix (relu en
base), mais différemment pour le reste :

1. le produit est chargé dans l'établissement (`withoutGlobalScopes` + filtre
   `institut_id`) ; un identifiant d'un autre établissement est refusé ;
2. prix retenu : `prix_promo ?: prix_vente` ;
3. `StockService::sortir()` est appelé **dans la transaction** de création de
   la ligne, avec le motif `commande_restaurant` et la note
   `Commande R-YYMMDD-0001`. Un stock insuffisant lève
   `StockInsuffisantException`, convertie en message lisible (« Stock
   insuffisant pour Beaujolais (disponible : 0, demandé : 1). ») : la ligne
   n'est pas créée ;
4. la ligne est créée avec `statut = 'servi'` — elle n'apparaît donc jamais
   dans « Envoyer en cuisine » ni sur l'écran Cuisine, et ne bloque pas
   `lignesPretes()`.

En cas d'échec du stock, rien n'est écrit : la transaction est annulée.

**Retour en stock.** `supprimerLigne()` et `annuler()` rendent les quantités
des lignes produits (`StockService::entrer()`, type `annulation_vente`, note
`Retrait ligne commande …` / `Annulation commande …`). L'annulation d'une
commande déjà payée reste impossible (avoir obligatoire), donc aucun produit
n'est rendu en stock après encaissement complet.

### 7.2.2. Cadrage du catalogue proposé

`RestaurantCommandeController::menu()` ne renvoie que les prestations des
sections marquées `module_metier = restaurant`. Si l'établissement n'a encore
marqué aucune section, la requête est celle d'avant (tout le catalogue actif) :
c'est ce repli qui garantit qu'aucune commande ne devient impossible après la
mise à jour.

Le **rattachement** se fait depuis l'écran Menu : un sélecteur liste les
sections non marquées de l'établissement et les rattache au module en un clic.
Une section déjà utilisée par la caisse n'est pas dupliquée.

### 7.2.3. Sélecteur d'articles (client)

Le sélecteur est **entièrement côté navigateur** (Alpine) : le serveur envoie
une fois pour toutes la carte et le bar (`@js()`), puis la recherche, les
onglets, les puces de section et les compteurs de quantité travaillent en
mémoire. Aucune route supplémentaire, aucun aller-retour réseau.

Les champs réellement soumis restent ceux du formulaire classique
(`lignes[i][prestation_id]`, `lignes[i][produit_id]`, `lignes[i][quantite]`,
`lignes[i][notes]`) : le contrat HTTP et la validation serveur sont inchangés,
donc les tests de commande existants restent valables.

### 7.3. Envoi en cuisine

`envoyerEnCuisine()` passe toutes les lignes `en_attente` en `en_preparation`
et renseigne `envoye_le`. Si la commande était `servie` (ajout après service),
elle repasse `en_cours`.

### 7.4. Statut d'une ligne

`changerStatutLigne()` n'autorise que `en_preparation → pret` et
`pret → en_preparation` (retour arrière). Quand toutes les lignes sont `pret`
ou `servi`, la commande passe automatiquement `servie` et `servie_le` est
horodaté.

### 7.3.1. Envoi en cuisine, plat par plat

Le serveur n'envoie pas nécessairement toute la commande d'un coup : les
entrées peuvent partir pendant que le client choisit son dessert.

- **Bouton global « Envoyer en cuisine (n) »** dans l'en-tête : il n'apparaît
  que s'il reste au moins une ligne `en_attente`, et indique combien. Quand
  tout est parti, le bouton disparaît.
- **Bouton sur chaque ligne `en_attente`** (« Envoyer en cuisine ») :
  `POST dashboard.restaurant.commandes.lignes/{ligne}/envoyer-cuisine`
  (`commandes.ligne.cuisine`) envoie ce plat seul.

Les deux chemins passent par le service (`envoyerEnCuisine()` en lot,
`envoyerLigneEnCuisine()` à l'unité), qui horodate `envoye_le`, purge le cache
du ticket et remet une commande `servie` en `en_cours` si un plat arrive
après coup.

### 7.4.1. Ajout d'un plat à une commande existante

`POST dashboard.restaurant.commandes.ligne.store` accepte **deux modes** :

| Mode | Champs | Qui |
|---|---|---|
| Plat du menu | `prestation_id` + `quantite` + `notes` | tous |
| **Plat hors carte** | `designation` + `prix_unitaire` + `quantite` | admin / gérant |

La ligne ajoutée naît `en_attente` : elle doit être renvoyée en cuisine. Une
commande déjà `servie` repasse `en_cours`. Le prix d'un plat du menu est relu
en base (saisie falsifiée ignorée) ; pour un plat hors carte, le prix saisi
fait foi, mais uniquement pour un admin / gérant.

Après l'ajout, la redirection pointe sur `#articles` : l'utilisateur voit
immédiatement la ligne ajoutée et le nouveau total. Toute erreur
(`InvalidArgumentException` ou exception inattendue, journalisée) s'affiche
**dans le bloc d'ajout**, avec les valeurs saisies conservées — un échec ne
doit jamais être silencieux.

### 7.5. Encaissement

`encaisser()` crée une `Vente` (`mode_paiement`, `total`, `montant_paye`,
`restaurant_commande_id`) et une `VenteItem` de type `libre`, puis met à jour
`montant_paye` et `statut_paiement`. À `paye`, la commande passe `payee` et
`encaissee_le` est renseigné. La table redevient libre.

**Aucun mouvement de stock ici** : les produits ont déjà été sortis à l'ajout
de la ligne (§7.2.1). Encaisser une seconde fois ne doit pas décrémenter deux
fois le même stock.

### 7.6. Annulation

`annuler()` refuse une commande déjà payée ou déjà annulée. Les ventes
validées deviennent des avoirs (`AvoirService`), la commande passe `annulee`
avec horodatage, auteur et motif. La table est libérée.

Pour une commande **en ligne** (`commande_id` non nul) : le stock est géré par
la boutique, donc `annuler()` ne remet **pas** les produits en stock une
seconde fois ; il appelle `CommandeService::annuler()` (qui libère le stock
réservé) puis annule le miroir.

### 7.7. Commandes en ligne : pont boutique ↔ restaurant

Service dédié `App\Services\RestaurantEnLigneService` :

| Méthode | Rôle |
|---|---|
| `creerDepuisCommande(Commande)` | crée le miroir `RestaurantCommande` + lignes (+ frais de livraison). Ne fait rien si le module restaurant n'est pas actif ou si un miroir existe déjà |
| `accepter(RestaurantCommande)` | `nouvelle → acceptee` + `reserverStock()` |
| `demarrerPreparation(RestaurantCommande)` | accepte si besoin puis `acceptee → en_preparation` |
| `expedier(RestaurantCommande)` | `en_preparation → en_livraison` |
| `livrer(RestaurantCommande)` | `en_livraison → livree` ; passe le miroir `servie` puis `payee` s'il était déjà soldé |
| `annuler(RestaurantCommande, motif)` | annule la commande boutique |
| `annulerMiroir(Commande)` | annule le miroir quand le client annule sa commande |
| `solderEnLigne(Commande, Vente)` | paiement en ligne : solde le miroir sans nouvelle vente |
| `solderEnRestaurant(RestaurantCommande, Vente)` | encaissement restaurant : marque la commande boutique payée |

Points d'appel :

- `BoutiqueController::commander()` → `creerDepuisCommande()` juste après la
  création des `CommandeItem` ;
- `RestaurantService::envoyerEnCuisine()` / `envoyerLigneEnCuisine()` →
  `demarrerPreparation()` quand `commande_id` est renseigné ;
- `RestaurantService::encaisser()` → `solderEnRestaurant()` ;
- `CommandeService::encaisser()` → renseigne `ventes.restaurant_commande_id` et
  appelle `solderEnLigne()` ;
- `CommandeService::annuler()` → `annulerMiroir()` ;
- `RestaurantService::annuler()` → `annuler()` du pont (et pas de remise en
  stock locale).

Le pont est idempotent : chaque avancée compare le statut courant au statut
cible et ne fait rien s'il est déjà atteint (ou terminal : `annulee`,
`refusee`, `livree`).

---

## 8. Procédure technique d'implémentation

### Étape 1 — Registre du module

`config/modules-metier.php`, entrée `restaurant` : libellé, emoji (`🍽️`),
`route_prefix`, `categorie_prestation` (`Restaurant`), `tables`
(`restaurant_commandes`, `restaurant_tables`) et `menu` (5 entrées :
Commandes, Salle, Cuisine, Menu, Statistiques).

### Étape 2 — Migration

`create_restaurant_tables` (idempotente) :

1. rattachement des types existants (`restaurant`, `resto`, `restauration`,
   `restaurant_bar`, `maquis`, `fast_food`, `snack`, `pizzeria`) au module ;
2. `restaurant_tables`, `restaurant_commandes`,
   `restaurant_commande_lignes`, `restaurant_commande_statuts` ;
3. `ventes.restaurant_commande_id` (nullable, index, `nullOnDelete`).

Chaque `Schema::create` est gardé par `hasTable`, la colonne par `hasColumn`.

### Étape 3 — Modèles

`RestaurantTable`, `RestaurantCommande`, `RestaurantCommandeLigne`,
`RestaurantCommandeStatut`, tous avec `BelongsToInstitut` (multi-tenant) et
`HasUuids`. `RestaurantCommande` porte les constantes de statuts, les
transitions autorisées, les scopes (`enCours`, `servies`, `payees`, `duJour`,
`impayees`) et les accessors d'affichage. `RestaurantCommandeLigne` recalcule
`sous_total` au `saving`.

### Étape 4 — Service

`RestaurantService` : `ouvrirCommande`, `ajouterLigne`, `supprimerLigne`,
`envoyerEnCuisine`, `changerStatutLigne`, `marquerServie`, `encaisser`,
`annuler`, `resoudreClient`, `genererNumero`, `purgerCaches`.

### Étape 4 bis — Couche bar : produits et stock

1. Migration `add_produit_to_restaurant_commande_lignes` (idempotente) :
   `produit_id` nullable + index + clé étrangère `nullOnDelete`.
2. `RestaurantCommandeLigne` : `produit_id` dans `$fillable`, relation
   `produit()`, accessor `est_produit`.
3. `RestaurantService::creerLigne()` : branche produit (prix en base, statut
   `servi`, `StockService::sortir()` dans la transaction).
4. `supprimerLigne()` / `annuler()` : retour en stock via `StockService`.
5. `RestaurantCommandeController` : `menu()` renvoie aussi les produits vendables
   (id, nom, prix, section = catégorie produit, stock), validation
   `produit_id` en plus de `prestation_id`.
6. Vues `create` et `show` : le sélecteur propose deux groupes (`carte`, `bar`),
   avec le stock restant ; les produits à 0 sont désactivés.
7. Aucune route nouvelle : la couche réutilise `commandes.ligne.store`.

### Étape 5 — Services PDF et recherche

`RestaurantTicketPdfService` (rouleau 80 mm, cache disque invalidé à chaque
changement) ; groupe « Commandes restaurant » dans `SearchController`.

### Étape 6 — Contrôleurs et routes

Groupe `dashboard.restaurant.*` protégé par `module:restaurant`.

| Méthode | URI | Nom | Rôles |
|---|---|---|---|
| GET | `commandes` | `commandes.index` | tous |
| GET | `commandes/creer` | `commandes.create` | tous |
| POST | `commandes` | `commandes.store` | tous |
| GET | `commandes/{commande}` | `commandes.show` | tous |
| POST | `commandes/{commande}/lignes/{ligne}/envoyer-cuisine` | `commandes.ligne.cuisine` | tous |
| POST | `commandes/{commande}/ligne` | `commandes.ligne.store` | tous |
| DELETE | `commandes/{commande}/lignes/{ligne}` | `commandes.ligne.destroy` | admin, gérant |
| POST | `commandes/{commande}/envoyer-cuisine` | `commandes.cuisine` | tous |
| POST | `commandes/{commande}/servie` | `commandes.servie` | tous |
| POST | `commandes/{commande}/paiement` | `commandes.paiement` | tous |
| POST | `commandes/{commande}/annuler` | `commandes.annuler` | admin, gérant |
| GET | `commandes/{commande}/ticket` | `commandes.ticket` | tous |
| GET | `salle` | `salle` | tous |
| POST/PUT/PATCH/DELETE | `tables…` | `tables.*` | admin, gérant |
| GET | `cuisine` | `cuisine` | tous |
| PATCH | `cuisine/lignes/{ligne}` | `cuisine.ligne` | tous |
| GET | `menu` | `menu` | tous |
| POST/PUT/PATCH/DELETE | `menu/plats…` | `menu.plats.*` | admin, gérant |
| POST/PUT/PATCH/DELETE | `menu/sections…` | `menu.sections.*` | admin, gérant |
| GET | `statistiques` | `statistiques` | admin, gérant |
| GET | `clients/recherche` | `clients.recherche` | tous |

### Étape 6 bis — Sélecteur d'articles et cadrage de la carte

1. Migration `add_module_metier_to_categories_prestations` (idempotente) :
   colonne nullable + index.
2. `CategoriePrestation` : `module_metier` dans `$fillable`, scope `duModule()`.
3. `RestaurantMenuController` : `index()` ne liste que les sections du module,
   expose les sections à rattacher ; `storeSection()` marque `restaurant` ;
   nouvelle action `rattacherSection()`.
4. `RestaurantCommandeController::menu()` : prestations des sections du module,
   avec repli sur tout le catalogue si aucune section n'est marquée.
5. Vue `commandes/create` : grille POS (recherche, onglets, puces, tuiles)
   à gauche, lignes et total à droite ; champs soumis inchangés.
6. Vue `commandes/show` : ajout par recherche + liste de résultats (plat ou
   produit), quantité et note conservées.

### Étape 7 — Vues

`dashboard/restaurant/commandes/{index,create,show}.blade.php`, `salle`,
`cuisine`, `menu`, `statistiques`, `pdf/restaurant-ticket`. Composants Alpine
déclarés dans `@push('scripts')` (constante : pas de fonction fléchée pour
`Alpine.data`, utiliser un hook `init()`).

### Étape 8 — Intégrations

Widget du tableau de bord, entrée de menu (sidebar + barre mobile, la barre
reprend les 4 premières entrées du module), recherche globale, badges Cuisine
et Commandes (commandes en ligne à accepter) dans la sidebar.

### Étape 9 — Validation

1. `php -d memory_limit=512M artisan test tests/Feature/Restaurant`
2. `php -d memory_limit=1G vendor/bin/phpunit` (suite complète)
3. `php artisan view:cache`
4. `php artisan migrate --force` en local
5. `npm run build` **en local**, puis commit de `public/build`
6. `./vendor/bin/pint app/... tests/Feature/Restaurant`

### Étape 10 — Commandes en ligne (§3.11)

1. **Migrations** (idempotentes, colonnes nullables) :
   `prestations.visible_boutique` + `prix_boutique` + `photo`,
   `commande_items.prestation_id`, `restaurant_commandes.commande_id`
   (unique, `nullOnDelete`).
2. **Modèles** : `Prestation` (`visible_boutique`, `prix_boutique`,
   `prixBoutique()`), `CommandeItem` (`prestation_id`),
   `Commande::restaurantCommande()` / `RestaurantCommande::commandeBoutique()`.
3. **Service** `RestaurantEnLigneService` (§7.7) et branchements :
   `BoutiqueController::commander()`, `CommandeService`, `RestaurantService`.
4. **Boutique publique** : `platsBoutique()` dans `BoutiqueController`,
   catalogue mixte (`$catalogue` avec `type`), validation `type` +
   `prestation_id`, section « Notre carte » dans `boutique/index.blade.php`,
   champs `type` dans `boutique/commander.blade.php`.
5. **Menu restaurant** : `toggleEnLigne` (route
   `dashboard.restaurant.menu.plats.en-ligne`), champs dans
   `storePlat` / `updatePlat`, bouton « En ligne » et champs dans la vue.
6. **Fiche commande** : encart « Livraison » + fil d'étapes
   (`commandes.en-ligne.accepter`, `…expedier`, `…livrer`), gardes
   interdisant l'ajout/retrait de lignes sur une commande en ligne,
   badge « En ligne » dans la liste.
7. **Tests** : `tests/Feature/Restaurant/RestaurantCommandeEnLigneTest.php`
   et `tests/Feature/Restaurant/RestaurantPlatVisuelTest.php`.

### Étape 11 — Fiche de menu publique et QR code (§3.12)

1. **Route publique** : `GET /menu/{slug}` (`public.menu`, `throttle:60,1`) —
   le préfixe `public.` est déjà exclu du scope multi-tenant
   (`InstitutScope::ROUTES_PUBLIQUES`).
2. **Contrôleur** `MenuPublicController::show()` : établissement `actif` +
   `aModule('restaurant')` sinon 404 ; sections du module restaurant (ou tout
   le catalogue en repli), plats `actif` seulement, sections vides masquées ;
   `commanderEnLigne` = `Institut::boutiqueAccessible()` + au moins un plat
   `visible_boutique`.
3. **`Institut::boutiqueAccessible()`** : règle d'accès boutique partagée
   (boutique active + droit du propriétaire effectif / option payée),
   utilisée par `BoutiqueController`, `RestaurantMenuController` et la fiche
   de menu.
4. **Vue** `resources/views/public/menu.blade.php` : page autonome mobile
   d'abord (couleurs de l'établissement via `boutique.partials.couleurs`),
   impression propre, SEO/OG.
5. **QR code** : carte « Fiche de menu » dans
   `dashboard/restaurant/menu.blade.php` (`$menuUrl` fourni par l'index) et
   bloc « Fiche de menu » dans la carte « Page publique » de
   `dashboard/mes-instituts/show.blade.php` (`$menuUrl` fourni par `show()`).
   Téléchargement PNG 600 × 600 via `partials/telecharger-qr.blade.php`
   (`window.maelyaTelechargerQr`, récupération `Blob` puis téléchargement
   nommé — l'attribut `download` seul est ignoré en cross-origin).
6. **Tests** : `tests/Feature/Restaurant/FicheMenuPubliqueTest.php`.

### Étape 12 — Menu du jour (§3.13)

1. **Migration** `add_menu_du_jour_to_prestations` : booléen
   `menu_du_jour` défaut `false` (idempotente).
2. **Modèle** `Prestation` : `menu_du_jour` dans `$fillable` et `$casts`.
3. **Contrôleur** : route `PATCH dashboard.restaurant.menu.plats.menu-du-jour`
   (`toggleMenuDuJour`), champ enregistré dans `storePlat` / `updatePlat`.
4. **Écran Menu** : bouton étoile et bouton activer/désactiver par ligne
   (bascules **AJAX** JSON, composant Alpine `platLigneMenu`), badge
   « ★ Menu du jour » piloté par l'état, cases à cocher dans la modale et le
   formulaire d'édition.
5. **Fiche publique** : `MenuPublicController` extrait les plats marqués
   (`$menuDuJour`) et les retire des sections ; la vue rend le bloc
   « Menu du jour » en tête (+ puce d'ancre). Rendu de ligne mutualisé dans
   `public/partials/plat-menu.blade.php`.
6. **Tests** : `tests/Feature/Restaurant/RestaurantMenuDuJourTest.php`.

---

## 9. Tests prévus

| Fichier | Couverture |
|---|---|
| `tests/Feature/Restaurant/RestaurantModuleTest.php` | menu absent sans module, 404 des routes, menu et écrans avec module, widget du tableau de bord, cinq entrées de menu, barre mobile (Accueil + 4 entrées), barre générique sans module, multi-établissements, tables déclarées au registre, rattachement par le super admin |
| `tests/Feature/Restaurant/RestaurantCommandeTest.php` | ouverture (numéro, calcul du total, couverts), prix relus en base (prix falsifié ignoré), table occupée refusée, table obligatoire sur place, envoi en cuisine, ligne prête → commande `servie`, **ajout d'un plat après envoi en cuisine**, **ajout d'un plat hors carte**, **refus si ni plat ni désignation**, encaissement total / partiel, dépassement refusé, annulation avec avoir, refus d'annulation si payée, droits employé, ticket PDF (`%PDF`), ajout refusé après paiement, menu dans le formulaire, recherche client |
| `tests/Feature/Restaurant/RestaurantSalleMenuTest.php` | salle par zone, unicité du nom (insensible à la casse), renommage / désactivation, suppression refusée si commande liée, occupation déduite, sections standard en un clic, CRUD plat, garde-fous de suppression (section non vide, plat commandé), plat désactivé absent du formulaire mais lisible sur la commande, droits employé |
| `tests/Feature/Restaurant/RestaurantStatistiqueRechercheTest.php` | recette / ticket moyen / plats, exclusion des annulées, statistiques réservées admin-gérant, recherche globale par numéro et par table, aucun résultat sans module |
| `tests/Feature/Dashboard/ProduitMediaEtBarTest.php` | photo principale par URL (accesseur intact), URL invalide refusée, fichier prioritaire sur l'adresse, remplacement et suppression sans toucher au disque, galerie par URL (mélange fichiers/adresses, limite de 5, adresse `javascript:` refusée), `visible_restaurant` par défaut et modifiable, produit masqué absent de la commande mais conservé au catalogue |
| `tests/Feature/Restaurant/RestaurantSelecteurTest.php` | sections marquées `restaurant` seules proposées, repli sur tout le catalogue si aucune section n'est marquée, création de section marquée, rattachement d'une catégorie existante, grille (tuiles, stock, rupture désactivée) à la place de la liste déroulante, ajout depuis la fiche par recherche, champs soumis toujours valides |
| `tests/Feature/Restaurant/RestaurantProduitTest.php` | vente d'un produit dans la commande (ligne `servi`, prix en base, prix promo), prix falsifié ignoré, sortie de stock tracée (`mouvements_stock`), refus si stock insuffisant sans créer de ligne, produit d'un autre établissement refusé, produit absent de l'écran Cuisine et du bouton d'envoi, retour en stock au retrait de la ligne et à l'annulation, produits en rupture grisés dans le formulaire |
| `tests/Feature/Restaurant/RestaurantRemiseTest.php` | code en pourcentage et avoir en montant fixe, code inconnu / épuisé refusé sans créer de commande, code réservé à un client, avoir lié passé en `utilise`, plafond au brut, répercussion sur le pourcentage quand on ajoute un plat, montant fixe inchangé, dépassement d'encaissement refusé, rattachement de l'utilisation à la vente, libération du code à l'annulation, endpoint de vérification (200 / 422), présence du champ dans le formulaire, affichage sur la fiche |
| `tests/Feature/Restaurant/RestaurantCommandeRepriseTest.php` | oublier la table conserve les plats (lignes, notes), le type de service, la table choisie, le client et le code (remise recalculée) ; code invalide non rechargé ; aucune commande créée ; contrôle de la table présent dans la page (sans aller-retour) |
| `tests/Feature/Restaurant/RestaurantPlatVisuelTest.php` | description et photo (adresse `https://…`) d'un plat visibles dans le menu et sur la carte publique ; photo téléversée sur le disque public, remplacée (ancien fichier supprimé) puis retirée ; description modifiable sans toucher à la photo ; adresse `javascript:` refusée ; plat sans photo toujours affiché |
| `tests/Feature/Restaurant/RestaurantCommandeEnLigneTest.php` | bascule « En ligne » sur un plat, prix en ligne (repli sur `prix`), plat publié visible sur la boutique, plat non publié absent, commande publique avec plat → `commande_items.prestation_id` + miroir `RestaurantCommande` (lignes, frais de livraison, total), prix falsifié ignoré, bouton d'étape (accepter, expédier, livrer), réservation du stock à l'acceptation, envoi en cuisine → boutique `en_preparation`, encaissement restaurant → vente + commande boutique payée, paiement en ligne → miroir soldé sans seconde vente, annulation restaurant / client, non-régression : établissement sans module (aucun miroir), produit seul dans un restaurant, garde de modification des lignes, badge « Commandes » de la sidebar |
| `tests/Feature/Restaurant/FicheMenuPubliqueTest.php` | fiche de menu accessible sans compte (nom, section, plat, description, prix), 404 hors module / établissement inactif / slug inconnu, sections dans l'ordre et plats inactifs ou sections vides masqués, sections d'un autre module exclues et repli sur tout le catalogue si aucune section marquée, bouton « Commander en ligne » selon l'accès boutique et les plats publiés, QR code et lien dans l'écran Menu et dans la fiche établissement (restaurant seulement) |

Total livré : **93 tests, 428 assertions** pour le module restaurant (dont 17
sur les codes de réduction et 7 sur la reprise de la saisie).

Points explicitement couverts :

- un prix falsifié côté formulaire n'a aucun effet ;
- une commande annulée ne pèse plus sur la recette (vente → avoir) ;
- une table occupée ne peut pas recevoir une seconde commande sur place ;
- une commande payée ne peut plus être annulée ;
- un établissement sans module ne voit ni menu, ni widget, ni résultat de
  recherche ;
- un produit vendu une fois ne sort qu'une fois du stock (pas de double
  décrément à l'encaissement) et revient en stock si la ligne est retirée.

---

## 10. Exploitation

### Activer le module pour un établissement

1. Se connecter en super admin → **Types d'établissements**.
2. Modifier le type « Restaurant ».
3. Choisir le module « Restaurant ».
4. Enregistrer : le menu apparaît immédiatement.

La migration rattache automatiquement les types dont le code correspond ; le
passage par l'administration reste la voie normale pour un type au libellé
inhabituel.

### Utiliser un code de réduction

**Restaurant → Commandes → Nouvelle commande** : composer l'addition, puis
saisir le code dans « Code de réduction ou avoir » et cliquer **Appliquer**.
Le code (insensible à la casse) est vérifié avant l'ouverture : inutile de
créer la commande pour découvrir qu'il est expiré. « Retirer » l'annule avant
validation.

Les codes se créent dans **Remises & Avoirs** ; l'historique d'un code affiche
la vente ou le numéro de commande concerné.

### Masquer un produit au bar

**Produits** → fiche du produit → carte **Bar / Restaurant** → basculer
**Visible au bar**. Le produit disparaît de la prise de commande au prochain
chargement ; il reste au catalogue, dans le stock et vendable en caisse.

### Délimiter la carte

1. **Menu** → bouton **« Rattacher une section »**.
2. Choisir une catégorie de prestation existante (`Entrées`, `Plats`…) : elle
   rejoint la carte du restaurant, sans duplication.
3. Tant qu'aucune section n'est rattachée, la commande propose tout le
   catalogue (comportement historique). Dès la première section rattachée, la
   carte est cadrée.

### Vendre des produits (bar)

1. **Produits** → créer le produit (prix de vente, stock initial, seuil
   d'alerte), le ranger dans une catégorie (`Vins`, `Bières`, `Sodas`…).
2. Il apparaît immédiatement dans le sélecteur de la commande, groupe **Bar**,
   avec son stock restant.
3. Une vente décrémente le stock et laisse un mouvement
   `sortie_vente` / motif `commande_restaurant` dans **Mouvements de stock**.
4. À 0, le produit est grisé : il faut réapprovisionner
   (**Produits** → entrée de stock) avant de le revendre.

### Vendre les plats en ligne

1. **Boutique en ligne** : activer la boutique (**Configuration** →
   « Boutique active ») et vérifier que l'option boutique est payée (ou que le
   plan l'inclut).
2. **Menu** : sur chaque plat à publier, cliquer **« En ligne »** (ou cocher
   « Proposer en ligne » dans le formulaire) ; renseigner un **prix en ligne**
   si le prix livré diffère du prix sur place, une **description** et une
   **photo** (fichier ou adresse `https://…`) pour la carte du client.
3. Le client voit la section **« Notre carte »** sur `/shop/{slug}` et peut
   commander.
4. La commande arrive dans **Restaurant → Commandes** avec le badge
   **« En ligne »** : suivre le fil d'étapes (Accepter → Envoyer en cuisine →
   Commande prête → Expédier en livraison → Marquer livrée), puis encaisser si
   le client n'a pas payé en ligne.
5. Le client suit l'avancement sur son lien de suivi signé (statuts boutique).

### Partager la carte par QR code

1. **Menu** : la carte **« Fiche de menu »** (bas de page) affiche le lien
   public et le QR code de la carte. **« Copier le lien »** le met dans le
   presse-papiers ; **« Ouvrir la fiche »** prévient d'un aperçu ;
   **« Télécharger »** enregistre le QR code en PNG haute résolution
   (`qr-menu-{slug}.png`, 600 × 600) pour l'impression.
2. Le client scanne le QR code (appareil photo du téléphone) : la fiche
   `/menu/{slug}` s'ouvre, avec les sections, les plats, les photos et les
   prix. Le même QR code (et son téléchargement PNG) est visible dans
   **Mes établissements → fiche de l'établissement → Page publique**.
3. Si la boutique est ouverte et qu'au moins un plat est marqué **« En
   ligne »**, un bouton **« Commander en ligne »** apparaît sur la fiche et
   mène à la boutique.
4. La fiche s'imprime telle quelle depuis le navigateur (les boutons et
   ancres sont masqués à l'impression).

### Désactiver le module

`config/modules-metier.php` → `'actif' => false`, puis vider `config:cache`.
Les données restaurant restent en base ; elles redeviennent visibles en
réactivant le module.

---

## 11. Limites et évolutions

| Évolution | Intérêt |
|---|---|
| Coût matière par plat (fiche technique) | marge réelle par plat, lien avec les stocks |
| Plan de salle graphique | affectation visuelle, fusion de tables |
| QR code de table | commande par le client, sans passer par le serveur |
| Affiche imprimable du QR code | poster A4 prêt à coller (le QR de la fiche de menu suffit aujourd'hui, §3.12) |
| Multi-services (midi / soir) | comparaison des deux services |
| Impression cuisine automatique | bon de préparation papier |
| Photos sur les tuiles de la carte | les produits en ont, les prestations non |
| Produits composés / cocktails | consommer plusieurs produits du stock pour une seule ligne (nécessite les fiches techniques) |

---

## 12. Déploiement sur l'hébergement LWS (cPanel)

Node.js n'est pas installé sur le serveur : le build Vite se fait **en local**,
`public/build` est commité.

### Commande de déploiement (une seule ligne)

```bash
cd ~/maelya && git pull origin main && php artisan migrate --force && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan queue:restart
```

| Commande | Pourquoi |
|---|---|
| `git pull origin main` | récupère le code **et** le build déjà compilé |
| `php artisan migrate --force` | crée les tables restaurant et `ventes.restaurant_commande_id` |
| `php artisan optimize:clear` | vide tous les caches (dont `etablissement_type_modules`) — indispensable : un cache de routes périmé masquerait les nouvelles routes |
| `php artisan config:cache` | recharge `config/modules-metier.php` |
| `php artisan route:cache` | enregistre `dashboard.restaurant.*` |
| `php artisan queue:restart` | redémarre les workers |

### Après le déploiement

1. Vérifier que le tableau de bord d'un restaurant affiche le widget « 🍽️
   Restaurant ».
2. Vérifier qu'un établissement d'un autre type n'affiche **aucune** section
   restaurant et que `/dashboard/restaurant/commandes` renvoie bien 404.
3. Créer une table, ouvrir une commande, l'envoyer en cuisine, marquer le plat
   prêt (la commande passe « servie »), encaisser, puis imprimer le ticket.
