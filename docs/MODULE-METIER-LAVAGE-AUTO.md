# Couche « modules métier » — Lavage auto

> Document de conception et de mise en œuvre.
> Créé le 04/12/2026 — préalable à l'implémentation.

---

## 1. Objectif

Maëlya Gestion est une application généraliste : caisse, clients, rendez-vous,
stocks, finances, boutique. Certains métiers ont besoin de fonctionnalités
supplémentaires qui n'ont de sens **que pour eux**.

Le premier module métier implémenté est **Pressing / Laverie** (pièces
déposées, retirées, encaissées). Le deuxième est **Lavage auto** : il traite
une activité de service rapide, centrée sur le **véhicule** et la **formule**
achetée, et non sur un dépôt à retirer.

Le module apporte :

- une **caisse rapide par formule de lavage**, en espèces, Mobile Money ou
  carte ;
- des **carnets de lavages** (abonnements) payés d'avance, avec solde restant ;
- une **fiche véhicule** : plaque, marque, modèle, historique des passages ;
- le **suivi de la production par employé** (laveur) ;
- la **file d'attente** du jour (véhicules à laver / en cours) ;
- la **recette du jour et du mois** en temps réel ;
- un **ticket** et une page de **suivi public** par lien signé.

Le module s'appuie sur la couche « modules métier » conçue pour le pressing :
association `type d'établissement → module`, middleware `module:lavage_auto`,
menu injecté dans la sidebar et dans la barre mobile. Aucun écran existant
n'est modifié dans son fonctionnement.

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
| Salon de coiffure en Premium | oui | non | aucun écran lavage |
| Lavage auto en essai gratuit | oui (essai = `*`) | oui | écrans lavage accessibles |
| Lavage auto dont le plan n'inclut pas une option avancée | non | oui | écrans de base, option verrouillée |

Le module est donc **activé par le type d'établissement**, pas par le plan.
Une feature optionnelle peut être associée au module pour les fonctions
avancées, via la clé `feature` du registre (aujourd'hui `null` : aucune
restriction de plan sur le lavage auto).

### 2.1. Pressing et lavage auto : deux modules, deux logiques

| Module | Objet suivi | Statuts clés | Unité facturée |
|---|---|---|---|
| `pressing` | pièces déposées | déposé → en traitement → prêt → retiré | pièce / prestation |
| `lavage_auto` | véhicule (plaque) | en attente → en cours → terminé | formule de lavage |

Un même propriétaire peut gérer un pressing et un lavage auto : ce sont deux
établissements distincts, chacun avec son type, donc son module.

---

## 3. Non-régression : règle absolue

L'application est en production. L'ajout de cette couche ne doit **rien**
casser pour les établissements qui n'ont pas le module.

1. **Aucune table existante n'est modifiée en profondeur.** Seules deux
   colonnes nullables sont ajoutées à `ventes` : `lavage_passage_id` et
   `lavage_abonnement_id` (même principe que `pressing_depot_id`).
2. **Aucune route existante n'est renommée ou supprimée.** Les routes du
   module vivent sous le préfixe `/dashboard/lavage` et le nom
   `dashboard.lavage.*`.
3. **Le module est résolu par type** (`Institut::moduleMetier()`). Si les
   tables du module n'existent pas — cas d'un code déployé avant migration —
   le module est considéré indisponible : menu masqué, routes en 404, aucune
   requête sur des tables absentes.
4. Si l'établissement n'a pas de module **valide et actif**, tout fonctionne
   comme avant : caisse, clients, rendez-vous, stocks, finances, boutique.
5. Les écrans génériques (tableau de bord, fiche client, recherche globale)
   ne chargent des données de lavage que derrière un test
   `aModule('lavage_auto')` **et** `Schema::hasTable(...)`.
6. Changer d'établissement depuis une page du module ne produit pas de 404
   brutal : le handler d'exceptions renvoie vers le tableau de bord.

---

## 4. Fonctionnement de la couche

### 4.1. Association type → module

La table `etablissement_types` porte une colonne `module_metier` (ajoutée par
la migration du module pressing). Le code `lavage_auto` y est rattaché :

- par migration, pour les installations existantes ;
- par `EtablissementTypeSeeder`, pour les installations neuves ;
- manuellement, par le super admin, depuis *Types d'établissements*.

Le libellé humain du type reste « Lavage auto ».

### 4.2. Résolution

`Institut::moduleMetier()` :

1. lit le type de l'**établissement actif** (`auth()->user()->institutActif`,
   et non `institut`, pour gérer le multi-établissements) ;
2. lit `module_metier` du type (mise en cache `etablissement_type_modules`) ;
3. vérifie que `config('modules-metier.lavage_auto.actif')` est vrai ;
4. vérifie l'existence des tables déclarées dans `tables`
   (`lavage_passages`, `lavage_abonnements`) ;
5. renvoie `null` dès qu'une condition échoue → aucune régression.

`User::aModule('lavage_auto')` encapsule cet appel.

### 4.3. Middleware

```php
Route::prefix('lavage')->name('lavage.')->middleware('module:lavage_auto')
```

`RequireModuleMetier` :

- module inconnu, inactif, ou tables absentes → `abort(404)` ;
- visiteur non connecté → redirection `login` ;
- feature optionnelle non incluse → redirection d'upgrade (non utilisée ici).

Après un changement d'établissement, un 404 sur la page rechargée est
transformé en redirection vers le tableau de bord (flash `institut_switch`).

### 4.4. Menu

Le registre `config/modules-metier.php` décrit le module :

| Entrée | Route | Rôles | Libellé mobile |
|---|---|---|---|
| Lavages | `dashboard.lavage.passages.index` | admin, gérant, employé | Lavages |
| File d'attente | `dashboard.lavage.file` | admin, gérant, employé | File |
| Carnets | `dashboard.lavage.abonnements.index` | admin, gérant, employé | Carnets |
| Formules | `dashboard.lavage.formules` | admin, gérant | Formules |
| Statistiques | `dashboard.lavage.statistiques` | admin, gérant | Stats |

La sidebar affiche le bloc « 🚿 Lavage auto » mis en avant (carte bordée),
avec un badge sur *File d'attente* (nombre de véhicules en attente ou en
cours aujourd'hui, mis en cache une minute).

La **barre mobile** conserve le bouton *Accueil* (tableau de bord) et reprend
les **4 premières** entrées accessibles du module : la barre générique
(Clients / Caisse / Finances / Réglages) n'apparaît que sans module.

### 4.5. Tableau de bord

`DashboardController@index` expose `$lavageStats` (uniquement si le module est
actif et les tables présentes) :

