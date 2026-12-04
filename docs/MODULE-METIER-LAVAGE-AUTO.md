# Couche « modules métier » — Lavage auto

> Document de conception et de mise en œuvre.
> Créé le 04/12/2026 — préalable à l'implémentation.

---

## 1. Objectif

Le module **Lavage auto** est le deuxième module métier de Maëlya Gestion,
après **Pressing / Laverie**. Il répond aux besoins spécifiques d'une station
de lavage, tels que décrits sur la page publique du secteur :

- une caisse rapide par **formule de lavage**, en espèces, Mobile Money ou carte ;
- des **abonnements / carnets de lavages** payés d'avance, avec solde restant ;
- une **fiche véhicule** : plaque, marque, modèle, historique des passages ;
- le **suivi de la production par employé** (laveur) ;
- la **recette du jour et du mois** en temps réel.

Le module s'appuie sur la couche « modules métier » déjà en place pour le
pressing : association `type d'établissement → module`, middleware
`module:lavage_auto`, menu injecté dans la sidebar et dans la barre mobile,
aucune modification des écrans génériques.

---

## 2. Principe directeur (rappel)

Deux notions **indépendantes** :

| Notion | Question | Portée |
|---|---|---|
| `feature` (plan) | « ce client a-t-il payé cette fonctionnalité ? » | abonnement |
| `module` (type) | « ce type d'établissement a-t-il besoin de cet écran ? » | établissement |

Un lavage auto en essai gratuit doit disposer de ses écrans ; un salon de
coiffure en Premium ne doit jamais les voir. Le module est donc activé par
`etablissement_types.module_metier`, jamais par le plan.

Le registre `config/modules-metier.php` contient l'entrée `lavage_auto` :
libellé, emoji, catégorie de prestations, tables requises et menu.

---

## 3. Non-régression : règle absolue

1. **Aucune table existante n'est modifiée** en dehors de deux colonnes
   nullables ajoutées à `ventes` (`lavage_passage_id`, `lavage_abonnement_id`),
   exactement comme `ventes.pressing_depot_id`.
2. **Aucune route existante n'est renommée.** Les routes du module vivent sous
   le préfixe `/dashboard/lavage` et le nom `dashboard.lavage.*`.
3. **Le module est résolu par type** : `Institut::moduleMetier()`. Si les
   tables du module n'existent pas (code déployé avant migration), le module
   est considéré indisponible → menu masqué, routes en 404.
4. Si l'établissement n'a pas de module valide et actif, **tout fonctionne
   comme avant** : caisse, clients, rendez-vous, stocks, finances, boutique.
5. Les écrans génériques ne chargent les données de lavage que derrière un
   test `aModule('lavage_auto')` **et** `Schema::hasTable(...)`.

---

## 4. Fonctionnalités du module

### 4.1. Lavages (passages)

Un **passage** représente un véhicule lavé une fois. Il contient :

- le véhicule (fiche créée à la volée depuis la plaque) ;
- le client (existant, ou client de passage) ;
- une ou plusieurs **formules** (lignes : prestation, quantité, prix) ;
- le **laveur** affecté (`employe_id`) ;
- le statut : `en_attente`, `en_cours`, `termine`, `annule` ;
- le statut de paiement : `impaye`, `partiel`, `paye` ;
- un numéro lisible (`L-261204-0001`) et un **code de suivi** court
  (`K7M2QP`) affiché sur le ticket.

Écrans :

- **Liste** `/dashboard/lavage/lavages` : compteurs (à laver, en cours,
  terminés du jour, recette du jour), recherche (numéro, plaque, client),
  filtres statut/date, tableau.
- **Nouveau lavage** `/dashboard/lavage/lavages/creer` : recherche client,
  recherche/création véhicule par plaque, sélection des formules, laveur,
  encaissement immédiat optionnel.
- **Fiche** `/dashboard/lavage/lavages/{passage}` : lignes, stepper de statut,
  encaissement du solde, affectation du laveur, ticket PDF, lien de suivi,
  historique, annulation.

### 4.2. File d'attente

`/dashboard/lavage/file` : les passages non terminés du jour, groupés en
« à laver » et « en cours », avec action directe « Démarrer » / « Terminer ».
C'est l'équivalent des « Retraits du jour » du pressing.

### 4.3. Abonnements et carnets de lavages

Un **abonnement** (carnet) est un lot de `nb_lavages` lavages payé d'avance,
rattaché à un véhicule (et éventuellement à un client) et à une formule.

