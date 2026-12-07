# Couche « modules métier » — Pressing / Laverie

> Document de conception et de mise en œuvre.
> Créé le 04/12/2026 — préalable à l'implémentation.

---

## 1. Objectif

Maëlya Gestion est une application généraliste : caisse, clients, rendez-vous,
stocks, finances, boutique. Certains métiers ont besoin de fonctionnalités
supplémentaires qui n'ont de sens **que pour eux**.

Le premier module métier implémenté est **Pressing / Laverie** :

- un ticket de dépôt listant les pièces et la date de retrait promise ;
- le suivi des statuts (déposé, en traitement, prêt, retiré) ;
- l'encaissement à la commande ou au retrait, avec suivi des impayés ;
- l'historique des dépôts par client ;
- la recette du jour et le volume de pièces traitées.

D'autres modules ont suivi (dépôt de gaz, auto-école, etc.). La couche est donc
conçue pour être **générique** : ajouter un module ne doit pas nécessiter de
modifier le menu, les routes ou les contrôleurs existants.

> **Attention au vocabulaire** : ce document décrit le module `pressing`
> (dépôt / retrait de pièces par le personnel), dont le libellé de type est
> « Pressing / Laverie ». Le module **lavage auto** (véhicules, formules,
> carnets) est un module distinct, décrit dans
> [`MODULE-METIER-LAVAGE-AUTO.md`](./MODULE-METIER-LAVAGE-AUTO.md).

---

## 2. Principe directeur : ne pas confondre « feature » et « module »

L'application possède déjà une notion de **feature** liée au plan
d'abonnement :

- `User::aFonctionnalite('stock')` ;
- middleware `feature:stock` ;
- configuration dans `config/plans-features.php`.

Cette notion répond à la question : **« ce client a-t-il payé pour cette
fonctionnalité ? »**.

La couche « module métier » répond à une autre question :

> **« ce type d'établissement a-t-il besoin de cet écran ? »**

Les deux dimensions sont indépendantes :

| Situation | Feature | Module | Résultat |
|---|---|---|---|
| Salon de coiffure en Premium | oui | non | aucun écran pressing |
| Pressing en essai gratuit | oui (essai = `*`) | oui | écran pressing accessible |
| Pressing dont le plan n'inclut pas une option avancée | non | oui | écran pressing de base, option avancée verrouillée |

Le module pressing est donc **activé par le type d'établissement**, pas par le
plan. Une feature optionnelle peut être associée à un module pour les
fonctions avancées (statistiques, notifications), via la clé `feature` du
registre.

---

## 3. Non-régression : règle absolue

L'application est en production. La couche module ne doit **jamais** modifier
le comportement d'un établissement qui n'a pas de module valide et actif.

Concrètement :

1. Si la colonne `etablissement_types.module_metier` n'existe pas encore
   (déploiement du code avant migration), les helpers renvoient `null` /
   `false` sans lever d'erreur.
2. Si le type de l'établissement n'est associé à aucun module, le menu, les
   routes, le widget du tableau de bord et la fiche client restent exactement
   comme avant.
3. Aucune route existante n'est modifiée. Les routes pressing sont ajoutées
   dans un groupe protégé par le middleware `module:pressing` ; sans module,
   elles répondent 404.
4. Les tables pressing sont nouvelles. Aucune table existante n'est modifiée,
   à l'exception de deux colonnes nullable :
   - `etablissement_types.module_metier` ;
   - `ventes.pressing_depot_id` (pour rattacher un encaissement à un dépôt).
5. Les gardes `Schema::hasTable` / `Schema::hasColumn` empêchent toute erreur
   si une migration n'a pas encore été exécutée.

---

## 4. Fonctionnement de la couche

### 4.1. Association type → module

Une colonne nullable `module_metier` est ajoutée à `etablissement_types`.

Le super administrateur choisit le module dans le formulaire de création /
édition d'un type. Exemple :

| Type | Code | Module métier |
|---|---|---|
| Pressing / Laverie | `pressing` | `pressing` |
| Laverie | `laverie` | `pressing` |
| Salon de coiffure | `salon_coiffure` | *(vide)* |

Ainsi, plusieurs types peuvent partager le même module. Un type créé plus tard
peut être rattaché au pressing sans modifier le code.

### 4.2. Résolution

`Institut::moduleMetier()` :

