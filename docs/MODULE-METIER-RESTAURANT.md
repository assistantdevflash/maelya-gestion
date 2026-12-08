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

- bouton **« Nouveau plat »** (formulaire replié au chargement) ;
- bouton **« Nouvelle section »** et gestion des sections (renommer,
  désactiver, supprimer si vide) ;
- liste groupée par section, avec **Modifier**, **Désactiver / Activer**,
  **Supprimer** ;
- un plat désactivé n'apparaît plus dans le formulaire de commande mais reste
  lisible sur les commandes passées (le libellé et le prix sont figés sur la
  ligne).

### 3.5. Encaissement

L'encaissement réutilise `Vente` (comme le pressing et le lavage) : le chiffre
d'affaires, l'historique, les tickets et les rapports existants restent
cohérents, sans second système de paiement.

- `ventes.restaurant_commande_id` (nullable) rattache la vente à la commande.
- Encaissement **total** ou **partiel** ; la commande reste `servie` jusqu'au
  paiement complet, puis passe `payee`.
- **Annulation** : les ventes validées deviennent des avoirs
  (`AvoirService`), la commande passe `annulee`. Une commande déjà payée ne
  peut plus être annulée : il faut passer par un avoir manuel.

### 3.6. Ticket

Ticket PDF au format rouleau 80 mm, identique aux autres modules : en-tête de
l'établissement, numéro, table ou type de service, couverts, lignes, total,
payé / reste à payer. Impression via `printButton()` (iframe sur poste de
travail, partage natif du PDF sur mobile).

### 3.7. Statistiques