- Vente du carnet : `POST /dashboard/lavage/abonnements` → crée
  `lavage_abonnements` + une `Vente` réelle (donc recette, caisse, factures
  cohérentes).
- Consommation : lors de la création d'un passage, si le véhicule possède un
  carnet actif avec solde, on peut l'utiliser → le passage passe en `paye`
  sans encaissement, `lavages_utilises` est incrémenté et une ligne
  `lavage_abonnement_utilisations` est écrite.
- Solde = `nb_lavages - lavages_utilises`. Un carnet épuisé passe `epuise`.

### 4.4. Formules (tarifs)

Les formules sont des `prestations` de la catégorie `Lavage auto`
(configurable via `categorie_prestation`). L'écran `/dashboard/lavage/formules`
permet de les créer, modifier, activer/désactiver et supprimer (réservé
`admin` / `gerant`), exactement comme les tarifs pressing.

> Le module crée sa catégorie de prestations à la première formule ajoutée,
> afin qu'elle n'apparaisse pas dans la caisse d'un autre type d'établissement.

### 4.5. Paiements

Mêmes règles que le pressing :

- `montant_paye` / `montant_total` sur le passage ;
- chaque encaissement crée une `Vente` (`statut = validee`) avec
  `lavage_passage_id` et une ligne `type = libre` → la recette, les rapports
  financiers et les exports existants restent justes ;
- modes : `cash`, `mobile_money`, `carte` ;
- un passage utilisé via carnet n'engendre aucune vente.

### 4.6. Ticket et suivi public

- `GET /lavage/ticket/{passage}` (lien **signé**) : ticket PDF rouleau 80 mm
  (véhicule, formules, total, code de suivi).
- `GET /lavage/suivi/{passage}` (lien **signé**) : page publique de suivi du
  statut (« en attente », « en cours », « terminé »), sans donnée sensible.
- Les routes publiques sont exclues du scope institut via
  `InstitutScope::ROUTES_PUBLIQUES` (préfixe `lavage.`).
- Le bouton « Imprimer » de la fiche utilise `printPDF()` : impression directe
  sur desktop, partage natif du PDF sur mobile.

### 4.7. Production par employé

Sur la période filtrée, nombre de passages terminés, véhicules traités et
chiffre d'affaires généré par laveur (`employe_id`). Le laveur est un
utilisateur de l'établissement (`role = employe`, `gerant` ou `admin`).

### 4.8. Statistiques

`/dashboard/lavage/statistiques` (admin / gérant) :

- lavages du mois, véhicules uniques, recette jour et mois ;
- impayés ;
- répartition par statut, par formule ;
- évolution sur 6 mois ;
- production par employé ;
- top clients.

### 4.9. Recherche globale

`SearchController` ajoute un groupe `lavages` : recherche par **plaque**
(insensible à la casse), numéro de passage ou nom/téléphone du client, avec
icône dédiée. Le groupe n'est alimenté que si `aModule('lavage_auto')`.

### 4.10. Fiche client

Section « Lavages » (5 derniers passages) et entrée de timeline, uniquement
si le module est actif.

### 4.11. Tableau de bord

Widget « 🚿 Lavage auto » : à laver, en cours, terminés du jour, impayés,
recette du jour — affiché uniquement si le module est actif.

---

## 5. Modèle de données

### 5.1. `etablissement_types.module_metier`

Colonne existante. Le type `lavage_auto` y est rattaché par migration et par
le seeder (installations neuves).

### 5.2. `lavage_vehicules`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement (cascade) |
| `client_id` | uuid nullable | propriétaire connu |
| `plaque` | string(20) | immatriculation, unique par établissement |
| `marque`, `modele`, `couleur` | string nullable | description |
| `type_vehicule` | string(20) | `citadine`, `berline`, `suv`, `utilitaire`, `moto`, `autre` |
| `notes` | text nullable | remarques (rayures, consignes) |
| `actif` | bool | véhicule encore suivi |
| timestamps / softDeletes | | |

Index : `(institut_id, plaque)` unique, `client_id`.

