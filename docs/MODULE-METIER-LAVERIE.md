# Couche « modules métier » — Laverie

> Document de conception et de mise en œuvre.
> Créé le 04/12/2026 — préalable à l'implémentation.

---

## 1. Objectif

Maëlya Gestion couvre déjà deux modules métier : **Pressing / Laverie**
(dépôt, retrait, pièces) et **Lavage auto** (véhicules, formules, carnets).

Le module **Laverie** traite un métier différent des deux précédents : la
**laverie en libre-service**, où le client utilise lui-même une machine
(laveuse ou sécheuse) pendant un cycle minuté.

Ce que le module doit apporter :

- un **parc de machines** (laveuses / sécheuses) avec tarif et durée de cycle ;
- l'ouverture d'un **cycle** en un tap : machine, durée, prix, encaissement ;
- l'état des machines **en temps réel** (libre, en cours, maintenance) ;
- des **cartes prépayées / jetons** avec solde consommé par cycle ;
- le **ticket** de cycle et une page de **suivi public** par lien signé ;
- les **statistiques** d'occupation et de recette par machine ;
- le suivi du **lavage au kilo** (prestations au poids), en option.

Comme pour les deux modules existants, la couche est **générique** : ajouter
la laverie ne modifie ni le menu, ni les routes, ni les contrôleurs existants.

---

## 2. Principe directeur : ne pas confondre « feature » et « module »

| Notion | Question à laquelle elle répond | Portée |
|---|---|---|
| `feature` (plan) | « ce client a-t-il payé cette fonctionnalité ? » | abonnement |
| `module` (type) | « ce type d'établissement a-t-il besoin de cet écran ? » | établissement |

Une laverie en essai gratuit doit disposer de ses écrans ; un salon de
coiffure en Premium ne doit jamais les voir. L'activation se fait donc par
`etablissement_types.module_metier = 'laverie'`, jamais par le plan.

Une `feature` optionnelle peut être associée au module (ex. notifications de
fin de cycle) via la clé `feature` du registre.

---

## 3. Distinguer les trois modules « textile / véhicule »

| Module | Qui fait le travail ? | Objet suivi | Unité facturée |
|---|---|---|---|
| `pressing` | le personnel | pièces déposées puis retirées | pièce / prestation |
| `laverie` | **le client** (libre-service) | **machine + cycle minuté** | cycle machine (ou carte) |
| `lavage_auto` | le personnel | véhicule (plaque) | formule de lavage |

Conséquences concrètes :

- au pressing, le statut clé est « prêt / retiré » ; à la laverie, c'est
  « machine libre / cycle en cours / terminé » ;
- au pressing, le ticket engage un retrait futur ; à la laverie, le ticket
  constate une prestation **immédiate et minutée** ;
- une laverie n'a pas besoin de « date de retrait promise », un pressing n'a
  pas besoin de « durée de cycle ».

> Le libellé actuel du type `pressing` est « Pressing / Laverie ». Il **reste
> inchangé** : les établissements existants ne bougent pas. Le module
> `laverie` introduit un **type distinct** (`laverie`) pour le libre-service,
> que le super admin rattache au module. Voir § 11.1.

---

## 4. Non-régression : règle absolue

1. **Aucune table existante n'est modifiée**, hormis deux colonnes nullables
   ajoutées à `ventes` (`laverie_cycle_id`, `laverie_carte_id`) — exactement
   comme `pressing_depot_id` et `lavage_passage_id`.
2. **Aucune route existante n'est renommée.** Le module vit sous
   `/dashboard/laverie` et le nom `dashboard.laverie.*`.
3. **Le module est résolu par type** via `Institut::moduleMetier()`. Si les
   tables du module n'existent pas (code déployé avant migration), le module
   est considéré indisponible : menu masqué, routes en 404.
4. Un établissement sans module valide et actif **fonctionne comme avant** :
   caisse, clients, rendez-vous, stocks, finances, boutique.
5. Les écrans génériques ne chargent des données laverie que derrière
   `aModule('laverie')` **et** `Schema::hasTable(...)`.

---

## 5. Fonctionnement de la couche (rappel)

### 5.1. Association type → module

`etablissement_types.module_metier` (colonne existante) porte le code du
module. Le super admin rattache un type depuis *Types d'établissements*.