1. lit le code du type (`instituts.type`) ;
2. cherche le `module_metier` correspondant dans `etablissement_types` ;
3. vérifie que le module existe dans `config/modules-metier.php` et est actif ;
4. renvoie le code du module, ou `null`.

`User::aModule('pressing')` applique la même logique à l'**établissement actif**
(session `current_institut_id`), et non à l'établissement principal du compte.
C'est indispensable en multi-établissements.

### 4.3. Middleware

Le middleware `module` (alias enregistré dans `bootstrap/app.php`) :

- renvoie 404 si l'établissement actif n'a pas le module ;
- renvoie 404 si le module est désactivé dans la configuration ;
- si le module déclare une `feature` optionnelle et que l'utilisateur ne l'a
  pas, redirige vers la page d'upgrade (GET) ou renvoie 403 (POST).

Il est distinct de `feature` : un établissement sans le module ne doit pas être
envoyé vers une page d'upgrade pour une fonctionnalité qui ne le concerne pas.

### 4.4. Menu

Le menu latéral (`layouts/dashboard.blade.php`) parcourt le registre
`config/modules-metier.php`. Pour chaque module actif, il affiche une section
et ses entrées, filtrées par rôle.

La section du module est volontairement **mise en avant** dans la sidebar :
conteneur arrondi, bordure et fond dégradé dans la couleur primaire, libellé
« Module métier ». Cela permet de distinguer immédiatement les écrans propres
au métier des écrans génériques de l'application.

L'entrée « Nouveau dépôt » n'est pas répétée dans le menu : la création se fait
depuis le bouton en haut de la liste des dépôts (et depuis le widget du tableau
de bord).

Aucun `@if($type === 'pressing')` n'est nécessaire : le prochain module sera
ajouté dans le registre et apparaîtra automatiquement.

### 4.5. Tableau de bord

`DashboardController` calcule des indicateurs pressing uniquement si
`auth()->user()->aModule('pressing')` et si la table existe. Sinon, la vue
`dashboard.index` ne reçoit pas la variable et n'affiche aucun bloc
supplémentaire.

---

## 5. Fonctionnalités du module Pressing / Laverie

### 5.1. Dépôts

- Création d'un ticket avec :
  - client existant ou création rapide ;
  - une ou plusieurs lignes d'articles (désignation, type de pièce,
    quantité, prix unitaire, options, observations) ;
  - date de retrait promise ;
  - notes.
- Numéro de ticket unique par établissement : `P-YYMMDD-XXXX`.
- Code de retrait court (pour le suivi public / le ticket).
- Calcul serveur du total (le total envoyé par le navigateur n'est jamais
  utilisé).
- Dès qu'un client existant est sélectionné, les champs « client de passage »
  et leur aide sont masqués et désactivés.
- Une prestation déjà choisie sur une ligne n'est plus proposée dans les
  listes déroulantes des autres lignes, pour éviter les doublons de tarif.
- Le dépôt est retrouvable depuis la **recherche globale** du tableau de bord
  par son numéro, son code de retrait, le nom ou le téléphone du client
  (uniquement pour les établissements dont le module pressing est actif).
- Le bouton « Ajouter une ligne » est placé sous la dernière ligne, aligné à
  droite, pour enchaîner rapidement la saisie des pièces.

### 5.2. Statuts

Statuts : `depose`, `en_traitement`, `pret`, `partiellement_retire`,
`retire`, `annule`.

Transitions autorisées :

```
depose               → en_traitement
en_traitement        → pret
pret                 → retrait partiel ou total (via PressingService::retirerPartiellement)
partiellement_retire → retrait du reste (via PressingService::retirerPartiellement)
retire               → (terminal)
annule               → (terminal)
```

Chaque transition est enregistrée dans `pressing_depot_statuts` avec l'auteur
et un commentaire optionnel.

### 5.2.1. Retrait partiel

Lorsqu'un dépôt contient plusieurs articles, l'écran de détail affiche une
section **« Retirer les articles »** :

- une case à cocher par ligne restante ;
- une quantité ajustable (par défaut le reste de la ligne) ;
- le bouton « Valider le retrait ».

Le service `retirerPartiellement()` :

1. vérifie que le dépôt est `pret` ou `partiellement_retire` ;
2. vérifie que chaque ligne sélectionnée appartient au dépôt et que la
   quantité ne dépasse pas le reste ;