### 5.3. `lavage_passages`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement |
| `client_id` | uuid nullable | client |
| `vehicule_id` | uuid nullable | véhicule |
| `user_id` | uuid | caissier ayant saisi |
| `employe_id` | uuid nullable | laveur affecté |
| `abonnement_id` | uuid nullable | carnet consommé |
| `numero` | string(30) | `L-YYMMDD-0001`, unique par institut |
| `code_suivi` | string(12) nullable | code public |
| `statut` | string(20) | `en_attente`, `en_cours`, `termine`, `annule` |
| `statut_paiement` | string(20) | `impaye`, `partiel`, `paye` |
| `date_passage` | timestamp | début |
| `termine_le` | timestamp nullable | fin |
| `montant_total`, `montant_paye` | int | FCFA |
| `notes` | text nullable | |
| `annule_le`, `annule_par`, `motif_annulation` | | annulation |
| timestamps / softDeletes | | |

Index : `(institut_id, statut)`, `(institut_id, date_passage)`,
`(institut_id, employe_id)`, `client_id`, `vehicule_id`.

### 5.4. `lavage_passage_lignes`

`id`, `passage_id` (cascade), `prestation_id` nullable, `designation`,
`quantite`, `prix_unitaire`, `sous_total`, `observations`. Les `options`
propres au pressing n'existent pas ici.

### 5.5. `lavage_passage_statuts`

Historique : `id`, `passage_id`, `statut`, `user_id` nullable,
`commentaire`, timestamps.

### 5.6. `lavage_abonnements`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id`, `client_id`, `vehicule_id` | uuid | rattachements |
| `prestation_id` | uuid nullable | formule du carnet |
| `user_id` | uuid | vendeur |
| `vente_id` | uuid nullable | vente du carnet |
| `libelle` | string(150) | ex. « Carnet 10 lavages — Extérieur » |
| `nb_lavages` | int | nombre acheté |
| `lavages_utilises` | int | consommés |
| `prix_total` | int | FCFA |
| `statut` | string(20) | `actif`, `epuise`, `annule` |
| `achete_le` | timestamp | |
| `expire_le` | date nullable | |
| timestamps / softDeletes | | |

### 5.7. `lavage_abonnement_utilisations`

`id`, `abonnement_id` (cascade), `passage_id` (cascade), `user_id`,
timestamps. Index `(abonnement_id, created_at)`.

### 5.8. `ventes.lavage_passage_id` et `ventes.lavage_abonnement_id`

Colonnes nullables + index + FK `nullOnDelete`, ajoutées par migration
idempotente.

---

## 6. Flux techniques

### 6.1. Création d'un lavage

1. Résolution du client : `client_id` sinon recherche/création par téléphone,
   sinon client de passage (`client_nom` / `client_telephone`).
2. Résolution du véhicule : `vehicule_id` sinon `updateOrCreate` par
   `(institut_id, plaque)` — la plaque devient la clé métier du véhicule.
3. Création du passage (`statut = en_attente`, `statut_paiement = impaye`),
   numéro généré, code de suivi aléatoire.
4. Création des lignes depuis les formules sélectionnées ; **les prix sont
   relus en base** (jamais ceux du formulaire).
5. `recalculerTotal()` puis, si `montant_paye > 0`, `encaisser(...)`.
6. Si `abonnement_id` fourni et carnet valide : consommation du carnet, le
   passage devient `paye` (aucune vente créée).
7. Écriture de la ligne d'historique `en_attente` et purge des caches.

### 6.2. Encaissement

Identique au pressing : contrôle du reste à payer, création d'une `Vente`
`validee`, ligne libre, mise à jour `montant_paye`, invalidation du ticket PDF
et des caches du tableau de bord.

### 6.3. Statuts

Transitions autorisées :

```
en_attente → en_cours → termine
```

- `changerStatut()` refuse tout autre saut (y compris revenir en arrière) ;
- `termine` renseigne `termine_le` et alimente la production par employé ;
- l'annulation est possible tant que le passage n'est pas terminé ; si des
  paiements existent, un avoir est créé et la vente annulée (même logique que
  le pressing).

### 6.4. Carnet

1. Vente du carnet : validation `nb_lavages ≥ 1`, `prix_total ≥ 0`, véhicule
   obligatoire ; création de l'abonnement + `Vente` (mode de paiement).
2. Consommation : `lavages_utilises < nb_lavages`, statut `actif`, non expiré ;
   sinon `InvalidArgumentException` → message d'erreur à l'écran.

---

## 7. Intégration avec l'existant