- en attente, en cours, terminés du jour, impayés ;
- recette du jour (ventes portant un `lavage_passage_id` ou un
  `lavage_abonnement_id`).

Le widget « 🚿 Lavage auto » affiche ces cinq indicateurs avec deux accès
rapides : *Nouveau lavage* et *File d'attente*.

---

## 5. Fonctionnalités du module

### 5.1. Lavages (passages)

Un **passage** = un véhicule lavé une fois. Il porte :

- le véhicule (`vehicule_id`) ;
- le client (`client_id`, facultatif : client de passage possible) ;
- le caissier (`user_id`) et le **laveur** (`employe_id`) ;
- une ou plusieurs **formules** (lignes) ;
- le statut : `en_attente`, `en_cours`, `termine`, `annule` ;
- le statut de paiement : `impaye`, `partiel`, `paye` ;
- `numero` (`L-YYMMDD-0001`, unique par établissement) et `code_suivi`
  (6 caractères, ex. `K7M2QP`) ;
- `date_passage`, `termine_le`, montants, notes.

**Écran Liste** `/dashboard/lavage/lavages` :

- 5 compteurs : en attente, en cours, terminés du jour, recette du jour,
  impayés ;
- recherche : numéro, code de suivi, plaque, client ;
- filtres : statut, date ;
- tableau desktop + cartes mobile, badge de statut et de paiement
  (« Carnet » quand le lavage a été prépayé).

**Écran Nouveau lavage** `/dashboard/lavage/lavages/creer` :

- recherche de client existant (ou client de passage nom + téléphone, masqués
  dès qu'un client est sélectionné) ;
- **recherche de véhicule par plaque** : les résultats proposent la fiche
  existante et, le cas échéant, le **carnet utilisable** (solde affiché) ;
- champ plaque libre : la fiche véhicule est créée automatiquement ;
- type / marque / modèle / couleur ;
- lignes de formules (une formule déjà choisie n'est plus proposée dans les
  autres lignes), quantités, total calculé en direct ;
- laveur affecté, notes ;
- encaissement immédiat optionnel (montant + mode), désactivé si un carnet
  est utilisé ;
- bouton « + Ajouter une ligne » placé sous la dernière ligne, à droite.

**Écran Fiche** `/dashboard/lavage/lavages/{passage}` :

- stepper de statut, véhicule, client, laveur, carnet éventuel ;
- lignes et totaux (payé / reste à payer) ;
- actions : *Démarrer le lavage* (statut `en_cours` + laveur), *Marquer
  terminé*, *Annuler* ;
- encaissement du solde si reste à payer ;
- **Imprimer** le ticket (impression directe) et **Lien de suivi** ;
- historique des statuts.

### 5.2. Statuts

```
en_attente → en_cours → termine
```

- `changerStatut()` n'autorise que ces deux transitions ; tout saut ou retour
  en arrière est refusé avec un message (`InvalidArgumentException`).
- `termine` renseigne `termine_le` : c'est cette date qui alimente la
  production par employé.
- Le laveur peut être affecté à l'ouverture du cycle (`employe_id` du
  formulaire) ou au démarrage ; un employé qui démarre un lavage non affecté
  devient automatiquement le laveur.
- `annule` n'est atteignable que par `annuler()` (§ 7.5).
- Chaque changement écrit une ligne dans `lavage_passage_statuts`.

### 5.3. Paiements

- `montant_total` est toujours recalculé côté serveur depuis les lignes ;
- `montant_paye` progresse à chaque encaissement ;
- `statut_paiement` est dérivé : `impaye` (0), `partiel`, `paye` (≥ total) ;
- **chaque encaissement crée une `Vente` réelle** (`statut = validee`) avec
  `lavage_passage_id` et une ligne `type = libre` : la caisse, les rapports
  financiers, les exports et les tickets PDF existants restent cohérents ;
- modes : `cash`, `mobile_money`, `carte` (colonnes `montant_cash`,
  `montant_mobile`, `montant_carte` renseignées).

### 5.4. Carnets de lavages (abonnements)

Un **carnet** est un lot de `nb_lavages` lavages payé d'avance, rattaché à un
**véhicule** (obligatoire) et éventuellement à un client et à une formule.

- **Vente du carnet** : `POST /dashboard/lavage/carnets` → crée
  `lavage_abonnements` + une `Vente` du pack (`lavage_abonnement_id`) + le
  lien `abonnement.vente_id`. La recette est reconnue **une seule fois**, à
  l'achat.
- **Consommation** : à la création d'un lavage, si un carnet utilisable est
  choisi, le lavage passe `paye` (`montant_paye = montant_total`),
  `lavages_utilises` est incrémenté et une ligne
  `lavage_abonnement_utilisations` est écrite. **Aucune vente** n'est créée.
- **Solde** = `nb_lavages - lavages_utilises`. À zéro → statut `epuise`.
- **Utilisable** = statut `actif`, solde > 0, non expiré (`expire_le`).
- **Annulation d'un lavage** consommé → le carnet est **recrédité** et la
  ligne d'utilisation supprimée.
- **Statuts** : `actif`, `suspendu`, `epuise`, `annule`. La suspension est
  réversible et n'efface rien : elle empêche simplement la consommation.