3. incrémente `pressing_depot_lignes.quantite_retiree` ;
4. enregistre un historique détaillé dans `pressing_depot_retraits` ;
5. passe le dépôt en `partiellement_retire`, ou en `retire` si toutes les
   quantités sont retirées ;
6. ajoute une entrée dans `pressing_depot_statuts`.

Un dépôt dont des articles ont déjà été retirés ne peut plus être annulé.

### 5.3. Paiements

- Paiement à la création, au retrait, ou acompte puis solde.
- Chaque encaissement crée une **vente** réelle (`ventes`) rattachée au dépôt
  via `ventes.pressing_depot_id`.
- La vente contient une ligne libre (`vente_items.type = libre`) afin de
  rester compatible avec la caisse, les tickets PDF et les rapports.
- `pressing_depots.montant_paye` et `statut_paiement` sont recalculés après
  chaque encaissement :
  - `impaye` : 0 encaissé ;
  - `partiel` : entre 0 et le total ;
  - `paye` : total encaissé.

### 5.4. Ticket et suivi public

- Ticket PDF au format rouleau 80 mm (`pdf/pressing-ticket.blade.php`), mis en
  cache sur disque comme le ticket de caisse.
- Le bouton « Imprimer » lance directement la boîte d'impression via l'iframe
  commune `printPDF()` (même comportement que le ticket de vente), sans ouvrir
  de nouvel onglet.