| Élément existant | Intégration |
|---|---|
| `config/modules-metier.php` | entrée `lavage_auto` (menu, tables, catégorie) |
| `Institut::moduleMetier()` | résolution type → module, déjà générique |
| `RequireModuleMetier` | `module:lavage_auto` sur le groupe de routes |
| Sidebar / barre mobile | boucle sur `module.menu`, déjà générique |
| `Vente` / `VenteItem` | colonnes `lavage_passage_id`, `lavage_abonnement_id` |
| `Prestation` / `CategoriePrestation` | formules de lavage |
| `SearchController` | groupe `lavages` |
| `ClientController@show` | section + timeline lavages |
| `DashboardController@index` | widget `lavageStats` |
| `InstitutScope::ROUTES_PUBLIQUES` | préfixe `lavage.` |
| `printPDF()` | impression du ticket (desktop et mobile) |

---

## 8. Procédure technique d'implémentation

### Étape 1 — Migration du type

- rattacher `lavage_auto` au module dans `etablissement_types` ;
- ajouter `lavage_auto` au seeder.

### Étape 2 — Schéma

- `create_lavage_tables` : véhicules, passages, lignes, statuts, abonnements,
  utilisations ;
- `add_lavage_ids_to_ventes` (idempotente).

### Étape 3 — Modèles

`LavageVehicule`, `LavagePassage`, `LavagePassageLigne`, `LavagePassageStatut`,
`LavageAbonnement`, `LavageAbonnementUtilisation` (scopes, libellés, totaux,
transitions).

### Étape 4 — Services

`LavageService` (création, encaissement, statuts, annulation, vente et
consommation de carnet, résolution client/véhicule, numérotation, caches) et
`LavageTicketPdfService` (mise en cache disque).

### Étape 5 — Contrôleurs et routes

`lavage.` sous `dashboard.`, protégé par `module:lavage_auto` ; formules et
statistiques sous `role:admin,gerant` ; routes publiques signées `lavage.*`.

### Étape 6 — Vues

Liste, création, fiche, file d'attente, abonnements, formules, statistiques,
ticket PDF, page de suivi publique.

### Étape 7 — Intégrations

Recherche globale, fiche client, widget du tableau de bord, icône et
placeholder de recherche.

### Étape 8 — Validation

Tests + suite complète + build local.

---

## 9. Tests prévus

| Fichier | Couverture |
|---|---|
| `tests/Feature/Lavage/LavagePassageTest.php` | création (client/véhicule), prix relus en base, encaissement, transitions, carnet (vente + consommation + solde), annulation + avoir, ticket/suivi signés, écrans, formulaire (recherche véhicule) |
| `tests/Feature/Lavage/LavageModuleTest.php` | menu absent sans module, menu présent avec module, routes 404 sans module, barre mobile, non-régression |
| `tests/Feature/Lavage/LavageSearchTest.php` | recherche par plaque, insensible à la casse, aucune fuite sans module |

---

## 10. Exploitation

### Activer le module pour un type existant

Super admin → *Types d'établissements* → rattacher le type au module
`Lavage auto`. La bascule est immédiate (cache vidé à l'enregistrement).

### Désactiver le module

`config/modules-metier.php` → `'actif' => false` : le menu disparaît, les
routes renvoient 404, les données restent intactes.

---

## 11. Limites et évolutions

- Pas de gestion de **planning de bays** (postes de lavage) : la file
  d'attente est un simple ordre d'arrivée.
- Pas de fidélité spécifique lavage : la fidélité globale du client reste
  utilisable via la caisse.
- Évolutions possibles : forfaits mensuels illimités, points de fidélité par
  lavage, photos avant/après, SMS automatique en fin de lavage.

---

## 12. Déploiement sur l'hébergement LWS (cPanel)

Node.js n'est pas installé sur le serveur : **le build se fait en local** et
`public/build` est commité.

```bash
# En local, avant de commit
npm run build
git add public/build
git commit -m "Build frontend — module lavage auto"
git push origin main
```

Commande de déploiement (une seule ligne, SSH) :

```bash
cd ~/maelya && git pull origin main && php artisan migrate --force && php artisan view:clear && php artisan config:cache && php artisan route:cache && php artisan queue:restart
```

Après déploiement :

1. Le tableau de bord d'un établissement « Lavage auto » affiche le widget.
2. Le menu « Lavage auto » apparaît dans la sidebar et la barre mobile.
3. Un établissement non lavage renvoie 404 sur `/dashboard/lavage/lavages`.
4. Créer un lavage, encaisser, vendre un carnet, le consommer, imprimer le
   ticket et vérifier la page de suivi.