### 5.2. Résolution

`Institut::moduleMetier()` :

1. lit le type de l'établissement actif (`institutActif`) ;
2. lit `module_metier` du type (mise en cache) ;
3. vérifie `config('modules-metier.{module}.actif')` **et** l'existence des
   tables déclarées dans `tables` ;
4. renvoie `null` si l'une des conditions échoue → aucune régression.

### 5.3. Middleware

Le groupe de routes est protégé par `module:laverie` :

- module inconnu / inactif / tables absentes → `404` ;
- utilisateur non connecté → redirection `login` ;
- après un changement d'établissement, le handler d'exceptions transforme un
  404 en redirection vers le tableau de bord (comportement déjà en place
  pour tous les modules).

### 5.4. Menu

Le registre `config/modules-metier.php` décrit le menu ; la sidebar et la
barre mobile le parcourent déjà de façon générique (icônes, rôles,
`label_mobile`, badge). Aucune vue de menu à modifier.

### 5.5. Tableau de bord

Widget « 🧺 Laverie » : machines libres, cycles en cours, cycles terminés du
jour, recette du jour. Affiché uniquement si le module est actif.

---

## 6. Fonctionnalités du module

### 6.1. Parc de machines

Une **machine** est une laveuse ou une sécheuse :

- `numero` (ex. « L1 », « S2 ») unique par établissement ;
- `type` : `lavage` (laveuse) ou `sechage` (sécheuse) ;
- `capacite_kg` (7, 9, 12…) ;
- `prix_cycle` (FCFA) et `duree_minutes` (ex. 30 / 45 / 60) ;
- `statut` : `disponible`, `en_cours`, `maintenance`, `hors_service` ;
- `position` (ordre d'affichage), `notes`.

Le tarif et la durée vivent **sur la machine** : c'est le modèle réel d'une
laverie (une 12 kg ne coûte pas le prix d'une 7 kg). L'écran *Machines*
permet de créer, modifier, mettre en maintenance ou hors service une machine.

### 6.2. Cycles (tickets de machine)

Un **cycle** est l'utilisation d'une machine par un client :

- machine, durée, prix (recopiés au moment du cycle : un changement de tarif
  ultérieur ne réécrit pas l'historique) ;
- client (existant ou de passage, souvent anonyme) ;
- caissier ayant ouvert le cycle (`user_id`) ;
- statut : `en_cours`, `termine`, `annule` ;
- `debut_le`, `fin_prevue_le` (calculée), `termine_le` ;
- `montant`, `montant_paye`, `statut_paiement` ;
- `numero` lisible (`LY-261204-0001`) et `code_suivi` court (ex. `K7M2QP`).

Règles :

- on ne peut ouvrir un cycle que sur une machine `disponible` ;
- ouvrir un cycle passe la machine `en_cours` ;
- terminer (manuellement ou à l'échéance) repasse la machine `disponible` ;
- annuler un cycle en cours libère la machine et, si un paiement existe,
  génère un avoir ;
- une machine `maintenance` / `hors_service` n'accepte aucun cycle.

### 6.3. Écran « Machines » (vue temps réel)

- grille de cartes par machine : numéro, type, capacité, tarif, état ;
- compte à rebours du cycle en cours (Alpine, calculé depuis `fin_prevue_le`) ;
- bouton **Ouvrir un cycle** (choix de la durée si la machine en propose
  plusieurs), **Terminer**, **Maintenir** / **Remettre en service** ;
- les machines hors service sont visuellement désactivées.

### 6.4. Écran « Cycles »

Historique filtrable : période, machine, statut, caissier, recherche
(numéro, code de suivi, client). Colonnes : numéro, machine, début, durée,
montant, paiement, statut. Fiche détaillée : ticket PDF, suivi public,
encaissement du solde, annulation, historique.

### 6.5. Cartes prépayées / jetons

Une **carte** est un crédit payé d'avance, rattaché ou non à un client :

- `numero` (ex. `C-000123`), `libelle` (« Carte 10 lavages ») ;
- deux modes de solde (au choix de l'établissement) :
  - **en FCFA** (`solde` débité du prix du cycle) ;
  - **en cycles** (`nb_cycles` / `cycles_utilises`).
  Le mode est stocké par carte (`mode_solde`), ce qui permet de migrer plus
  tard sans casser l'historique.
- vente d'une carte → une `Vente` réelle (`laverie_carte_id`) : la recette
  est reconnue à l'achat ;
- consommation sur un cycle → aucune vente supplémentaire, un **mouvement**
  est écrit ;
- recharge possible (nouveau mouvement + nouvelle vente) ;
- carte épuisée → statut `epuise` ; annulation possible si aucun mouvement
  de consommation.

### 6.6. Paiements

Mêmes règles que les autres modules :

- `montant_paye` / `montant_total` sur le cycle ;
- chaque encaissement crée une `Vente` (`statut = validee`) avec
  `laverie_cycle_id` et une ligne `type = libre` → recette, rapports et
  exports existants restent justes ;
- modes `cash`, `mobile_money`, `carte` ;
- un cycle payé par carte prépayée ne crée aucune vente.

### 6.7. Ticket et suivi public

- `GET /laverie/ticket/{cycle}` (lien **signé**) : ticket PDF rouleau 80 mm
  (machine, durée, heure de fin prévue, montant, code de suivi).
- `GET /laverie/suivi/{cycle}` (lien **signé**) : page publique avec l'état
  du cycle et le temps restant, sans donnée sensible.
- Routes exclues du scope institut via `InstitutScope::ROUTES_PUBLIQUES`
  (préfixe `laverie.`).
- Impression via `printPDF()` : boîte d'impression directe sur desktop,
  partage natif du PDF sur mobile.

### 6.8. Lavage au kilo (optionnel, activé par les tarifs)

Beaucoup de laveries proposent en plus un service avec personnel facturé au
poids. Le module le couvre **sans table supplémentaire** : les formules au
kilo sont des `prestations` de la catégorie du module (`Laverie`), et un
cycle peut être créé avec :

- `poids_kg` (saisi au dépôt) ;
- une ligne de prestation dont le `prix_unitaire` est le prix au kilo × poids
  (arrondi documenté à l'écran).

Si l'établissement ne propose pas ce service, l'option reste invisible (aucune
prestation dans la catégorie → aucun champ proposé).

### 6.9. Statistiques

`/dashboard/laverie/statistiques` (admin / gérant) :

- cycles du mois, machines actives, recette jour et mois, impayés ;
- **taux d'occupation** par machine = temps de cycle facturé / (jours ×
  heures d'ouverture) sur la période, avec la durée d'ouverture issue des
  horaires de l'établissement ;
- recette par machine, par mode de paiement ;
- cartes vendues / consommées / solde restant (engagement client) ;
- évolution sur 6 mois ;
- classement des machines les plus utilisées.

### 6.10. Notifications de fin de cycle (évolution optionnelle)

Prévu comme `feature` optionnelle (`laverie_notifications`) : e-mail ou SMS
« votre cycle est terminé ». Non requis pour la première version, mais la
structure (`fin_prevue_le`, `client.telephone/email`) le permet sans
migration.

### 6.11. Recherche globale

Groupe `laveries` dans `SearchController` : recherche par numéro de cycle, par
numéro de carte, par machine ou par client, avec icône dédiée. Alimenté
uniquement si `aModule('laverie')`.

### 6.12. Fiche client

Section « Laverie » (5 derniers cycles) + entrée de timeline, uniquement si
le module est actif.

---

## 7. Modèle de données

### 7.1. `etablissement_types.module_metier`

Colonne existante. Le type `laverie` y est rattaché par migration et par le
seeder (installations neuves).

### 7.2. `laverie_machines`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement (cascade) |
| `numero` | string(20) | « L1 », « S2 » — unique par établissement |
| `libelle` | string(60) nullable | complément (« Laveuse 12 kg ») |
| `type` | string(20) | `lavage` / `sechage` |
| `capacite_kg` | int nullable | 7, 9, 12… |
| `prix_cycle` | int | FCFA |
| `duree_minutes` | int | 30 / 45 / 60… |
| `statut` | string(20) | `disponible`, `en_cours`, `maintenance`, `hors_service` |
| `position` | int | ordre d'affichage |
| `derniere_maintenance_le` | date nullable | suivi simple |
| `notes` | text nullable | |
| `actif` | bool | archivage |
| timestamps / softDeletes | | |

Index : `(institut_id, numero)` unique, `(institut_id, statut)`.

### 7.3. `laverie_cycles`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement |
| `machine_id` | uuid | machine utilisée |
| `client_id` | uuid nullable | client |
| `carte_id` | uuid nullable | carte prépayée utilisée |
| `user_id` | uuid | caissier ayant ouvert le cycle |
| `numero` | string(30) | `LY-YYMMDD-0001`, unique par institut |
| `code_suivi` | string(12) nullable | code public |
| `statut` | string(20) | `en_cours`, `termine`, `annule` |
| `statut_paiement` | string(20) | `impaye`, `partiel`, `paye` |
| `debut_le` | timestamp | ouverture |
| `fin_prevue_le` | timestamp | début + durée machine |
| `termine_le` | timestamp nullable | fin réelle |
| `duree_minutes` | int | recopiée de la machine |
| `montant` | int | prix du cycle (ou prix au kilo calculé) |
| `montant_paye` | int | |
| `poids_kg` | decimal(6,2) nullable | lavage au kilo |
| `notes` | text nullable | |
| `annule_le`, `annule_par`, `motif_annulation` | | annulation |
| timestamps / softDeletes | | |

Index : `(institut_id, statut)`, `(institut_id, debut_le)`,
`(institut_id, machine_id)`, `client_id`.

> Une machine ne peut avoir qu'**un cycle actif** : contrainte applicative
> (transaction + verrou `lockForUpdate`) et index partiel documenté. SQLite
> ne gérant pas les index partiels conditionnels de la même façon que MySQL,
> la garantie est applicative, pas seulement SQL.

### 7.4. `laverie_cycle_statuts`

`id`, `cycle_id` (cascade), `statut`, `user_id` nullable, `commentaire`,
timestamps. Index `(cycle_id, created_at)`.

### 7.5. `laverie_cartes`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement |
| `client_id` | uuid nullable | porteur |
| `user_id` | uuid | vendeur |
| `vente_id` | uuid nullable | vente d'origine |
| `numero` | string(30) | unique par établissement |
| `libelle` | string(150) | « Carte 10 lavages » |
| `mode_solde` | string(10) | `fcfas` / `cycles` |
| `solde` | int | FCFA restants (mode `fcfas`) |
| `nb_cycles` | int | cycles achetés (mode `cycles`) |
| `cycles_utilises` | int | consommés |
| `statut` | string(20) | `actif`, `epuise`, `annule` |
| `achete_le` | timestamp | |
| `expire_le` | date nullable | |
| timestamps / softDeletes | | |

Index : `(institut_id, numero)` unique, `(institut_id, statut)`.

### 7.6. `laverie_carte_mouvements`

`id`, `carte_id` (cascade), `cycle_id` nullable, `user_id` nullable,
`type` (`achat`, `consommation`, `rechargement`, `remboursement`),
`montant` (signé, en FCFA) ou `cycles` (nombre), `commentaire`,
timestamps. Index `(carte_id, created_at)`.

### 7.7. `ventes.laverie_cycle_id` / `ventes.laverie_carte_id`

Colonnes nullables + index + FK `nullOnDelete`, migration idempotente.

---

## 8. Flux techniques

### 8.1. Ouverture d'un cycle

1. Vérifier que la machine appartient à l'établissement actif et qu'elle est
   `disponible` (verrou pessimiste pour éviter le double clic / deux
   caissiers simultanés).
2. Calculer `fin_prevue_le = now() + duree_minutes`.
3. Créer le cycle (`en_cours`, `impaye`), numéro + code de suivi.
4. Machine → `en_cours`.
5. Encaissement :
   - **carte prépayée** : vérifier le solde, écrire le mouvement de
     consommation, décrémenter, passer le cycle `paye` (aucune vente) ;
   - sinon `montant_paye > 0` → `encaisser()` (vente réelle).
6. Historique `en_cours`, purge des caches (widget, badge sidebar).

### 8.2. Fin de cycle

- Déclenchée par l'utilisateur (« Terminer ») ou par un traitement planifié
  (`laverie:cloturer-cycles`, toutes les minutes) qui clôture les cycles dont
  `fin_prevue_le < now()`.
- `statut = termine`, `termine_le = now()`, machine → `disponible`.
- Un cycle peut être terminé avant l'échéance (arrêt volontaire) : les
  minutes restantes ne sont pas remboursées par défaut (documenté à l'écran).

### 8.3. Annulation

- Autorisée sur un cycle `en_cours` uniquement.
- Machine libérée, avoir créé si une vente existe, carte recréditée si un
  mouvement de consommation existe (mouvement inverse).

### 8.4. Vente et consommation d'une carte

1. Vente : `montant > 0` → `Vente` (`laverie_carte_id`), création de la carte,
   mouvement `achat`.
2. Consommation : selon `mode_solde`, `solde -= montant` (refus si
   insuffisant) ou `cycles_utilises += 1` (refus si épuisé) ; statut `epuise`
   atteint ; mouvement `consommation`.
3. Recharge : nouveau mouvement `rechargement` + `Vente` dédiée.

### 8.5. Taux d'occupation

```
occupation(machine, période) =
    Σ durée réelle des cycles de la période
    / (jours de la période × heures d'ouverture × 60)
```

Calculé en PHP après agrégation SQL pour rester portable MySQL/SQLite.

---

## 9. Intégration avec l'existant

| Élément existant | Intégration |
|---|---|
| `config/modules-metier.php` | entrée `laverie` (menu, tables, catégorie) |
| `Institut::moduleMetier()` | résolution type → module, déjà générique |
| `RequireModuleMetier` | `module:laverie` sur le groupe de routes |
| Sidebar / barre mobile | boucle générique sur `module.menu` |
| `Vente` / `VenteItem` | colonnes `laverie_cycle_id`, `laverie_carte_id` |
| `Prestation` / `CategoriePrestation` | formules au kilo et services |
| `SearchController` | groupe `laveries` |
| `ClientController@show` | section + timeline laverie |
| `DashboardController@index` | widget `laverieStats` |
| `InstitutScope::ROUTES_PUBLIQUES` | préfixe `laverie.` |
| `printPDF()` | impression du ticket (desktop + mobile) |
| Scheduler (`routes/console.php`) | clôture automatique des cycles |

---

## 10. Procédure technique d'implémentation

### Étape 1 — Type et registre

- ajouter le type `laverie` (« Laverie (libre-service) ») au seeder ;
- migration idempotente : `module_metier = 'laverie'` pour ce code ;
- entrée `laverie` dans `config/modules-metier.php` :
  `libelle`, `emoji` 🧺, `categorie_prestation` = « Laverie »,
  `tables` = `['laverie_cycles', 'laverie_cartes']`, `menu` (5 entrées).

### Étape 2 — Schéma

`create_laverie_tables` : machines, cycles, statuts de cycle, cartes,
mouvements ; puis `add_laverie_ids_to_ventes` (idempotente).

### Étape 3 — Modèles

`LaverieMachine`, `LaverieCycle`, `LaverieCycleStatut`, `LaverieCarte`,
`LaverieCarteMouvement` : casts, libellés, accessors (`est_impaye`,
`temps_restant`, `solde`), scopes (`disponibles`, `enCours`, `duJour`),
transitions autorisées.

### Étape 4 — Services

`LaverieService` : `ouvrirCycle()`, `terminerCycle()`, `annulerCycle()`,
`encaisser()`, `vendreCarte()`, `consommerCarte()`, `rechargerCarte()`,
résolution client, numérotation, purge des caches.
`LaverieTicketPdfService` : cache disque comme les autres tickets.

### Étape 5 — Contrôleurs et routes

- `LaverieMachineController` (index temps réel, store, update, statut) ;
- `LaverieCycleController` (index, store, show, terminer, payer, annuler,
  ticket, recherche clients) ;
- `LaverieCarteController` (index, store, show, recharger, annuler) ;
- `LaverieTarifController` (admin/gérant) ;
- `LaverieStatistiqueController` (admin/gérant) ;
- `LaveriePublicController` (ticket + suivi signés).

### Étape 6 — Vues

`dashboard/laverie/machines`, `cycles/index`, `cycles/show`, `cartes`,
`carte-show`, `tarifs`, `statistiques`, `pdf/laverie-ticket`,
`laverie/suivi` (page publique).

### Étape 7 — Intégrations

Recherche globale (+ icône et placeholder), fiche client, widget tableau de
bord, badge sidebar « cycles en cours », commande planifiée de clôture.

### Étape 8 — Validation

Tests dédiés, suite complète, `view:cache`, build local commité.

---

## 11. Tests prévus

| Fichier | Couverture |
|---|---|
| `tests/Feature/Laverie/LaverieCycleTest.php` | ouverture de cycle (machine libre uniquement), calcul de `fin_prevue_le`, refus machine en maintenance, paiement partiel/total, terminaison manuelle, clôture automatique, annulation + avoir + libération machine |
| `tests/Feature/Laverie/LaverieCarteTest.php` | vente de carte (mode FCFA et mode cycles), consommation, refus solde insuffisant, carte épuisée, recharge, recrédit à l'annulation |
| `tests/Feature/Laverie/LaverieModuleTest.php` | menu absent sans module, 404 des routes, menu + barre mobile avec module, non-régression, multi-établissements |
| `tests/Feature/Laverie/LaverieSearchTest.php` | recherche par numéro de cycle / carte, absence de résultat sans module |
| `tests/Feature/Laverie/LaverieTicketTest.php` | ticket et suivi publics signés, signature invalide refusée |

Points explicitement testés :

- une machine ne peut pas avoir deux cycles actifs (deux requêtes
  successives : la seconde est refusée) ;
- le prix du cycle est recopié (modifier le tarif machine ensuite ne change
  pas l'historique) ;
- un cycle payé par carte n'apparaît pas deux fois dans la recette.

---

## 12. Exploitation

### 12.1. Activer le module pour un établissement

1. Vérifier que le type `laverie` existe (seeder ou création manuelle).
2. Super admin → *Types d'établissements* → type `laverie` →
   module **Laverie**.
3. Pour un établissement existant, changer son type en `laverie` (le module
   suit immédiatement, cache vidé à l'enregistrement).

> Les établissements qui utilisent aujourd'hui le type `pressing` ne sont
> **pas** convertis : ils gardent leur module pressing. Une laverie
> libre-service doit choisir le type `laverie`.

### 12.2. Désactiver le module

`config/modules-metier.php` → `'actif' => false` : menu masqué, routes en
404, données conservées.

### 12.3. Fin de cycle automatique

`routes/console.php` :

```php
Schedule::command('laverie:cloturer-cycles')->everyMinute()->withoutOverlapping();
```

Nécessite que le cron Laravel (`php artisan schedule:run`) tourne sur
l'hébergement (voir § 13).

---

## 13. Limites et évolutions

- Pas de **paiement par borne** ni de monnayeur : l'ouverture de cycle passe
  par la caisse (personnel).
- Pas de **réservation de machine** à l'avance.
- Pas de gestion fine de la **maintenance** (pièces, interventions) : un
  statut, une date et une note suffisent dans un premier temps.
- Évolutions possibles : carte RFID/QR scannée par le client, notifications
  SMS de fin de cycle, écran client (affichage des temps restants), forfaits
  mensuels illimités, compteur d'eau/énergie par machine.

---

## 14. Déploiement sur l'hébergement LWS (cPanel)

Node.js n'est pas installé sur le serveur : **le build se fait en local** et
`public/build` est commité.

```bash
# En local, avant de commit
npm run build
git add public/build
git commit -m "Build frontend — module laverie"
git push origin main
```

Commande de déploiement (une seule ligne, SSH) :

```bash
cd ~/maelya && git pull origin main && php artisan migrate --force && php artisan view:clear && php artisan config:cache && php artisan route:cache && php artisan queue:restart
```

Après déploiement :

1. Le tableau de bord d'une laverie affiche le widget **🧺 Laverie**.
2. Le bloc « Laverie » apparaît dans la sidebar et la barre mobile.
3. Un établissement d'un autre type renvoie 404 sur
   `/dashboard/laverie/machines`.
4. Ouvrir un cycle, l'encaisser, le terminer, imprimer le ticket, vérifier la
   page de suivi.
5. Vérifier que la clôture automatique fonctionne (cron actif).