- Changement d'établissement depuis le sélecteur de la sidebar : la bascule
  pose un flash `institut_switch` contenant le nom du nouvel établissement.
  Si la page rechargée n'existe plus dans ce contexte (module métier absent,
  enregistrement rattaché à l'ancien établissement…), le handler d'exceptions
  (`bootstrap/app.php`) transforme le 404 en redirection vers le tableau de
  bord avec un message d'information. Un 404 direct, sans bascule, reste un
  404 (pas de fuite d'URL entre établissements).
- Barre de navigation mobile (`lg:hidden`) : elle conserve l'entrée
  « Accueil » (tableau de bord) et reprend ensuite les entrées du module
  (max. 4, filtrées par rôle et par `Route::has`). Les libellés courts
  (`label_mobile`) sont utilisés pour tenir sur 5 onglets. Sans module actif,
  la barre générique (Clients / Caisse / Finances / Réglages) reste inchangée.
- Sur mobile, une iframe ne peut pas être imprimée (Chrome Android et Safari
  iOS impriment la page courante, pas le PDF). `printPDF()` détecte ces
  appareils et passe par la feuille de partage native (`navigator.share` avec
  le fichier PDF), qui propose « Imprimer » ; à défaut, le PDF est ouvert dans
  le lecteur du système.
- Lien public signé (`URL::signedRoute`) pour :
  - ouvrir le ticket PDF ;
  - suivre l'état du dépôt sans compte.
- Les routes publiques sont ajoutées au préfixe `pressing.` dans
  `InstitutScope::ROUTES_PUBLIQUES` pour ne pas être filtrées par le
  multi-tenant.

### 5.5. Retraits du jour

Liste des dépôts dont la date de retrait promise est aujourd'hui ou dépassée,
et dont le statut n'est ni `retire` ni `annule`. Actions rapides :
« Marquer prêt », « Retirer ».

### 5.6. Tarifs

Les tarifs utilisent le catalogue existant `categories_prestations` /
`prestations`. Le module gère une catégorie « Pressing » :

- création de la catégorie à la demande ;
- ajout / modification / suppression de prestations ;
- invalidation du cache caisse (`caisse_catalog_{institut_id}`) après chaque
  modification, pour que les nouveaux tarifs apparaissent immédiatement.

#### 5.6.1. Catégories de prestation et grille de prix

Le même principe que les formules du module Lavage auto : un tarif pressing ne
vaut pas le même prix selon le **type de travail** demandé (lavage seul,
repassage, détachage…). Deux tables portent cette variation :

| Table | Rôle |
|---|---|
| `pressing_categories_tarif` | catégories de prestation de l'établissement (nom, code, position, actif) |
| `pressing_tarif_prix` | prix d'une prestation pour une catégorie (une ligne par couple) |

Règles de fonctionnement :

0. **Le prix découle des services** — chaque catégorie porte un **prix par
   défaut** (`prix`). Sur un dépôt, le prix d'une pièce est la **somme des
   services cochés** : pour chaque service, le prix de la grille de l'article
   s'il existe, sinon le prix par défaut du service. À défaut de service
   valorisé, le prix de base de l'article s'applique. Un prix saisi à la main
   prime toujours sur le calcul. Le catalogue de tarifs (article) devient donc
   facultatif : il ne sert qu'aux articles à prix spécifique (chemise, couette…).
1. **Catégories paramétrables** — chaque établissement possède ses catégories.
   Quatre catégories historiques (`lavage`, `sechage`, `repassage`,
   `detachage`) sont créées automatiquement par la migration et par le bouton
   « Catégories standard » de la page Tarifs. On peut en créer d'autres
   (repassage express, détachage spécial…), les renommer, les désactiver ou les
   supprimer.
2. **Code stable** — le `code` (slug du nom à la création, `_` comme
   séparateur) n'est jamais modifié par un renommage : il sert de clé aux cases
   à cocher des dépôts déjà enregistrés (`pressing_depot_lignes.options`).
3. **Prix de base conservé** — `prestations.prix` reste le prix par défaut. Un
   tarif sans ligne dans la grille se comporte exactement comme avant.
4. **Calcul à la ligne de dépôt** — le prix d'une ligne est la **somme** des
   prix des catégories cochées ; si aucune catégorie cochée n'a de prix dans la
   grille, le prix de base s'applique. Le champ « Prix unitaire » reste
   modifiable pour les cas particuliers (remise, tache…).
5. **Garde-fous** — une catégorie utilisée par au moins un prix ne peut pas être
   supprimée ; il reste toujours au moins une catégorie active ; une catégorie
   désactivée n'apparaît plus dans le formulaire de dépôt mais reste lisible sur
   les dépôts existants.
6. **Libellés** — l'affichage des options d'une ligne (`options_libelle`) lit
   d'abord les catégories de l'établissement, puis la liste historique, pour que
   les catégories personnalisées s'affichent correctement sur les tickets.

La page Tarifs reprend l'ergonomie de la page Formules du module Lavage :
bouton **« Nouveau tarif »** (formulaire replié au chargement), bloc
**« Catégories de prestation »** pour la gestion des catégories, liste des
tarifs avec Modifier / Désactiver-Activer / Supprimer, et modale de
confirmation maison pour les suppressions.

### 5.6.2. Codes de réduction et avoirs

Un dépôt peut être soldé en tout ou partie par un **code de réduction** ou un
**avoir client** (module « Remises & Avoirs »), comme en caisse :

- champ « Code de réduction ou avoir » dans la carte *Encaissement* du
  formulaire de dépôt, avec bouton **Appliquer** (vérification immédiate) et
  **Retirer** ;
- la remise est **toujours recalculée côté serveur** : un montant fixe, un
  pourcentage ou son plafond, un minimum d'achat, une date de validité, un
  quota d'utilisation et une éventuelle réservation client sont contrôlés avec
  les mêmes règles qu'en caisse (`CodeReduction::validerPourTotal`) ;
- `pressing_depots.remise` conserve la remise et `code_reduction_id` le code.
  `montant_total` devient le **net à payer** (somme des lignes − remise) ;
  `montant_brut` reste accessible pour l'affichage et le ticket ;
- une **utilisation** est tracée dans `code_reduction_utilisations`
  (`pressing_depot_id`, puis `vente_id` dès le premier encaissement),
  `nb_utilisations` est incrémenté et l'avoir lié passe de `emis` à `utilise` ;
- **annulation du dépôt** : l'utilisation est supprimée, le compteur
  redescend et l'avoir redevient `emis` — le code est réutilisable.

L'écran de vérification `POST dashboard/pressing/depots/verifier-code`
(`dashboard.pressing.depots.code-reduction`) est propre au module : il ne
dépend pas de la feature de plan `caisse_code_promo`, un pressing peut donc
utiliser un avoir même si la caisse n'est pas activée.

### 5.7. Statistiques

- dépôts en cours, prêts, retraits du jour, impayés ;
- pièces traitées ;
- recette du jour et du mois (à partir des ventes rattachées) ;
- répartition par type de pièce ;
- évolution mensuelle.

### 5.8. Notifications

Lorsqu'un dépôt passe au statut `pret`, si le client possède une adresse
e-mail, un e-mail `PressingDepotPret` lui est envoyé. Les canaux SMS / WhatsApp
pourront être ajoutés ultérieurement sans changer le module.

### 5.9. Fiche client

La fiche client existante affiche les dépôts pressing dans la timeline
d'activité, uniquement si le module est actif.

---

## 6. Modèle de données

### 6.1. `etablissement_types`

| Colonne | Type | Description |
|---|---|---|
| `module_metier` | string(50) nullable | Code du module (`pressing`, …) |

### 6.2. `pressing_depots`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `institut_id` | uuid | établissement |
| `client_id` | uuid nullable | client |
| `user_id` | uuid | utilisateur ayant créé le dépôt |
| `numero` | string(30) | `P-YYMMDD-XXXX`, unique par établissement |
| `code_retrait` | string(12) nullable | code court de retrait |
| `statut` | string(20) | `depose`, `en_traitement`, `pret`, `retire`, `annule` |
| `statut_paiement` | string(20) | `impaye`, `partiel`, `paye` |
| `date_depot` | timestamp | date de dépôt |
| `date_retrait_prevue` | date nullable | date promise |
| `retire_le` | timestamp nullable | date réelle de retrait |
| `montant_total` | integer | total calculé |
| `montant_paye` | integer | total encaissé |
| `remise` | integer | montant déduit par un code de réduction / avoir |
| `code_reduction_id` | uuid nullable | code appliqué (`codes_reduction`) |
| `notes` | text nullable | notes |
| `annule_le` | timestamp nullable | date d'annulation |
| `annule_par` | uuid nullable | auteur de l'annulation |
| `motif_annulation` | string nullable | motif |
| `timestamps`, `softDeletes` | | |

Index : `(institut_id, statut)`, `(institut_id, date_retrait_prevue)`,
`(client_id)`, unique `(institut_id, numero)`.

### 6.3. `pressing_depot_lignes`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `depot_id` | uuid | dépôt |
| `prestation_id` | uuid nullable | tarif utilisé |
| `designation` | string(150) | libellé de la pièce |
| `type_piece` | string(50) nullable | chemise, costume, couette… |
| `quantite` | integer | quantité |
| `quantite_retiree` | integer | quantité déjà remise au client (défaut 0) |
| `prix_unitaire` | integer | prix unitaire |
| `sous_total` | integer | quantité × prix |
| `options` | json nullable | lavage, séchage, repassage, détachage |
| `observations` | text nullable | remarques |
| `timestamps` | | |

### 6.3.1. `pressing_categories_tarif`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `institut_id` | uuid | établissement |
| `nom` | string(50) | libellé affiché (« Lavage », « Repassage »…) |
| `code` | string(30) | clé technique stable (`lavage`, `repassage`…) |
| `prix` | integer | prix unitaire par défaut du service (0 = prix libre) |
| `position` | integer | ordre d'affichage |
| `actif` | boolean | présent dans le formulaire de dépôt |
| `timestamps`, `softDeletes` | | |

Contraintes : unique `(institut_id, code)` et `(institut_id, nom)`, index
`(institut_id, actif)`.

### 6.3.2. `pressing_tarif_prix`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `prestation_id` | uuid | tarif pressing |
| `categorie_tarif_id` | uuid | catégorie de prestation |
| `prix` | integer | prix pour cette catégorie |
| `timestamps` | | |

Contraintes : unique `(prestation_id, categorie_tarif_id)`, suppression en
cascade avec la prestation ou la catégorie.

### 6.4. `pressing_depot_retraits`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `depot_id` | uuid | dépôt |
| `user_id` | uuid nullable | auteur du retrait |
| `lignes` | json | détail des quantités retirées |
| `commentaire` | text nullable | commentaire |
| `timestamps` | | |

### 6.5. `pressing_depot_statuts`

| Colonne | Type | Description |
|---|---|---|
| `id` | uuid | clé primaire |
| `depot_id` | uuid | dépôt |
| `statut` | string(20) | nouveau statut |
| `user_id` | uuid nullable | auteur |
| `commentaire` | text nullable | commentaire |
| `timestamps` | | |

### 6.6. `ventes.pressing_depot_id`

Colonne nullable + index + clé étrangère `nullOnDelete`. Permet de retrouver
tous les encaissements d'un dépôt sans créer un système de paiement parallèle.

---

## 7. Flux techniques

### 7.1. Création d'un dépôt

1. Validation serveur (`StorePressingDepotRequest`) :
   - client facultatif ;
   - au moins une ligne ;
   - quantité ≥ 1, prix ≥ 0 ;
   - date de retrait facultative.
2. `PressingService::creerDepot()` dans une transaction :
   - génération du numéro et du code de retrait ;
   - création du dépôt ;
   - création des lignes : le prix laissé vide est composé par
     `App\Support\TarificationPressing::prixUnitaire()` (grille de l'article,
     puis prix par défaut des services cochés, puis prix de base) ;
   - calcul du total ;
   - encaissement initial éventuel.
3. Redirection vers la fiche du dépôt avec message de succès.

### 7.2. Encaissement

`PressingService::encaisser()` dans une transaction :

1. vérifie que le montant est > 0 et ≤ reste à payer ;
2. crée une `Vente` (`mode_paiement`, `total = montant`,
   `montant_paye = montant`, `pressing_depot_id`) ;
3. crée une `VenteItem` de type `libre` ;
4. met à jour `montant_paye` et `statut_paiement` du dépôt ;
5. purge le cache du ticket PDF et le cache du tableau de bord.

### 7.3. Changement de statut

`PressingService::changerStatut()` :

1. vérifie la transition autorisée (`depose → en_traitement → pret`) ;
2. met à jour le dépôt ;
3. ajoute une ligne d'historique ;
4. si le nouveau statut est `pret` et que le client a un e-mail, envoie
   `PressingDepotPret` ;
5. purge le cache PDF.

Le passage à `retire` ou `partiellement_retire` ne passe pas par cette
méthode : il est réservé à `retirerPartiellement()`.

### 7.4. Retrait total ou partiel

`PressingService::retirerPartiellement()` :

1. vérifie que le dépôt est `pret` ou `partiellement_retire` ;
2. vérifie chaque ligne sélectionnée et sa quantité restante ;
3. incrémente `quantite_retiree` sur les lignes ;
4. enregistre `pressing_depot_retraits` ;
5. passe le dépôt en `partiellement_retire`, ou `retire` si tout est retiré ;
6. ajoute l'historique, purge le cache PDF et les caches du tableau de bord.

### 7.5. Annulation

`PressingService::annuler()` :

1. vérifie que le dépôt n'est pas déjà retiré ou annulé ;
2. refuse l'annulation si des articles ont déjà été retirés ;
3. pour chaque vente rattachée, crée un avoir via `AvoirService` et annule la
   vente ;
4. passe le dépôt en `annule` avec auteur / date / motif ;
5. ajoute l'historique.

---

## 8. Intégration avec l'existant

| Brique existante | Utilisation |
|---|---|
| `Client` | relation `pressingDepots()` |
| `Vente` / `VenteItem` | encaissements et rapports |
| `Prestation` / `CategoriePrestation` | tarifs |
| `AvoirService` | annulation avec paiement |
| `TicketPdfService` (modèle) | cache PDF du ticket pressing |
| `BelongsToInstitut` / `InstitutScope` | multi-tenant |
| `Auditable`, `EnregistreActivite` | traçabilité |
| `NotificationService` / `Mail` | notification de disponibilité |
| `layouts.dashboard` | menu |
| `DashboardController` | widget |

---

## 9. Procédure technique d'implémentation

### Étape 1 — Socle

1. Migration `add_module_metier_to_etablissement_types`.
2. `config/modules-metier.php`.
3. `EtablissementType` : `module_metier` fillable, helpers.
4. `Institut::moduleMetier()`, `Institut::aModule()`.
5. `User::aModule()`.
6. Middleware `RequireModuleMetier` + alias `module`.
7. Menu conditionnel dans `layouts/dashboard.blade.php`.
8. Formulaire admin des types (création / édition).
9. Seeder mis à jour.

### Étape 2 — Modèle pressing

1. Migrations `pressing_depots`, `pressing_depot_lignes`,
   `pressing_depot_statuts`.
2. Migration `ventes.pressing_depot_id`.
3. Migration `add_retrait_partiel_to_pressing_tables`
   (`quantite_retiree`, `pressing_depot_retraits`).
4. Migrations `add_pressing_categories_tarif` (`pressing_categories_tarif`,
   `pressing_tarif_prix`, reprise des quatre catégories historiques) puis
   `add_prix_to_pressing_categories_tarif` (prix par défaut du service),
   puis `add_remise_to_pressing_depots` (remise, code appliqué et lien
   `code_reduction_utilisations.pressing_depot_id`).
5. Modèles `PressingDepot`, `PressingDepotLigne`, `PressingDepotStatut`,
   `PressingDepotRetrait`, `PressingCategorieTarif`, `PressingTarifPrix`.
5. Relations `Vente::pressingDepot()`, `Client::pressingDepots()`,
   `PressingDepot::retraits()`.

### Étape 3 — Services

1. `PressingService` : création, lignes, encaissement, statut, retrait
   partiel/total, annulation.
2. `PressingTicketPdfService` : génération et cache du ticket.
3. `PressingDepotPret` (Mail) + vue e-mail.

### Étape 4 — Contrôleurs et routes

1. `PressingDepotController` (index, create, store, show, statut, retrait,
   paiement, annulation, ticket).
   `PressingCategorieTarifController` (defaut, store, update, toggle, destroy)
   expose les catégories de prestation sous `dashboard.pressing.categories-tarif.*`.
2. `PressingRetraitController` (retraits du jour).
3. `PressingTarifController` (tarifs).
4. `PressingStatistiqueController`.
5. `PressingPublicController` (ticket et suivi signés).
6. Groupe de routes `dashboard.pressing.*` avec middleware `module:pressing`.
7. Route `dashboard.pressing.depots.retrait`.
8. Routes publiques `pressing.*` + exclusion du scope.

### Étape 5 — Vues

1. `dashboard/pressing/depots/index.blade.php`
2. `dashboard/pressing/depots/create.blade.php`
3. `dashboard/pressing/depots/show.blade.php`
4. `dashboard/pressing/retraits.blade.php`
5. `dashboard/pressing/tarifs.blade.php`
6. `dashboard/pressing/statistiques.blade.php`
7. `pdf/pressing-ticket.blade.php`
8. `pressing/suivi.blade.php`
9. Widget dans `dashboard/index.blade.php`
10. Timeline dans `dashboard/clients/show` (contrôleur).

### Étape 6 — Validation

1. `php artisan migrate` sur base de test.
2. Tests de non-régression : un institut sans module ne voit aucun menu et
   reçoit 404 sur les routes pressing.
3. Tests fonctionnels : création, paiement, statut, annulation, ticket.
4. `php artisan test` et `./vendor/bin/pint --test`.

---

## 10. Tests prévus

- **Socle**
  - `Institut::moduleMetier()` renvoie `null` sans colonne / sans association.
  - `User::aModule()` utilise l'établissement actif.
  - Le menu n'affiche pas la section pressing pour un type non associé.
  - Les routes pressing renvoient 404 sans module.
- **Dépôt**
  - Création avec lignes et calcul du total.
  - Numéro unique par établissement.
  - Transition de statut valide / invalide.
  - Encaissement total et partiel.
  - Retrait partiel : quantités mises à jour, statut `partiellement_retire`,
    historique `pressing_depot_retraits`.
  - Retrait du reste : passage à `retire` et `retire_le`.
  - Quantité de retrait supérieure au reste refusée.
  - Annulation refusée après un retrait partiel.
  - Annulation sans paiement et avec paiement (avoir).
  - Ticket PDF accessible en signé.
- **Recherche**
  - Dépôt retrouvé par code de retrait, insensible à la casse.
  - Aucun résultat pressing pour un établissement sans module.
- **Tarifs par catégorie** (`tests/Feature/Pressing/PressingTarifCategorieTest.php`)
  - Les quatre catégories standard sont créées en un clic (idempotent).
  - La grille de prix est enregistrée avec le tarif ; un champ vidé supprime la
    ligne et le tarif retombe sur son prix de base.
  - La page Tarifs affiche le bouton « Nouveau tarif », le panneau replié, le
    bloc catégories, la grille et les actions Modifier / Désactiver / Supprimer.
  - Renommage d'une catégorie sans changer son code, désactivation, suppression.
  - Une catégorie utilisée par un prix ne peut pas être supprimée.
  - Le formulaire de dépôt lit les catégories de l'établissement (aucune liste
    figée) et embarque la grille de prix.
  - Un dépôt conserve les catégories cochées et affiche leurs libellés, y
    compris pour une catégorie personnalisée.
  - Un service porte un prix par défaut modifiable, affiché sur la page Tarifs.
  - Prix d'une ligne = somme des services cochés (1 000 + 200 = 1 200).
  - La grille de l'article prime sur le prix par défaut du service.
  - Sans service valorisé, le prix de base de l'article s'applique (× quantité).
  - Un prix saisi à la main prime sur le calcul.
  - Le formulaire prévient quand aucun service n'a de prix.