- commandes du jour, couverts servis, ticket moyen ;
- répartition sur place / à emporter / livraison ;
- **plats les plus vendus** (quantités et chiffre d'affaires) ;
- recette du jour et du mois ;
- tables les plus utilisées.

### 3.8. Intégrations transverses

- **Tableau de bord** : widget « 🍽️ Restaurant » (commandes en cours, en
  cuisine, servies non payées, tables occupées, recette du jour) ;
- **Recherche globale** : groupe « Commandes restaurant » (numéro, table,
  client) ;
- **Fiche client** : la timeline existante n'est pas modifiée ; les commandes
  apparaissent via la vente rattachée et la recherche.

---

## 4. Ce que le module n'apporte pas (volontairement)

| Absent | Raison |
|---|---|
| Plan de salle graphique (glisser-déposer) | la grille par zone suffit à un service ; un éditeur visuel est un chantier à part |
| Impression automatique en cuisine | dépend d'une imprimante thermique réseau ; l'écran Cuisine le remplace |
| Gestion des recettes et du coût matière | relève des stocks ; première évolution naturelle |
| Commandes en ligne / QR code de table | la boutique en ligne existante couvre déjà la vente à emporter |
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

---

## 6. Modèle de données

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
| `user_id` | uuid | serveur / caissier ayant ouvert la commande |
| `numero` | string(30) | `R-YYMMDD-0001`, unique par établissement |
| `type_service` | string(20) | `sur_place`, `emporter`, `livraison` |
| `couverts` | integer | nombre de couverts |
| `statut` | string(20) | `en_cours`, `servie`, `payee`, `annulee` |
| `statut_paiement` | string(20) | `impaye`, `partiel`, `paye` |
| `montant_total` | integer | total des lignes |
| `montant_paye` | integer | total encaissé |
| `notes` | text nullable | instructions de service |
| `ouverte_le` | timestamp | ouverture |
| `servie_le` | timestamp nullable | passage à `servie` |
| `encaissee_le` | timestamp nullable | passage à `payee` |
| `annule_le`, `annule_par`, `motif_annulation` | | annulation |
| `timestamps`, `softDeletes` | | |

Index : `(institut_id, statut)`, `(institut_id, ouverte_le)`, `(table_id)`,
`(client_id)`, unique `(institut_id, numero)`.

### 6.3. `restaurant_commande_lignes`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `commande_id` | uuid | commande |
| `prestation_id` | uuid nullable | plat du menu |
| `designation` | string(150) | libellé figé |
| `quantite` | integer | quantité |
| `prix_unitaire` | integer | prix figé |
| `sous_total` | integer | quantité × prix (recalculé au `saving`) |
| `statut` | string(20) | `en_attente`, `en_preparation`, `pret`, `servi` |
| `notes` | string(255) nullable | « sans oignon », « bien cuit » |
| `envoye_le` | timestamp nullable | envoi en cuisine |
| `timestamps` | | |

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
3. Si une table est utilisée, elle devient **occupée** (déduit, pas stocké).

### 7.2. Ajouter une ligne à une commande ouverte

Possible tant que la commande est `en_cours` ou `servie` et non payée. La ligne
naît `en_attente` : elle apparaît dans le bouton « Envoyer en cuisine ».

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

### 7.6. Annulation

`annuler()` refuse une commande déjà payée ou déjà annulée. Les ventes
validées deviennent des avoirs (`AvoirService`), la commande passe `annulee`
avec horodatage, auteur et motif. La table est libérée.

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

### Étape 7 — Vues

`dashboard/restaurant/commandes/{index,create,show}.blade.php`, `salle`,
`cuisine`, `menu`, `statistiques`, `pdf/restaurant-ticket`. Composants Alpine
déclarés dans `@push('scripts')` (constante : pas de fonction fléchée pour
`Alpine.data`, utiliser un hook `init()`).

### Étape 8 — Intégrations

Widget du tableau de bord, entrée de menu (sidebar + barre mobile, la barre
reprend les 4 premières entrées du module), recherche globale, badge Cuisine
dans la sidebar.

### Étape 9 — Validation

1. `php -d memory_limit=512M artisan test tests/Feature/Restaurant`
2. `php -d memory_limit=1G vendor/bin/phpunit` (suite complète)
3. `php artisan view:cache`
4. `php artisan migrate --force` en local
5. `npm run build` **en local**, puis commit de `public/build`
6. `./vendor/bin/pint app/... tests/Feature/Restaurant`

---

## 9. Tests prévus

| Fichier | Couverture |
|---|---|
| `tests/Feature/Restaurant/RestaurantModuleTest.php` | menu absent sans module, 404 des routes, menu et écrans avec module, widget du tableau de bord, cinq entrées de menu, barre mobile (Accueil + 4 entrées), barre générique sans module, multi-établissements, tables déclarées au registre, rattachement par le super admin |
| `tests/Feature/Restaurant/RestaurantCommandeTest.php` | ouverture (numéro, calcul du total, couverts), prix relus en base (prix falsifié ignoré), table occupée refusée, table obligatoire sur place, envoi en cuisine, ligne prête → commande `servie`, **ajout d'un plat après envoi en cuisine**, **ajout d'un plat hors carte**, **refus si ni plat ni désignation**, encaissement total / partiel, dépassement refusé, annulation avec avoir, refus d'annulation si payée, droits employé, ticket PDF (`%PDF`), ajout refusé après paiement, menu dans le formulaire, recherche client |
| `tests/Feature/Restaurant/RestaurantSalleMenuTest.php` | salle par zone, unicité du nom (insensible à la casse), renommage / désactivation, suppression refusée si commande liée, occupation déduite, sections standard en un clic, CRUD plat, garde-fous de suppression (section non vide, plat commandé), plat désactivé absent du formulaire mais lisible sur la commande, droits employé |
| `tests/Feature/Restaurant/RestaurantStatistiqueRechercheTest.php` | recette / ticket moyen / plats, exclusion des annulées, statistiques réservées admin-gérant, recherche globale par numéro et par table, aucun résultat sans module |

Total livré : **48 tests, 223 assertions** (suite complète : 1179 tests).

Points explicitement couverts :

- un prix falsifié côté formulaire n'a aucun effet ;
- une commande annulée ne pèse plus sur la recette (vente → avoir) ;
- une table occupée ne peut pas recevoir une seconde commande sur place ;
- une commande payée ne peut plus être annulée ;
- un établissement sans module ne voit ni menu, ni widget, ni résultat de
  recherche.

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
| Multi-services (midi / soir) | comparaison des deux services |
| Impression cuisine automatique | bon de préparation papier |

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