- Écran **Carnets** :
  - en-tête avec le bouton **Nouveau carnet** (le formulaire de vente n'est
    **pas** affiché d'emblée : il s'ouvre au clic et se replie après
    enregistrement ou via *Annuler*) ;
  - 4 compteurs (carnets actifs, lavages restants, vendus ce mois, CA
    carnets du mois) ;
  - recherche (plaque, client, libellé) et filtre par statut ;
  - liste desktop (carnet, véhicule, client, solde avec jauge, prix, statut,
    actions) et cartes équivalentes sur mobile ;
  - **actions par ligne** : *Modifier* (modale : libellé, nombre de lavages,
    formule, date d'expiration), *Désactiver* / *Activer*, *Supprimer* ;
  - fiche détaillée avec l'historique des consommations et *Annuler le carnet*.

Règles des actions de ligne :

| Action | Autorisée quand | Effet |
|---|---|---|
| Modifier | toujours | `nb_lavages` ne peut pas descendre sous `lavages_utilises` ; un carnet épuisé qui regagne des lavages repasse `actif`. Le véhicule, le client et le prix d'achat ne sont pas modifiables (déjà engagés). |
| Désactiver / Activer | statut `actif` ou `suspendu` | bascule `actif` ↔ `suspendu`. La réactivation est refusée si le solde est nul ou si le carnet est expiré. |
| Supprimer | `lavages_utilises = 0` | suppression logique (soft delete). Un carnet déjà consommé doit être **annulé**, pour conserver l'historique. |
| Annuler (fiche) | statut ≠ `annule` | statut `annule`, aucune consommation possible ensuite. |

#### 5.4.1. Fiche carnet imprimable et lien de suivi client

La **fiche carnet** est un document A4 généré à la demande
(`LavageCarnetPdfService`, vue `pdf/lavage-carnet.blade.php`) :

- en-tête de l'établissement (logo, nom, coordonnées) et date d'édition ;
- identité du carnet : formule, client, véhicule, date d'achat, validité,
  statut ;
- compte de lavages : restants, utilisés, total, prix payé ;
- **historique complet de consommation** : date, ticket, formule, laveur,
  valeur du lavage ;
- rappel du solde restant en pied de document.

Elle s'imprime depuis la fiche carnet avec le même mécanisme que les tickets
(`printButton()` → `printPDF()` : iframe sur poste de travail, partage natif
du PDF sur mobile) : `GET dashboard/lavage/carnets/{abonnement}/fiche`
(`dashboard.lavage.abonnements.fiche`). Le PDF est régénéré à chaque demande —
un carnet change à chaque lavage consommé, un cache serait périmé.

Le **lien de suivi** public permet au client de consulter son carnet sans
compte : `GET /lavage/carnet/{abonnement}` (`lavage.carnet.public`), protégé
par une **URL signée** et un `throttle:60,1`. La page (`lavage/carnet-suivi`)
affiche le solde restant, la validité et l'historique des lavages.

Sur la fiche carnet, deux actions :

| Action | Comportement |
|---|---|
| **Partager le lien** | feuille de partage native (`navigator.share`) — WhatsApp, SMS, e-mail… — avec repli sur la copie dans le presse-papiers. Le lien est aussi affiché en clair (sélectionnable). |
| **Envoyer le lien** | `POST dashboard/lavage/carnets/{abonnement}/envoyer-lien` envoie le mailable `LavageCarnetSuivi` à l'adresse saisie. L'adresse est mémorisée sur la fiche client si elle y était vide, pour pré-remplir le prochain envoi. Un échec d'envoi remonte un message d'erreur, jamais une exception. |

Le mail est synchrone : l'hébergement LWS n'exécute pas de worker de queue par
défaut.

### 5.5. Véhicules

- La **plaque est la clé métier**, normalisée (majuscules, sans espaces) :
  `ab 123 cd` et `AB123CD` désignent le même véhicule.
- Unicité par établissement (`institut_id` + `plaque`).
- Champs : marque, modèle, couleur, type (`citadine`, `berline`, `suv`,
  `utilitaire`, `moto`, `autre`).
- Création à la volée depuis le formulaire de lavage ou de carnet ; un
  véhicule existant est enrichi (marque/modèle/couleur) et rattaché au client
  s'il était anonyme.
- L'endpoint `dashboard.lavage.vehicules.recherche` renvoie plaque,
  description, client et carnet utilisable — c'est lui qui alimente le
  formulaire.

### 5.5.2. Écran « Véhicules » (corriger / archiver / supprimer)

La fiche naît de la plaque saisie au comptoir, ou peut être créée à l'avance
depuis l'écran. `/dashboard/lavage/vehicules` (menu du module) permet de la
gérer :

- **Nouveau véhicule** : panneau replié (ouvert au clic) — plaque (masque),
  catégorie, **client par autocomplétion** (nom ou téléphone, même sélecteur
  qu'au comptoir), marque, modèle, couleur, notes. La fiche est ensuite
  proposée automatiquement au comptoir dès la saisie de la plaque ;
- **liste** avec recherche (plaque, marque, modèle), filtre actif / archivé,
  compteurs (véhicules suivis, actifs, avec carnet actif, sans client) et
  colonnes : véhicule, catégorie, client, nombre de lavages, dernier passage,
  carnets, statut ;
- **Modifier** (modale) : plaque, catégorie, client, marque, modèle, couleur,
  notes. La plaque est revalidée (masque + unicité par établissement) ; la
  corriger ne détache **pas** les lavages déjà enregistrés (même identifiant) ;
- **Archiver / Réactiver** : `actif = false`. Le véhicule n'est plus proposé
  au comptoir, son historique et ses carnets restent consultables ;
- **Supprimer** : suppression logique, uniquement si **aucun** lavage ni
  carnet n'y est rattaché (réservé à `admin`/`gerant`). Sinon la réponse invite
  à archiver.

Accès : tous les rôles peuvent consulter et corriger (utile au comptoir),
seule la suppression est réservée à l'admin / gérant.

### 5.5.1. Immatriculations ivoiriennes (masque et affichage)

La plaque est saisie avec un **masque** et affichée sous une forme lisible,
tandis que le stockage reste normalisé (majuscules, sans séparateur) pour
l'unicité et la recherche.

| Type | Saisie / affichage | Stockage |
|---|---|---|
| Civile, nouveau format (2023) | `AB-123-CD` (+ `-01`) | `AB123CD` |
| Civile, ancien format | `4550-EG-01` | `4550EG01` |
| Gouvernementale | `D-10-700` | `D10700` |
| Diplomatique / consulaire | `135-CMD-01`, `413-CD-519`, `128-CC-29` | `135CMD01`… |
| Coopération / étudiants | `128-TT-29`, `128-TTA-29`, `128-TTE-29` | `128TT29`… |
| Institution internationale | `BAD-0000` | `BAD0000` |
| Provisoire / vente | `W-1234`, `WW-1234` | `W1234`… |
| Temporaire IT | `123-IT-01` | `123IT01` |

- **Masque** : `resources/js/plaque.js` (majuscules, caractères autorisés,
  tirets automatiques, curseur conservé). Attaché aux champs portant
  `data-plaque` (nouveau lavage, nouveau carnet). Aucune validation
  bloquante : une plaque non reconnue reste acceptée telle quelle.
- **Formatage serveur** : `App\Support\PlaqueCiv::normaliser()` /
  `formater()`, utilisés par le modèle (`saving`), le service, la recherche
  et l'affichage (`plaque_formatee`).
- **Recherche** : la saisie formatée (`AB-123`) est normalisée avant la
  requête, donc elle retrouve `AB123CD`.
- **Affichage** : listes, fiche, file d'attente, carnets, ticket PDF, page de
  suivi publique et fiche client utilisent `plaque_formatee`.

### 5.6. Catégories de véhicule et tarification

Le prix d'une formule **dépend du véhicule** : un lavage extérieur ne coûte
pas le même prix pour un petit véhicule et pour un 4x4.

**Catégories de véhicule** (`lavage_categories_vehicules`) : liste
**configurable par établissement**. Liste de référence (créée par migration et
par le seeder) :

| # | Catégorie | # | Catégorie |
|---|---|---|---|
| 1 | Berline | 7 | Minibus |
| 2 | Citadine | 8 | Minicar |
| 3 | SUV/4x4 | 9 | Moto |
| 4 | Pick-up | 10 | Scooter |
| 5 | Fourgonnette | 11 | Tricycle motorisé |
| 6 | Fourgon | | |

Gérées depuis l'écran **Formules**, bloc « Catégories de véhicule » :

- ajout d'une catégorie, renommage inline, activation / désactivation,
  suppression (refusée si un véhicule ou un prix l'utilise) ;
- au moins une catégorie doit rester active ;
- bouton « Créer les catégories standard » quand la liste est vide.

**Grille de prix** (`lavage_formule_prix`) : une ligne par couple
`(formule, catégorie)`. La formule conserve un **prix de base** qui sert de
repli pour toute catégorie sans tarif explicite.

```
prix appliqué = grille[formule][catégorie du véhicule]
                ?? prix de base de la formule
```

> **Reprise des anciennes catégories** : la migration
> `2026_12_07_000002` renomme les libellés de la première version
> (`Petit véhicule → Citadine`, `4x4 / SUV → SUV/4x4`,
> `Utilitaire → Fourgon`, `Moto / Tricycle → Moto`) — les véhicules et les
> prix suivent, car ils pointent sur l'identifiant — puis ajoute les
> catégories manquantes. Une catégorie déjà utilisée n'est jamais supprimée.

Déroulé au comptoir :

1. le caissier sélectionne le véhicule (recherche par plaque) ou saisit la
   plaque ; la **catégorie du véhicule** est reprise de la fiche (elle prime
   sur toute saisie du formulaire) ;
2. à défaut de fiche, la catégorie se choisit dans le formulaire ;
3. dès que la formule et la catégorie sont connues, le prix de la ligne est
   calculé et affiché ;
4. le **serveur recalcule** ce prix : la valeur envoyée par le navigateur est
   ignorée, sauf pour un **admin / gérant** qui peut l'ajuster au comptoir
   (geste commercial, véhicule très sale…). Un employé ne peut pas modifier
   le prix.

Sans catégorie (aucune créée), le module se comporte comme avant : prix de
base pour tous les véhicules.

### 5.7. Formules (tarifs)

Les formules sont des `prestations` rangées dans la catégorie définie par
`config('modules-metier.lavage_auto.categorie_prestation')` (« Lavage auto »).

L'écran `/dashboard/lavage/formules` (admin / gérant) suit la même ergonomie
que la page des carnets :

- en-tête avec le bouton **Nouvelle formule** ; le formulaire de création
  n'est **pas** affiché d'emblée (panneau replié, réouvert en cas d'erreur de
  validation) ;
- **grille de prix par catégorie de véhicule** dans le formulaire de création
  et dans la modale d'édition (champ vide = prix de base, voir § 5.6) ;
- liste desktop (désignation, prix de base, nombre de tarifs véhicule, durée,
  description, statut, actions) et cartes équivalentes sur mobile ;
- **actions par ligne** : *Modifier* (modale : désignation, prix, durée,
  description), *Désactiver* / *Activer*, *Supprimer* ;
- état vide avec un bouton « Créer la première formule ».

La catégorie est créée automatiquement à la première formule, **pour
l'établissement courant** : elle n'apparaît pas dans la caisse d'un autre type
d'établissement. Modifier un prix n'affecte pas les lavages déjà enregistrés
(le prix est recopié sur la ligne du passage).

> Les prix sont toujours relus en base au moment de l'enregistrement d'un
> lavage : le formulaire ne peut pas envoyer un prix falsifié.

### 5.8. File d'attente

`/dashboard/lavage/file` liste les passages **non terminés du jour**, en deux
colonnes :

- **En cours** (avec le laveur et l'heure d'arrivée, bouton *Terminer*) ;
- **À laver** (bouton *Démarrer*).

C'est l'équivalent des « Retraits du jour » du pressing : l'écran que le
personnel garde ouvert au comptoir.

### 5.9. Ticket et suivi public

- `GET /lavage/ticket/{passage}` — lien **signé** : ticket PDF rouleau 80 mm
  (institut, véhicule, client, laveur, formules, totaux, code de suivi).
- `GET /lavage/suivi/{passage}` — lien **signé** : page publique avec
  l'avancement (`en attente`, `en cours`, `terminé`), le véhicule, les
  formules et le reste à payer.
- Les deux routes sont exclues du scope institut (`ROUTES_PUBLIQUES`,
  préfixe `lavage.`) et protégées par `signed` + `throttle`.
- Le PDF est **mis en cache** sur disque (`storage/app/private/lavage-tickets`)
  et invalidé à chaque modification du passage.
- Le bouton **Imprimer** utilise `printPDF()` : impression directe sur
  desktop (iframe), feuille de partage native du PDF sur mobile — les
  navigateurs mobiles n'impriment pas le contenu d'une iframe.

### 5.10. Statistiques et production par employé

`/dashboard/lavage/statistiques` (admin / gérant) :

- lavages du mois, véhicules distincts du mois ;
- recette du jour et du mois (ventes de lavages **et** de carnets) ;
- impayés (somme des restes à payer) ;
- répartition par statut ;
- formules les plus vendues ;
- **production par laveur** : passages terminés et montant généré sur le
  mois ;
- véhicules les plus fidèles ;
- clients les plus actifs ;
- évolution de la recette sur 6 mois (calcul portable MySQL/SQLite).

### 5.11. Recherche globale

`SearchController` ajoute un groupe `lavages` (icône 🚿 dédiée, placeholder
mis à jour) alimenté uniquement si `aModule('lavage_auto')` :

- numéro de passage, code de suivi ;
- **plaque** (insensible à la casse et aux espaces) ;
- nom / raison sociale / téléphone du client.

### 5.12. Fiche client

Section « Lavages auto » (5 derniers passages) et entrée de timeline, derrière
`aModule('lavage_auto')` + `Schema::hasTable('lavage_passages')`.

### 5.13. Notifications

Aucune notification automatique dans cette version (contrairement au pressing
qui prévient le client quand un dépôt est prêt). Le module fournit le lien de
suivi signé, qui peut être envoyé manuellement (WhatsApp, SMS, e-mail) depuis
la fiche.

---

## 6. Modèle de données

### 6.1. `etablissement_types`

| Colonne | Type | Rôle |
|---|---|---|
| `module_metier` | string(50) nullable | `pressing`, `lavage_auto`, … |

Rattachement du code `lavage_auto` par migration + seeder (jamais d'écrasement
d'une association manuelle : `whereNull('module_metier')`).

### 6.2. `lavage_vehicules`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement (cascade) |
| `client_id` | uuid nullable | propriétaire connu |
| `categorie_vehicule_id` | uuid nullable | catégorie de véhicule (prix) |
| `plaque` | string(20) | immatriculation normalisée |
| `marque`, `modele` | string(50) nullable | description |
| `couleur` | string(30) nullable | |
| `type_vehicule` | string(20) | `citadine`, `berline`, `suv`, `utilitaire`, `moto`, `autre` |
| `notes` | text nullable | rayures, consignes |
| `actif` | bool | véhicule encore suivi |
| timestamps / softDeletes | | |

Index : `(institut_id, plaque)` **unique**, `client_id`.

### 6.3. `lavage_categories_vehicules`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement (cascade) |
| `nom` | string(50) | « Petit véhicule », « 4x4 », « Tricycle »… unique par établissement |
| `position` | int | ordre d'affichage |
| `actif` | bool | catégorie proposée au comptoir |
| timestamps / softDeletes | | |

Index : `(institut_id, nom)` unique, `(institut_id, actif)`.

### 6.4. `lavage_formule_prix`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `prestation_id` | uuid | formule (cascade) |
| `categorie_vehicule_id` | uuid | catégorie de véhicule (cascade) |
| `prix` | int | FCFA |
| timestamps | | |

Contrainte : `(prestation_id, categorie_vehicule_id)` **unique**. Aucune ligne
= la formule utilise son prix de base.

### 6.5. `lavage_passages`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement |
| `client_id` | uuid nullable | client |
| `vehicule_id` | uuid nullable | véhicule |
| `user_id` | uuid | caissier |
| `employe_id` | uuid nullable | laveur |
| `abonnement_id` | uuid nullable | carnet consommé |
| `numero` | string(30) | `L-YYMMDD-0001`, unique par institut |
| `code_suivi` | string(12) nullable | code public |
| `statut` | string(20) | `en_attente`, `en_cours`, `termine`, `annule` |
| `statut_paiement` | string(20) | `impaye`, `partiel`, `paye` |
| `date_passage` | timestamp | arrivée |
| `termine_le` | timestamp nullable | fin |
| `montant_total`, `montant_paye` | int | FCFA |
| `notes` | text nullable | |
| `annule_le`, `annule_par`, `motif_annulation` | | annulation |
| timestamps / softDeletes | | |

Index : `(institut_id, statut)`, `(institut_id, date_passage)`,
`(institut_id, employe_id)`, `client_id`, `vehicule_id`.

### 6.6. `lavage_passage_lignes`

`id`, `passage_id` (cascade), `prestation_id` nullable, `designation`,
`quantite`, `prix_unitaire`, `sous_total`, `observations`, timestamps.

`sous_total` est recalculé dans le hook `saving` du modèle
(`quantite × prix_unitaire`) : aucune valeur fournie par le client n'est
stockée telle quelle.

### 6.7. `lavage_passage_statuts`

`id`, `passage_id` (cascade), `statut`, `user_id` nullable, `commentaire`,
timestamps. Index `(passage_id, created_at)`.

### 6.8. `lavage_abonnements`

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id`, `client_id`, `vehicule_id` | uuid | rattachements |
| `prestation_id` | uuid nullable | formule du carnet |
| `user_id` | uuid | vendeur |
| `vente_id` | uuid nullable | vente du pack |
| `libelle` | string(150) | « Carnet 10 lavages » |
| `nb_lavages` | int | lavages achetés |
| `lavages_utilises` | int | consommés |
| `prix_total` | int | FCFA |
| `statut` | string(20) | `actif`, `epuise`, `annule` |
| `achete_le` | timestamp | |
| `expire_le` | date nullable | |
| timestamps / softDeletes | | |

### 6.9. `lavage_abonnement_utilisations`

`id`, `abonnement_id` (cascade), `passage_id` (cascade), `user_id`,
timestamps. Index `(abonnement_id, created_at)`.

### 6.10. `ventes.lavage_passage_id` / `ventes.lavage_abonnement_id`

Colonnes nullables + index + FK `nullOnDelete`, ajoutées par une migration
**idempotente** (`if (Schema::hasColumn(...)) return;`).

---

## 7. Flux techniques

### 7.1. Création d'un lavage

1. Résolution du **client** : `client_id` (contrôlé sur l'établissement) sinon
   recherche/création par téléphone, sinon client de passage.
2. Résolution du **véhicule** : `vehicule_id` sinon `updateOrCreate` par
   `(institut_id, plaque)`.
3. Création du passage : `en_attente`, `impaye`, numéro + code de suivi.
4. Création des lignes : la prestation est relue en base ; la désignation vient
   d'elle et le prix est **calculé par la grille** selon la catégorie du
   véhicule (repli sur le prix de base). Un admin / gérant peut forcer le
   montant ; pour les autres, la valeur envoyée est ignorée.
5. `recalculerTotal()`.
6. Paiement : carnet valide → `consommerAbonnement()` ; sinon
   `montant_paye > 0` → `encaisser()`.
7. Écriture du statut `en_attente` dans l'historique.
8. Purge des caches (`sidebar_lavage_file_*` + cache dashboard).

Tout est dans une **transaction** : une erreur (carnet épuisé, montant
incohérent) annule l'ensemble, aucun passage orphelin n'est créé.

### 7.2. Encaissement

`LavageService::encaisser()` :

- refuse un passage annulé, un montant ≤ 0 ou supérieur au reste à payer ;
- normalise le mode de paiement ;
- crée la `Vente` + sa ligne libre ;
- met à jour `montant_paye`, recalcule `statut_paiement` ;
- invalide le ticket PDF et les caches.

### 7.3. Changement de statut

`changerStatut($passage, $statut, $user, $commentaire, $employeId)` :

- statut inconnu → exception ;
- transition non autorisée → exception ;
- `termine` → `termine_le = now()` ;
- affectation du laveur si fournie (ou l'utilisateur courant s'il est
  employé) ;
- ligne d'historique + purge ticket/caches.

### 7.4. Carnet — comment il est consommé lors d'un lavage

Le lien entre **carnet**, **véhicule** et **client** est porté par la plaque :

```
lavage_abonnements.vehicule_id ─┬─> lavage_vehicules.plaque  (clé métier)
                                └─> lavage_vehicules.client_id ─> clients

lavage_passages.vehicule_id  ──> lavage_vehicules
lavage_passages.client_id    ──> clients
lavage_passages.abonnement_id ─> lavage_abonnements  (carnet consommé)
lavage_abonnement_utilisations  (abonnement_id, passage_id) = journal
```

Déroulé concret, à la création d'un lavage :

1. Le caissier saisit la **plaque** dans *Nouveau lavage*.
2. La recherche (`vehicules.recherche`) renvoie la fiche véhicule **et son
   carnet utilisable** (solde > 0, statut `actif`, non expiré). Si la plaque
   saisie correspond exactement à une fiche existante, elle est sélectionnée
   **automatiquement** : aucune manipulation supplémentaire.
3. Véhicule reconnu : les champs de la fiche (catégorie, marque, modèle,
   couleur) **disparaissent** et laissent place à une carte récapitulative
   (plaque formatée, description, catégorie, client) avec un bouton
   *Changer* qui remet le formulaire en saisie libre.
4. Le bloc vert « Utiliser le carnet *Carnet 10 lavages* (N restants) »
   apparaît, coché par défaut. Tant qu'il est coché, la carte **Formules**
   est **masquée** (la prestation vient du carnet) ainsi que les champs
   *Montant encaissé* et *Mode de paiement* : le pied de page affiche
   « Réglé par le carnet (N restants) ».
5. À l'enregistrement sans ligne, le service crée la ligne depuis le carnet
   (formule du carnet, prix de la grille pour la catégorie ; à défaut
   `prix_total / nb_lavages`), puis `consommerAbonnement()` **dans la même
   transaction** :
   - `lavages_utilises + 1` (et `epuise` si le solde tombe à 0) ;
   - ligne `lavage_abonnement_utilisations` (carnet + passage + caissier) ;
   - le passage devient `paye` avec `abonnement_id` renseigné ;
   - **aucune vente** n'est créée (le carnet a déjà été payé).
6. Le décompte est donc visible immédiatement : solde décrémenté dans la
   liste des carnets, mention « Carnet » sur la fiche du lavage et dans le
   ticket, ligne dans l'historique du carnet.
7. Si le lavage est annulé, le carnet est **recrédité** et la ligne
   d'utilisation supprimée.

Si le caissier décoche la case, le lavage est facturé normalement (vente
réelle) et le carnet n'est pas touché.

### 7.5. Carnet — vente, modification, suspension

1. `vendreAbonnement()` : véhicule obligatoire ; prestation contrôlée ;
   `Vente` du pack si `prix_total > 0` ; création de l'abonnement puis lien
   croisé (`abonnement.vente_id`, `vente.lavage_abonnement_id`).
2. `consommerAbonnement()` : contrôle `estUtilisable()` + appartenance à
   l'établissement ; incrément ; statut `epuise` si solde nul ; ligne
   d'utilisation ; passage `paye` sans vente.
3. `LavageAbonnementController::update()` : libellé, formule, nombre de
   lavages (`≥ lavages_utilises`) et date d'expiration. Le véhicule, le
   client et le prix d'achat sont volontairement exclus (ils sont référencés
   par une vente et par l'historique).
4. `toggle()` : `actif` ↔ `suspendu`. La réactivation exige un solde > 0 et
   une date d'expiration valide ; un carnet `epuise` ou `annule` ne peut pas
   être basculé.
5. `destroy()` : suppression logique **uniquement** si aucune consommation
   (`lavages_utilises = 0`). Sinon la réponse est une erreur invitant à
   annuler le carnet : l'historique reste la référence.

### 7.6. Annulation

`annuler()` :

- refusée si le passage est déjà `termine` ou `annule` ;
- chaque vente validée est annulée et transformée en **avoir**
  (`AvoirService`) ;
- un carnet consommé est **recrédité** (`lavages_utilises - 1`, ligne
  d'utilisation supprimée, `epuise` → `actif` si le solde remonte) ;
- statut `annule` + motif + auteur, historique, purge du ticket et des caches.

**Affichage d'un lavage annulé** — l'annulation prime sur l'historique de
paiement :

- `est_impaye` renvoie toujours `false` (plus aucun solde dû) et un accessor
  `est_annule` est exposé ;
- la fiche, le ticket PDF et le suivi public remplacent « Payé (carnet) » par
  « Lavage annulé — carnet recrédité / Aucun montant dû » ;
- la colonne *Paiement* de la liste affiche « Sans objet » au lieu du badge
  « Payé — Carnet » ;
- le bloc carnet de la fiche passe en gris et rappelle le recrédit avec le
  solde à jour. Les montants restent visibles pour la traçabilité.

---

## 8. Intégration avec l'existant

| Élément existant | Intégration |
|---|---|
| `config/modules-metier.php` | entrée `lavage_auto` (menu, rôles, tables, catégorie) |
| `Institut::moduleMetier()` / `User::aModule()` | résolution type → module (générique) |
| `RequireModuleMetier` | `module:lavage_auto` sur le groupe de routes |
| Sidebar / barre mobile | boucle générique sur `module.menu` + badge |
| `Vente` / `VenteItem` | colonnes `lavage_passage_id`, `lavage_abonnement_id` |
| `Prestation` / `CategoriePrestation` | formules de lavage (catégorie dédiée) |
| `AvoirService` | annulation d'un lavage payé |
| `SearchController` | groupe `lavages`, icône `lavage`, placeholder |
| `Client` | relation `lavagePassages()` + section et timeline |
| `DashboardController` | `$lavageStats` + widget |
| `InstitutScope::ROUTES_PUBLIQUES` | préfixe `lavage.` |
| `printPDF()` / `printButton()` | impression du ticket (desktop + mobile) |
| `PressingTicketPdfService` | même patron de cache disque |

---

## 9. Procédure technique d'implémentation

### Étape 1 — Socle et registre

1. Vérifier que `etablissement_types.module_metier` existe (migration pressing).
2. Ajouter l'entrée `lavage_auto` dans `config/modules-metier.php` :
   `libelle`, `emoji`, `description`, `actif`, `route_prefix`,
   `feature` (null), `categorie_prestation`, `tables`
   (`lavage_passages`, `lavage_abonnements`), `menu` (5 entrées avec
   `route`, `match`, `label`, `label_mobile`, `roles`, `icon`).
3. Rattacher le code `lavage_auto` au module :
   migration idempotente + `EtablissementTypeSeeder`.

### Étape 2 — Modèle de données

`create_lavage_tables` et `add_lavage_categories_vehicules_et_tarifs` :

- `lavage_vehicules`, `lavage_abonnements` ;
- `lavage_categories_vehicules`, `lavage_formule_prix` (+ colonne
  `lavage_vehicules.categorie_vehicule_id`) ;
- `lavage_passages`, `lavage_passage_lignes`, `lavage_passage_statuts` ;
- `lavage_abonnement_utilisations`.

`add_lavage_ids_to_ventes` : `lavage_passage_id`, `lavage_abonnement_id`
(nullables, index, `nullOnDelete`), avec sortie anticipée si déjà présentes.

### Étape 3 — Modèles

`LavageVehicule` (normalisation de plaque, `description`),
`LavagePassage` (statuts, transitions, `recalculerTotal/Paiement`, scopes
`enAttente`, `enCours`, `termines`, `duJour`, `impayes`),
`LavagePassageLigne` (`sous_total` recalculé), `LavagePassageStatut`,
`LavageAbonnement` (`solde`, `estUtilisable`, scope `utilisables`),
`LavageAbonnementUtilisation`.
Tous les modèles d'établissement utilisent `BelongsToInstitut` (multi-tenant).

### Étape 4 — Services

`LavageService` : `creerPassage`, `encaisser`, `changerStatut`, `annuler`,
`vendreAbonnement`, `consommerAbonnement`, `resoudreClient`,
`resoudreVehicule`, `genererNumero`, `genererCodeSuivi`, `purgerCaches`.
`LavageTicketPdfService` : génération, cache disque, invalidation.
`LavageCarnetPdfService` : fiche A4 du carnet (régénérée à chaque demande).
`LavageCarnetSuivi` (mailable) : envoi du lien de suivi au client.

### Étape 5 — Contrôleurs et routes

Groupe `dashboard.lavage.*` protégé par `module:lavage_auto` :

| Méthode | URI | Nom |
|---|---|---|
| GET | `lavages` | `passages.index` |
| GET | `lavages/creer` | `passages.create` |
| POST | `lavages` | `passages.store` |
| GET | `lavages/{passage}` | `passages.show` |
| POST | `lavages/{passage}/statut` | `passages.statut` |
| POST | `lavages/{passage}/paiement` | `passages.paiement` |
| POST | `lavages/{passage}/annuler` | `passages.annuler` |
| GET | `lavages/{passage}/ticket` | `passages.ticket` |
| GET | `clients/recherche` | `clients.recherche` |
| GET | `vehicules` | `vehicules.index` |
| POST | `vehicules` | `vehicules.store` |
| PUT | `vehicules/{vehicule}` | `vehicules.update` |
| PATCH | `vehicules/{vehicule}/toggle` | `vehicules.toggle` |
| DELETE | `vehicules/{vehicule}` | `vehicules.destroy` (`role:admin,gerant`) |
| GET | `vehicules/recherche` | `vehicules.recherche` |
| GET | `file` | `file` |
| GET/POST | `carnets` | `abonnements.index` / `.store` |
| GET | `carnets/{abonnement}` | `abonnements.show` |
| PUT | `carnets/{abonnement}` | `abonnements.update` |
| PATCH | `carnets/{abonnement}/toggle` | `abonnements.toggle` |
| DELETE | `carnets/{abonnement}` | `abonnements.destroy` |
| POST | `carnets/{abonnement}/annuler` | `abonnements.annuler` |
| GET | `carnets/{abonnement}/fiche` | `abonnements.fiche` |
| POST | `carnets/{abonnement}/envoyer-lien` | `abonnements.envoyer-lien` |
| GET/POST/PUT/PATCH/DELETE | `formules…` | `formules*` (`role:admin,gerant`) |
| POST | `categories-vehicules` | `categories-vehicules.store` (`role:admin,gerant`) |
| POST | `categories-vehicules/defaut` | `categories-vehicules.defaut` |
| PUT | `categories-vehicules/{categorieVehicule}` | `categories-vehicules.update` |
| PATCH | `categories-vehicules/{categorieVehicule}/toggle` | `categories-vehicules.toggle` |
| DELETE | `categories-vehicules/{categorieVehicule}` | `categories-vehicules.destroy` |
| GET | `statistiques` | `statistiques` (`role:admin,gerant`) |

Routes publiques signées, hors dashboard :
`lavage.ticket.public`, `lavage.suivi.public`, `lavage.carnet.public`.

### Étape 6 — Vues

- `dashboard/lavage/passages/index.blade.php` (+ variante mobile) ;
- `dashboard/lavage/passages/create.blade.php` (Alpine : picker client,
  recherche véhicule + carnet, lignes filtrées, total en direct) ;
- `dashboard/lavage/passages/show.blade.php` (stepper, actions, encaissement,
  ticket, suivi, historique) ;
- `dashboard/lavage/file.blade.php` ;
- `dashboard/lavage/abonnements.blade.php`, `abonnement-show.blade.php` ;
- `dashboard/lavage/formules.blade.php`, `statistiques.blade.php` ;
- `pdf/lavage-ticket.blade.php`, `lavage/suivi.blade.php` (public) ;
- `pdf/lavage-carnet.blade.php` (fiche A4), `lavage/carnet-suivi.blade.php`
  (suivi public du carnet), `emails/lavage-carnet-suivi.blade.php`.

Les composants Alpine sont déclarés dans `@push('scripts')` et enregistrés
sur `alpine:init`.

### Étape 7 — Intégrations

Recherche globale (groupe + icône + placeholder), fiche client (section +
timeline), widget tableau de bord, badge sidebar, `ROUTES_PUBLIQUES`.

### Étape 8 — Validation

1. `php -d memory_limit=512M artisan test tests/Feature/Lavage`
2. `php -d memory_limit=1G vendor/bin/phpunit` (suite complète)
3. `php artisan view:cache` (compilation de toutes les vues)
4. `php artisan migrate --force` en local
5. `npm run build` **en local**, puis commit de `public/build`
6. `./vendor/bin/pint` sur les fichiers modifiés

---

## 10. Tests prévus

| Fichier | Couverture |
|---|---|
| `tests/Feature/Lavage/LavagePassageTest.php` | création (client, véhicule, numéro), prix relus en base, encaissement initial/partiel, solde, transitions, refus de saut, refus d'annulation si terminé, annulation + avoir, vente de carnet, consommation sans vente, carnet épuisé, ticket/suivi signés, écrans, catégorie créée, rôles, fiche client, recherche de véhicule/carnet, formulaire |
| `tests/Feature/Lavage/LavageModuleTest.php` | menu absent sans module, 404 des routes, menu et écrans avec module, entrée de création absente du menu, barre mobile (accueil + 4 entrées), barre générique sans module, multi-établissements, rattachement par le super admin |
| `tests/Feature/Lavage/LavageSearchTest.php` | recherche par plaque, insensible à la casse, aucun résultat sans module |
| `tests/Feature/Lavage/LavageVehiculeTest.php` | écran et entrée de menu, création (plaque normalisée, catégorie, client par autocomplétion), refus de plaque déjà existante, correction de fiche (plaque normalisée, catégorie, client), refus d'une plaque déjà prise, archivage / réactivation, suppression d'une fiche vierge, refus de suppression si un lavage existe, droits employé (correction oui, suppression non) |
| `tests/Feature/Lavage/PlaqueTest.php` | formats ivoiriens (16 cas), normalisation au stockage, affichage formaté, déduplication des saisies équivalentes, recherche avec plaque formatée, présence du masque |
| `tests/Feature/Lavage/LavageTarifCategorieTest.php` | prix appliqué selon la catégorie, repli sur le prix de base, catégorie de la fiche prioritaire, prix forcé réservé aux admin / gérant, CRUD des catégories (renommage, activation, garde-fou de suppression), création des catégories standard, reprise des anciens libellés, grille exposée sur l'écran Formules |
| `tests/Feature/Lavage/LavageCarnetFicheTest.php` | fiche PDF (génération, contenu : historique, ticket, plaque, solde), fiche sans consommation, boutons de la page carnet, lien public signé (contenu, refus sans signature), envoi du lien par e-mail (mailable, lien signé, adresse mémorisée, adresse invalide), 404 sans module |

Total livré pour le module : **97 tests, 452 assertions**.

Points explicitement couverts :

- un prix falsifié côté formulaire n'a aucun effet ;
- un carnet épuisé (ou suspendu) fait échouer la création **en bloc**
  (aucun passage créé) ;
- un carnet ne peut pas être réduit sous son nombre de lavages déjà utilisés ;
- un carnet déjà consommé ne peut pas être supprimé (seulement annulé) ;
- un lavage prépayé par carnet n'ajoute aucune ligne à la recette ;
- un établissement sans module ne reçoit aucun résultat de recherche lavage ;
- la fiche carnet reste imprimable même si aucun lavage n'a été consommé ;
- le lien de suivi d'un carnet n'est consultable que s'il est signé.

---

## 11. Exploitation

### Activer le module pour un établissement

1. Super admin → *Types d'établissements* → type « Lavage auto » →
   module **Lavage auto**.
2. L'établissement doit avoir ce type (ou être basculé dessus).
3. Le cache `etablissement_type_modules` est vidé à l'enregistrement : effet
   immédiat.

### Changer le type d'un établissement

Le module suit le type : un salon passé en « Lavage auto » voit apparaître le
menu et le widget au rechargement suivant ; un lavage auto repassé en « Salon »
les perd (les données restent en base).

### Désactiver le module

`config/modules-metier.php` → `'actif' => false` : menu masqué, routes en 404,
données conservées. Utile pour suspendre un module sans migration inverse.

### Vérifications après déploiement

1. Un établissement lavage auto voit le bloc 🚿 dans la sidebar, la barre
   mobile et le widget du tableau de bord.
2. Un établissement d'un autre type n'a **aucun** de ces éléments et reçoit
   un 404 sur `/dashboard/lavage/lavages`.
3. Créer un lavage, encaisser un acompte, démarrer, terminer, imprimer le
   ticket, ouvrir le lien de suivi.
4. Vendre un carnet, l'utiliser sur un lavage : aucune nouvelle vente, solde
   décrémenté.

---

## 12. Limites et évolutions

- **Pas de planning de baies** : la file d'attente est un ordre d'arrivée, sans
  affectation automatique de poste.
- **Pas de notification automatique** de fin de lavage (e-mail/SMS) : le lien
  de suivi est partagé manuellement. Une `feature` optionnelle
  (`lavage_notifications`) pourra l'ajouter sans migration.
- **Pas de fidélité spécifique** au lavage : la fidélité globale du client
  reste utilisable via la caisse.
- **Pas de photos avant/après** ni de signature client.
- Évolutions possibles : forfaits mensuels illimités, lavage au poids,
  abonnement d'entreprise (flotte), écran client temps réel, SMS de fin.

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
git commit -m "Build frontend — module lavage auto"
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
| `php artisan migrate --force` | crée `lavage_vehicules`, `lavage_passages`, `lavage_passage_lignes`, `lavage_passage_statuts`, `lavage_abonnements`, `lavage_abonnement_utilisations`, `lavage_categories_vehicules`, `lavage_formule_prix`, ajoute `ventes.lavage_passage_id`, `ventes.lavage_abonnement_id` et `lavage_vehicules.categorie_vehicule_id`, crée les catégories de véhicule standard des établissements existants, renomme les anciens libellés vers la liste de référence et rattache le type `lavage_auto` au module |
| `php artisan optimize:clear` | vide **tous** les caches (config, routes, vues, events) — vider avant de re-cacher évite qu'un cache de routes périmé masque les nouvelles routes |
| `php artisan config:cache` | recharge `config/modules-metier.php` (nouvelle entrée `lavage_auto`) |
| `php artisan route:cache` | enregistre les routes `dashboard.lavage.*` et `lavage.*` |
| `php artisan queue:restart` | redémarre les workers (nouveaux jobs éventuels) |

### Après le déploiement

1. Vérifier le widget « 🚿 Lavage auto » sur le tableau de bord d'un
   établissement lavage auto.
2. Vérifier qu'un établissement d'un autre type n'affiche **aucune** section
   lavage et que `https://…/dashboard/lavage/lavages` renvoie bien 404.
3. Créer un lavage de test, encaisser un acompte, démarrer puis terminer,
   vérifier le ticket PDF et la page de suivi.
4. Vérifier la grille : sur l'écran Formules, les catégories de véhicule sont
   présentes et le prix d'un lavage change selon la catégorie du véhicule.
4. Vendre un carnet de test et le consommer : solde décrémenté, aucune vente
   supplémentaire.

### Si le build n'est pas commité

Sans `public/build` à jour, les nouveaux écrans s'affichent sans les classes
Tailwind récentes (mise en page dégradée, notamment les couleurs `sky` de la
fiche client et du widget). Le serveur ne pouvant pas compiler, il faut
toujours penser à :

```bash
npm run build
git add public/build
```