- **Remise / avoir** (`tests/Feature/Pressing/PressingRemiseTest.php`)
  - Un avoir en montant fixe réduit le total ; un code en pourcentage aussi.
  - Code inconnu → erreur de champ, aucun dépôt créé.
  - Code réservé à un client refusé sur un dépôt anonyme, accepté sinon.
  - Avoir lié : passage `emis` → `utilise`.
  - Encaissement supérieur au total remisé refusé.
  - Utilisation rattachée à la vente du premier encaissement.
  - Annulation : compteur décrémenté, historique retiré, avoir rendu.
  - Dépôt sans code : remise 0 (non-régression).
  - Endpoint de vérification (remise, plafond, code invalide en 422).
  - Champ présent dans le formulaire, remise affichée sur la fiche.
- **Non-régression**
  - Un institut `salon_coiffure` continue d'accéder à ses routes existantes.
  - Le dashboard ne contient pas de bloc pressing.
  - Un établissement sans catégorie en base retombe sur la liste historique.

---

## 11. Exploitation

### Activer le module pour un type existant

1. Se connecter en super admin.
2. Ouvrir **Types d'établissements**.
3. Modifier le type « Pressing / Laverie ».
4. Choisir le module « Pressing / Laverie ».
5. Enregistrer.

Les établissements de ce type voient immédiatement la section pressing.

### Changer le type d'un établissement

Le menu s'adapte. Les données pressing existantes ne sont jamais supprimées.
Si l'établissement repasse au type pressing, il retrouve ses dépôts.

### Désactiver un module

Dans `config/modules-metier.php`, passer `actif` à `false`. Les routes
répondent 404 et le menu disparaît, sans migration ni perte de données.

---

## 12. Limites et évolutions

- Paiement Mobile Money en ligne pour le pressing : réutiliser les passerelles
  existantes (`PaymentGatewayManager`) dans un lot ultérieur.
- SMS / WhatsApp automatique : brancher un fournisseur dans
  `PressingService::changerStatut()`.
- Étiquettes / QR par pièce : le champ `code_retrait` et les lignes sont prêts
  pour une impression d'étiquettes.

---

## 13. Déploiement sur l'hébergement LWS (cPanel)

### Règle importante : Node.js n'est pas installé sur le serveur

L'hébergement LWS cPanel ne dispose pas de Node.js. Il est donc **interdit**
d'exécuter `npm run build` sur le serveur.

Le build doit être fait **en local**, puis les fichiers générés dans
`public/build/` doivent être commités et poussés avec le reste du code.

```bash
# En local, avant de commit
npm run build
git add public/build
git commit -m "Build frontend — module pressing"
git push origin main
```

Le serveur ne reçoit que le résultat déjà compilé.

### Commande de déploiement (une seule ligne)

À exécuter en SSH après le push :

```bash
cd ~/maelya && git pull origin main && php artisan migrate --force && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan queue:restart
```

Détail des étapes :

| Commande | Pourquoi |
|---|---|
| `git pull origin main` | récupère le code ET le build `public/build` déjà compilé |
| `php artisan migrate --force` | crée les tables pressing, `pressing_depot_retraits`, et ajoute `module_metier`, `ventes.pressing_depot_id` et `quantite_retiree` |
| `php artisan optimize:clear` | vide **tous** les caches (config, routes, vues, events) — indispensable : vider avant de re-cacher évite qu'un cache de routes périmé masque les nouvelles routes |
| `php artisan config:cache` | recharge `config/modules-metier.php` |
| `php artisan route:cache` | enregistre les nouvelles routes `dashboard.pressing.*` et `pressing.*` |
| `php artisan queue:restart` | redémarre les workers pour prendre en compte le nouveau Mail `PressingDepotPret` |

### Après le déploiement

1. Vérifier que la page **Tableau de bord** d'un établissement pressing affiche
   la section « Pressing / Laverie ».
2. Vérifier qu'un établissement non pressing n'affiche **aucune** section
   pressing et que `https://…/dashboard/pressing/depots` renvoie bien 404.
3. Créer un dépôt de test, encaisser un acompte, passer le statut à « Prêt »,
   puis vérifier le ticket PDF et la page de suivi.

### Si le build n'est pas commité

Sans `public/build` à jour, les nouveaux écrans s'afficheront sans les classes
Tailwind récentes (mise en page dégradée). Le serveur ne pouvant pas compiler,
il faut toujours penser à :

```bash
npm run build
git add public/build
```
