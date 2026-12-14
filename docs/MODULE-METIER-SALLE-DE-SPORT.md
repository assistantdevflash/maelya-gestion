# Couche « modules métier » — Salle de sport / Fitness

> Document de conception et de mise en œuvre.
> Créé le 10/12/2026 — préalable à l'implémentation.

---

## 1. Objectif

Maëlya Gestion est une application généraliste : caisse, clients, rendez-vous,
stocks, finances, boutique. Certains métiers ont besoin d'écrans qui n'ont de
sens **que pour eux**.

Après **Pressing / Laverie**, **Lavage auto** et **Restaurant**, le quatrième
module métier est la **salle de sport / fitness**. Une salle ne vend pas des
pièces à retirer ni des plats à servir : elle vend du **temps d'accès**
(séance, mois, trimestre, année), elle suit des **membres** qui reviennent, et
elle organise des **cours collectifs** avec un nombre de places limité.

Le module apporte :

- un **pointage d'accueil** : le membre arrive, on le cherche, on pointe son
  entrée (abonnement en cours, séance à l'unité, cours réservé) ;
- des **formules** paramétrables : séance, mois, trimestre, année, cours,
  coaching — avec durée de validité et nombre de séances incluses ;
- des **abonnements** par membre : période de validité, séances restantes,
  reste à payer, renouvellement, suspension, annulation ;
- l'**encaissement partiel** des abonnements, et le **paiement échelonné** via
  le module « crédits clients » existant (échéancier + suivi des impayés) ;
- un **planning de cours collectifs** avec inscription par séance, contrôle de
  la capacité et feuille de présence ;
- la **fiche membre** : formules souscrites, passages, paiements, cours ;
- des **statistiques** : recette du jour et du mois, membres actifs,
  expirations proches, impayés, fréquentation, taux de remplissage.

Le module s'appuie sur la couche « modules métier » déjà en place : association
`type d'établissement → module`, middleware `module:salle_de_sport`, menu
injecté dans la sidebar et dans la barre mobile. **Aucun écran existant n'est
modifié dans son fonctionnement.**

### 1.1. Ce que le module ne refait pas

La page publique « Logiciel de gestion pour salle de sport » promet six
choses. Trois relèvent déjà de fonctionnalités génériques, que le module
réutilise au lieu de les dupliquer :

| Promesse commerciale | Réalisée par |
|---|---|
| Stock des boissons, compléments et accessoires, alerte avant rupture | Gestion de stock existante (`/dashboard/stock`, feature `stock`) |
| Carte de fidélité et codes de réduction (parrainage, séance d'essai) | Fidélité + Remises & Avoirs existants |
| Encaissement en espèces ou Mobile Money, ticket, caisse | Caisse existante : chaque encaissement du module crée une **vente réelle** |

---

## 2. Principe directeur : ne pas confondre « feature » et « module »

L'application possède déjà la notion de **feature** liée au plan
d'abonnement (`config/plans-features.php`, middleware `feature:*`) : elle
répond à *« ce client a-t-il payé pour cette fonctionnalité ? »*.

La couche **module métier** répond à une autre question : *« ce type
d'établissement a-t-il besoin de cet écran ? »*.

| Situation | Feature | Module | Résultat |
|---|---|---|---|
| Salon de coiffure en Premium+ | oui | non | aucun écran sport |
| Salle de sport en essai gratuit | oui (essai = `*`) | oui | écrans sport accessibles |
| Salle de sport sans la feature `credits` | non | oui | écrans sport, sauf le paiement échelonné |

Le module est donc **activé par le type d'établissement**, pas par le plan.
La seule dépendance de plan du module concerne le paiement échelonné
(feature `credits`), qui réutilise le module crédits existant.

### 2.1. Quatre modules, quatre logiques

| Module | Objet suivi | Unité facturée | Rythme |
|---|---|---|---|
| `pressing` | pièces déposées | pièce / prestation | dépôt → retrait |
| `lavage_auto` | véhicule (plaque) | formule de lavage | passage rapide |
| `restaurant` | commande / table | plat, boisson | service en salle |
| `salle_de_sport` | **membre** | formule d'accès (séance → année) | récurrence, cours |

---

## 3. Non-régression : règle absolue

L'application est en production. L'ajout de cette couche ne doit **rien**
casser pour les établissements qui n'ont pas le module.

1. **Aucune table existante n'est modifiée en profondeur.** Seules deux
   colonnes nullables sont ajoutées à `ventes` : `sport_abonnement_id` et
   `sport_passage_id` (même principe que les colonnes pressing, lavage et
   restaurant déjà en place).
2. **Aucune route existante n'est renommée ni supprimée.** Les routes du
   module vivent sous `/dashboard/sport`, nom `dashboard.sport.*`.
3. **Le module est résolu par type** (`Institut::moduleMetier()`). Si les
   tables du module n'existent pas — cas d'un code déployé avant migration —,
   `moduleMetier()` renvoie `null` : menu masqué, routes en 404, comportement
   identique à aujourd'hui.
4. **Migration idempotente** : la migration vérifie `Schema::hasTable()` /
   `hasColumn()` avant chaque création, et rattache le type d'établissement
   seulement si `module_metier` est encore vide.
5. **Sécurité `institut_id`** : toutes les tables portent `institut_id` et
   les modèles utilisent le trait `BelongsToInstitut` (scope global). Une
   salle ne peut donc jamais lire les données d'une autre.

---

## 4. Modèle de données

Six tables, toutes préfixées `sport_`.

### 4.1. `sport_membres` — la fiche membre

Un membre est **une personne de la table `clients`** (pour rester cohérent
avec la caisse, les crédits et la fidélité) enrichie d'informations propres à
la salle.

| Colonne | Type | Rôle |
|---|---|---|
| `id` | uuid | clé |
| `institut_id` | uuid | établissement (scope) |
| `client_id` | uuid | personne (unique par établissement) |
| `numero` | string(20) | numéro de membre affiché au comptoir |
| `objectif` | string(30) null | perte de poids, prise de masse, remise en forme, performance |
| `niveau` | string(20) null | débutant, intermédiaire, avancé |
| `date_inscription` | date | arrivée dans la salle |
| `contact_urgence_nom` / `contact_urgence_telephone` | string null | sécurité |
| `certificat_medical_le` | date null | validité du certificat |
| `notes` | text null | consignes |
| `actif` | bool | membre actif (archivage soft) |
| `timestamps` + `deleted_at` | | |

Unicité : `(institut_id, client_id)` et `(institut_id, numero)`.

### 4.2. `sport_formules` — le catalogue des offres

| Colonne | Type | Rôle |
|---|---|---|
| `nom` | string(120) | « Abonnement mensuel », « Séance à l'unité », « Cours du soir » |
| `type` | string(20) | `seance`, `mois`, `trimestre`, `annee`, `cours`, `coaching` |
| `duree_jours` | int null | validité en jours (`null` = sans limite, cas d'un carnet de séances) |
| `nb_seances` | int null | séances incluses (`null` = illimité) |
| `acces_cours` | bool | la formule ouvre les cours collectifs |
| `prix` | int | prix en FCFA |
| `actif` | bool | proposée au comptoir |
| `ordre` | int | tri d'affichage |
| `notes` | text null | conditions |

### 4.3. `sport_abonnements` — la souscription

| Colonne | Type | Rôle |
|---|---|---|
| `membre_id` | uuid | membre |
| `formule_id` | uuid null | formule d'origine (conservée pour l'historique) |
| `user_id` | uuid | utilisateur qui a vendu |
| `vente_id` | uuid null | vente d'ouverture (comptant ou crédit) |
| `credit_id` | uuid null | crédit lié si paiement échelonné |
| `libelle` | string(150) | copie du nom de la formule au moment de la vente |
| `date_debut` / `date_fin` | date / date null | période de validité |
| `montant_total` / `montant_paye` | int | prix et montant encaissé |
| `nb_seances` / `seances_utilisees` | int null / int | quota de séances |
| `statut` | string(20) | `actif`, `suspendu`, `annule`, `expire` |
| `statut_paiement` | string(20) | `impaye`, `partiel`, `solde`, `credit` |
| `notes` | text null | |

Statuts et transitions :

```
actif ──(date_fin dépassée sur lecture)──▶ expire
actif ──(suspension manuelle)──▶ suspendu ──(réactivation)──▶ actif
actif ──(annulation)──▶ annule   (définitif : la vente est annulée si impayée)
```

Règles :

- un abonnement **couvre une entrée** si `statut = actif`, si la date du jour
  est comprise dans `[date_debut, date_fin]` et, lorsque `nb_seances` est
  défini, si `seances_utilisees < nb_seances` ;
- à chaque pointage couvert, `seances_utilisees` est incrémenté ;
- un abonnement `annule` n'est plus utilisable ; un abonnement `expire`
  reste consultable et peut être **renouvelé** (nouvelle ligne, historique
  conservé).

### 4.4. `sport_passages` — le pointage d'entrée

| Colonne | Type | Rôle |
|---|---|---|
| `membre_id` | uuid | membre |
| `abonnement_id` | uuid null | abonnement consommé |
| `inscription_id` | uuid null | inscription à un cours à l'origine du passage |
| `user_id` | uuid | utilisateur qui a pointé |
| `date_entree` | datetime | horodatage |
| `type` | string(20) | `abonnement`, `seance`, `cours`, `invitation` |
| `montant` / `montant_paye` | int | à payer / encaissé |
| `statut_paiement` | string(20) | `sans_objet`, `impaye`, `partiel`, `solde` |
| `vente_id` | uuid null | vente créée à l'encaissement |
| `notes` | text null | |
| `annule_le` | timestamp null | annulation (erreur de saisie) |

Un passage est créé dans trois cas :

1. **abonnement valide** → `type = abonnement`, `montant = 0`,
   `statut_paiement = sans_objet`, une séance est décomptée ;
2. **séance à l'unité** → `type = seance`, `montant = prix de la formule
   « séance »`, `statut_paiement = impaye` puis encaissement ;
3. **cours** → `type = cours`. Si la formule du membre ouvre les cours
   (`acces_cours`), l'entrée est couverte et une séance est décomptée ; sinon
   le passage est facturé à la séance à l'unité et reste à encaisser. Dans
   les deux cas l'inscription passe à `present`.

### 4.5. `sport_cours` — les cours collectifs

Modèle **hebdomadaire** : un cours revient chaque semaine à un créneau fixe.

| Colonne | Type | Rôle |
|---|---|---|
| `nom` | string(120) | « Crossfit », « Yoga », « Cardio boxe » |
| `coach_id` | uuid null | utilisateur encadrant |
| `jour_semaine` | int (1–7) | 1 = lundi |
| `heure_debut` | string(5) `HH:MM` | créneau |
| `duree_minutes` | int | 45 par défaut |
| `capacite` | int | places assises |
| `salle` | string(50) null | lieu |
| `actif` | bool | au planning |

### 4.6. `sport_cours_inscriptions` — présent à une séance datée

| Colonne | Type | Rôle |
|---|---|---|
| `cours_id` | uuid | cours |
| `membre_id` | uuid | membre |
| `date_seance` | date | occurrence réservée |
| `statut` | string(20) | `inscrit`, `present`, `absent`, `annule` |
| `user_id` | uuid | qui a inscrit |
| `passage_id` | uuid null | pointage créé à la présence |

Unicité `(cours_id, membre_id, date_seance)` : pas de double réservation.
La capacité est contrôlée à l'inscription (`count(inscrit+present) < capacite`).

---

## 5. Règles métier

### 5.1. Souscription d'un abonnement

La souscription se fait sur un écran dédié (`/sport/abonnements/creer`) en
trois temps : choix du membre (recherche nom / téléphone / n°), choix de la
formule (cartes avec prix, durée et quota de séances), puis paiement. Le
récapitulatif total / versé / reste se met à jour à la volée, et le nombre
d'échéances est calculé quand le mode échelonné est choisi. Le même écran
accepte `?membre=ID` pour arriver depuis la fiche du membre, et propose sous
le champ de recherche un lien **« Ajouter nouveau membre »** : une fenêtre
modale crée la fiche en AJAX (`membres/rapide`) et le membre est
immédiatement sélectionné, sans quitter la souscription.

Le **téléphone est obligatoire** pour créer un membre (formulaire complet comme
création rapide) : c'est à la fois la clé de recherche au comptoir et une
colonne non nulle de `clients`. `SportService::creerMembre()` refuse un appel
sans numéro avec un message explicite, ce qui évite l'erreur SQL 500 remontée
auparavant.


1. Le membre et la formule doivent appartenir à l'établissement courant.
2. `date_fin` = `date_debut + duree_jours - 1` (si `duree_jours` est défini).
3. Trois modes de paiement :
   - **comptant** : une vente `statut = validee`, `montant_paye = total` ;
   - **partiel** : vente du montant remis, `statut_paiement = partiel` ; le
     solde peut être encaissé plus tard (créant une nouvelle vente) ;
   - **échelonné** (feature `credits` requise) : vente `mode_paiement = credit`
     + `Credit` + échéancier + apport, exactement comme une vente à crédit de
     la caisse. Le plafond d'encours du client est vérifié
     (`CreditService::verifierPlafond`) ; l'utilisateur peut passer outre.
4. Si la formule ne contient aucune séance facturable (`prix = 0` et
   `nb_seances` non défini), la souscription est refusée.

### 5.1.1. Fiche d'abonnement remise au membre

L'écran de l'abonnement propose **« Imprimer la fiche »** : un PDF A4
(`pdf/sport-abonnement.blade.php`, service `SportAbonnementPdfService`) qui
reprend, dans l'ordre :

1. l'en-tête de l'établissement (logo, nom, adresse, téléphone, e-mail) et le
   statut de l'abonnement ;
2. la fiche membre (nom, numéro, téléphone, e-mail, objectif, membre depuis) ;
3. l'abonnement (formule, type, période, séances utilisées / restantes,
   accès aux cours, référence, vendeur) ;
4. le paiement (montant, payé, reste, statut), la liste des encaissements et,
   le cas échéant, l'échéancier du crédit avec le reste à payer ;
5. les conditions d'utilisation et deux zones de signature (membre /
   établissement).

Le document est régénéré à chaque demande : il reflète donc toujours les
paiements et pointages du moment. Un membre d'un autre établissement ne peut
jamais ouvrir cette fiche (404).

### 5.2. Encaissement

Tout encaissement crée une **vente réelle** (`Vente` + items) :

- modes acceptés : `cash`, `mobile_money`, `carte` ;
- le montant ne peut pas dépasser le reste à payer ;
- `montant_paye` et `statut_paiement` sont recalculés ;
- la vente porte l'identifiant du passage ou de l'abonnement
  (`sport_passage_id`, `sport_abonnement_id`) : les rapports de caisse et le
  chiffre d'affaires du tableau de bord comptent donc la recette de la salle
  **une seule fois** ;
- les points de fidélité sont attribués via `FideliteService` comme pour
  n'importe quelle vente.

### 5.3. Pointage

L'écran d'accueil (`/sport`) est l'écran de pointage : recherche du membre
(nom, téléphone, n°), affichage de sa situation (abonnement en cours ou
séance à l'unité à encaisser), puis validation. Il accepte `?membre=ID`
(utilisé par le bouton **« Pointage »** de la fiche membre) : le membre est
alors présélectionné, le champ de recherche est masqué, un lien **« Changer
de membre »** permet de revenir à la recherche. Après un pointage réussi, le
formulaire est vidé (retour sur `/sport` sans paramètre) pour éviter de
pointer deux fois la même personne par inadvertance.

- Un abonnement valide est **consommé en priorité** ; s'il est épuisé
  (`seances_utilisees >= nb_seances`), le pointage bascule en séance à l'unité
  et propose l'encaissement.
- Un membre sans abonnement peut toujours entrer en **séance à l'unité**
  (formule `type = seance`, la moins chère active).
- Un passage peut être **annulé** (erreur de saisie) tant qu'il est impayé :
  la séance est alors recréditée sur l'abonnement.

#### Plusieurs abonnements en cours pour un même membre

Un membre peut cumuler plusieurs abonnements actifs (renouvellement anticipé,
changement de formule…). Ils ne sont jamais cumulés sur une même entrée : **un
seul abonnement est décompté à la fois**, choisi par
`SportMembre::abonnementsValides()` dans cet ordre :

1. celui dont la `date_fin` est la **plus proche** (pour ne pas perdre de
   séances à l'échéance) ;
2. à échéance égale, le plus ancien (`date_debut`, puis `created_at`, puis `id`)
   — l'ordre est donc toujours le même d'un appel à l'autre ;
3. les abonnements **sans échéance** (`date_fin` nulle) en dernier.

Dès que le premier est épuisé (quota atteint) ou expiré, le suivant prend le
relais automatiquement. L'écran de pointage nomme l'abonnement qui sera
décompté (« Couvert par *X* ») et signale « 1 autre abonnement en cours »
s'il y en a d'autres ; la fiche membre affiche « N abonnements en cours » avec
la mention **« utilisé en priorité »** sur celui qui passe en premier ; l'écran
de souscription liste tous les abonnements en cours et rappelle que le nouveau
ne sera consommé qu'ensuite.

### 5.4. Cours

**Cycle de vie.** Le cours est un créneau hebdomadaire (`sport_cours`) ; les
occurrences datées vivent dans `sport_cours_inscriptions`. Le parcours est :
planning (une fois) → réservation pour une date → feuille de présence.

**Création / modification.** Un créneau se crée depuis « Cours collectifs »
(nom, jour, heure, durée, places, salle, coach). Chaque ligne du planning
dispose d'un bouton **Modifier** qui rouvre le même formulaire (route
`cours.update`) sans toucher au statut *au planning*, géré par le bouton
Retirer / Remettre. Le **coach** est un utilisateur de l'établissement
(`coach_id`, liste déroulante) ; il n'a aucune incidence sur le calcul, il
sert à la feuille de présence et à l'affichage.

**Inscription.** Trois points d'entrée, tous contrôlés par
`SportService::inscrire()` :
- le planning lui-même, avec la date choisie (`POST cours/{cours}/inscrire`) ;
- la fiche membre : encart « Inscrire à un cours » qui propose les créneaux
  actifs et retient **la prochaine occurrence** de chacun ;
- l'accueil : la carte « Cours du jour » liste les créneaux du jour avec
  `inscrits / capacité` et un bouton **Inscrire** par ligne, qui déplie une
  recherche de membre autonome (aucune sélection préalable dans le pointage) ;
- les deux derniers passent par la même route `POST cours/inscrire`
  (`cours.inscrire-rapide`, membre + cours + date optionnelle).

Règles communes : cours actif, séance non passée, pas de doublon pour le même
membre et la même date, capacité non dépassée (`inscrit + present`).

**Les inscrits ne sont plus proposés.** La recherche de membres de l'accueil
comme la liste déroulante du planning excluent désormais les personnes déjà
inscrites à la séance choisie (statut différent de `annule`) : la recherche
accepte `cours_id` + `date_seance` et applique un `whereDoesntHave` sur les
inscriptions ; côté planning, la liste est filtrée en conséquence et
affiche « Tous les membres actifs sont déjà inscrits à cette séance. » (bouton
désactivé) quand il ne reste personne à inscrire. Si le
membre a un abonnement en cours dont la formule **n'ouvre pas** les cours
(`acces_cours = false`), l'inscription est refusée avec un message explicite ;
le comptoir peut passer outre avec l'option **« Inscrire malgré la formule »**
(`forcer`), la séance sera alors facturée à l'unité.

**Présence.** Bouton **Présent** / **Absent** par inscrit. La feuille affiche
ensuite l'état financier exact de la séance, et le message de confirmation
reprend le même état :

| Situation | Affiché dans la feuille | Message |
|---|---|---|
| Abonnement avec accès aux cours | « couvert par l'abonnement » | « Entrée couverte par l'abonnement. » |
| Sans abonnement, tarif unitaire configuré | « *X* F à encaisser » + formulaire | « Séance à encaisser : *X* F. » |
| Séance déjà réglée | « payé *X* F » | « Séance encaissée : *X* F. » |
| Aucun tarif « Séance à l'unité » | « non facturé : aucun tarif » | avertissement (flash `warning`) |

Le dernier cas est un **avertissement**, pas un paiement : sans formule
« Séance à l'unité » active, la séance d'un membre sans abonnement n'a aucun
prix et reste donc à 0 F — il faut créer cette formule pour qu'elle soit
facturée et encaissable.

**Où configurer ce tarif.** La page « Cours collectifs » affiche alors un
bandeau d'avertissement avec un bouton **Configurer le tarif** qui ouvre
« Formules » (`?type=seance`) avec le formulaire de création déjà déplié, le
type **Séance à l'unité** présélectionné et une durée de 1 jour : il ne reste
qu'à saisir le nom et le prix. C'est cette formule (`type = seance`, la moins
chère active) que `SportService::prixSeanceUnite()` utilise pour facturer une
entrée ou une séance de cours non couverte.

**Une seule « Séance à l'unité » par établissement.** Le tarif unitaire est
unique : dès qu'une formule de ce type existe (même retirée), sa création est
refusée côté serveur (`SportFormuleController::refuserSecondeSeance()` →
erreur de validation sur le champ `type`) et l'option est **désactivée** dans
les formulaires de création et d'édition (« Séance à l'unité — déjà
configurée »). Pour changer le prix, on modifie la formule existante.

Si une formule retirée (`actif = false`) est à l'origine d'une absence de
tarif, la page des cours propose **« Réactiver le tarif »** (retour sur
Formules) au lieu d'une création.

Cas hérité de plusieurs formules : `SportService::formuleSeanceUnite()`
retient la **moins chère** des actives (`type = seance`, active, triée par prix
puis par nom) ; la page Formules marque celle qui s'applique d'un badge
**« Tarif appliqué »** et invite à retirer ou supprimer les autres.

Détail des règles :
- **Présent** crée le pointage (`type = cours`) via `pointer()` :
  - abonnement valide **avec** accès aux cours → entrée couverte, une séance
    décomptée du quota ;
  - abonnement valide **sans** accès aux cours, ou aucun abonnement →
    passage facturé à la formule « séance à l'unité », laissé **impayé** :
    il apparaît dans « Reste à encaisser » à l'accueil et devient une vente
    réelle (donc de la recette) une fois encaissé ;
- **Absent** libère la place (statut `absent`, non compté dans la capacité),
  aucun pointage n'est créé.

**Encaissement d'une séance de cours.** Deux chemins, tous deux avec la même
règle (vente réelle rattachée au passage, donc comptée une fois dans la
recette) :
1. directement dans la feuille de présence, sur la ligne du membre
   (« *X* F à encaisser » + montant, mode et bouton **Encaisser**) ;
2. plus tard, sur l'accueil, la ligne du passage « Cours collectif » dans
   « Entrées du jour » propose les mêmes champs, et le montant apparaît dans
   la carte « Reste à encaisser ».

**Ce que les cours alimentent ailleurs.** Entrées du jour et « Reste à
encaisser » de l'accueil (via les passages), quota de séances de l'abonnement,
bloc « Cours réservés » de la fiche membre, compteurs des statistiques
(« Cours au planning » et « Remplissage des cours (7 j) » = réservations
`inscrit + present` des 7 prochains jours ÷ somme des capacités des cours
actifs). Un cours couvert par l'abonnement ne crée **aucune vente** : sa
valeur a déjà été encaissée à la souscription.

### 5.5. Statistiques

La recette du module suit **une seule définition**, partagée par l'accueil et
les statistiques (`SportService::recette()`) : la somme des encaissements des
ventes rattachées à un abonnement ou à un passage, avec la règle du tableau de
bord — un règlement comptant compte pour son total, une vente à crédit pour son
seul versement. Un abonnement de 140 000 F avec 30 000 F d'apport entre donc
pour 30 000 F.

Deux écrans peuvent afficher un total différent, et c'est normal :

- l'**historique des ventes** (`/dashboard/ventes`) additionne **toutes** les
  ventes de l'établissement, y compris celles hors module (bar, boutique) ;
- le module ne compte que ses propres ventes.

Les encarts des deux écrans portent cette précision, et le prix de la séance à
l'unité s'affiche « — » (avec un lien vers Formules) quand aucune formule de ce
type n'est active : un pointage sans abonnement réclame alors un montant, il ne
peut plus se solder à 0 F par inadvertance.


| Indicateur | Calcul |
|---|---|
| Recette du jour / du mois | **encaissements** des ventes liées à un abonnement ou un passage sport : `total` pour un règlement comptant, `montant_paye` pour une vente à crédit (règle identique au tableau de bord et à l'historique des ventes) |
| Membres actifs | `sport_membres.actif` non supprimés |
| Nouveaux membres du mois | `date_inscription` dans le mois |
| Abonnements actifs | statut `actif` et date de fin non dépassée |
| Expirations sous 7 jours | abonnements actifs dont `date_fin` tombe dans la semaine |
| Impayés | somme des `montant_total − montant_paye` des abonnements non annulés |
| Passages du jour | `sport_passages` du jour non annulés |
| Fréquentation 7 jours | moyenne journalière de passages |
| Remplissage des cours | inscriptions `inscrit`/`present` de la semaine / capacité totale |

---

## 6. Écrans et routes

Préfixe : `/dashboard/sport`, middleware `module:salle_de_sport`, rôle
`admin`/`gerant`/`employe` sauf mention.

| Écran | Route (nom) | URL | Rôles |
|---|---|---|---|
| Accueil / pointage | `dashboard.sport.accueil` | `/dashboard/sport` | tous |
| Liste des membres | `dashboard.sport.membres.index` | `/sport/membres` | tous |
| Créer un membre | `dashboard.sport.membres.store` | `POST /sport/membres` | tous |
| Création éclair (JSON) | `dashboard.sport.membres.rapide` | `POST /sport/membres/rapide` | tous |
| Fiche membre | `dashboard.sport.membres.show` | `/sport/membres/{membre}` | tous |
| Mettre à jour un membre | `dashboard.sport.membres.update` | `PUT /sport/membres/{membre}` | admin, gérant |
| Formules | `dashboard.sport.formules` | `/sport/formules` | admin, gérant |
| Abonnements | `dashboard.sport.abonnements.index` | `/sport/abonnements` | tous |
| Nouvelle souscription | `dashboard.sport.abonnements.create` | `/sport/abonnements/creer` | tous |
| Souscrire | `dashboard.sport.abonnements.store` | `POST /sport/abonnements` | tous |
| Fiche abonnement | `dashboard.sport.abonnements.show` | `/sport/abonnements/{abonnement}` | tous |
| Fiche imprimable (PDF) | `dashboard.sport.abonnements.fiche` | `/sport/abonnements/{abonnement}/fiche` | tous |
| Encaisser un abonnement | `dashboard.sport.abonnements.paiement` | `POST .../paiement` | tous |
| Renouveler | `dashboard.sport.abonnements.renouveler` | `POST .../renouveler` | tous |
| Suspendre / réactiver | `dashboard.sport.abonnements.basculer` | `PATCH .../basculer` | admin, gérant |
| Annuler | `dashboard.sport.abonnements.annuler` | `POST .../annuler` | admin, gérant |
| Pointer une entrée | `dashboard.sport.passages.store` | `POST /sport/passages` | tous |
| Encaisser un passage | `dashboard.sport.passages.paiement` | `POST .../{passage}/paiement` | tous |
| Annuler un passage | `dashboard.sport.passages.annuler` | `POST .../{passage}/annuler` | admin, gérant |
| Planning des cours | `dashboard.sport.cours.index` | `/sport/cours` | tous |
| Créer / modifier un cours | `dashboard.sport.cours.store` / `.update` | `POST`/`PUT` | admin, gérant |
| Inscrire un membre | `dashboard.sport.cours.inscrire` | `POST .../{cours}/inscrire` | tous |
| Inscrire depuis la fiche / le pointage | `dashboard.sport.cours.inscrire-membre` | `POST .../membres/{membre}/cours/{cours}` | tous |
| Présence / absence | `dashboard.sport.cours.presence` | `POST .../inscriptions/{inscription}` | tous |
| Statistiques | `dashboard.sport.statistiques` | `/sport/statistiques` | admin, gérant |
| Recherche de membres (AJAX) | `dashboard.sport.membres.recherche` | `/sport/membres/recherche` | tous |

L'accueil (`/dashboard/sport`) est l'écran de comptoir, organisé en deux
cartes :

1. **Pointer une entrée**, en deux étapes visibles : *1. Choisir le membre*
   (recherche nom / téléphone / numéro, plus un **accès rapide** aux 8 membres
   venus le plus récemment), puis *2. Enregistrer l'entrée* — l'étape 2
   n'apparaît qu'une fois le membre choisi et affiche sa situation réelle :
   bandeau vert « couvert par *formule* · N séance(s) restante(s) » avec le
   seul bouton **Pointer l'entrée**, ou bandeau ambre « aucun abonnement en
   cours » avec le montant, le mode d'encaissement et le bouton
   **Encaisser et pointer**. Aucun champ inutile n'est montré avant le choix
   du membre.
2. **Cours du jour** : créneaux du jour avec heure, coach, `inscrits/capacité`
   et badge *complet*. Chaque ligne a son propre bouton **Inscrire** qui
   déplie une recherche de membre autonome (« Membre à inscrire à *cours* ») :
   cliquer un résultat inscrit immédiatement, sans dépendre du pointage ni
   d'une sélection préalable. Une case « Inscrire malgré la formule » permet
   de facturer la séance à l'unité. Un lien mène au planning complet.

Sous ces cartes, la liste des présents du jour avec leur heure d'arrivée,
leur type et leur reste à payer.

---

## 7. Procédure technique d'implémentation

### 7.1. Étapes

1. **Documentation** (ce fichier) — avant tout code.
2. **Registre** : entrée `salle_de_sport` dans `config/modules-metier.php`
   (libellé, emoji 💪, `tables`, six entrées de menu).
3. **Migration** `2026_12_10_120001_create_sport_tables.php` :
   - rattachement `etablissement_types.module_metier = 'salle_de_sport'` pour
     les codes `salle_de_sport`, `salle_de_sport_et_fitness`, `salle_sport`,
     `fitness`, `sport` ;
   - création des six tables ;
   - ajout de `sport_abonnement_id` et `sport_passage_id` sur `ventes`.
4. **Seeder** : `salle_de_sport` dans `EtablissementTypeSeeder` avec
   `module_metier = 'salle_de_sport'` (le type existe peut-être déjà en
   production sans module : la migration le rattache, le seeder ne l'écrase
   pas).
5. **Modèles** : `SportFormule`, `SportMembre`, `SportAbonnement`,
   `SportPassage`, `SportCours`, `SportCoursInscription`
   (`HasUuids`, `BelongsToInstitut`, `SoftDeletes` quand pertinent).
6. **Service** `SportService` : souscription, encaissement, pointage,
   cours (inscription/présence), statistiques, numérotation des membres.
7. **Contrôleurs** : `SportMembreController`, `SportFormuleController`,
   `SportAbonnementController`, `SportPassageController`,
   `SportCoursController`, `SportStatistiqueController`.
8. **Routes** : groupe `dashboard/sport` déclaré **avant** les routes à
   paramètre, en respectant l'ordre `.../creer` puis `.../{parametre}`.
9. **Vues** : `accueil`, `membres/index`, `membres/show`, `formules`,
   `abonnements/index`, `abonnements/show`, `cours/index`, `statistiques`,
   plus `partials/` (carte membre, formulaire de paiement).
10. **Tests** (voir §8) puis suite complète, `view:cache`, build local.

### 7.2. Points d'attention

- **Ordre des routes** : `/sport/membres/recherche` doit précéder
  `/sport/membres/{membre}`.
- **`$fillable`** : chaque nouvelle colonne écrite par un `create()` ou
  `update()` doit être présente dans `$fillable`, sinon elle est ignorée
  silencieusement (piège déjà rencontré sur `CodeReductionUtilisation`).
- **Ventes** : les nouvelles colonnes doivent être ajoutées à
  `Vente::$fillable`.
- **Mobile** : les écrans respectent la règle d'ergonomie du projet — un ou
  deux boutons d'en-tête affichent leur libellé complet sur une seule ligne ;
  à partir de trois, les icônes seules sur mobile (`hidden sm:inline`).
- **Aucune régression** : la migration est idempotente et le middleware
  `module:salle_de_sport` renvoie 404 pour tout autre type.

### 7.3. Critères d'acceptation

- Un établissement `salon_coiffure` ne voit **aucun** menu sport et reçoit un
  **404** sur `/dashboard/sport`.
- Un établissement `salle_de_sport` voit le bloc « Salle de sport » dans la
  sidebar et l'onglet sport dans la barre mobile.
- Souscrire un abonnement mensuel au comptant crée l'abonnement **et** une
  vente du montant exact ; la recette du jour l'inclut une seule fois.
- Un pointage sur abonnement valide ne crée aucune vente et décrémente une
  séance ; sur abonnement épuisé, il propose la séance à l'unité.
- Un encaissement partiel laisse `statut_paiement = partiel` et le solde
  apparaît sur la fiche ; l'encaissement du solde passe à `solde`.
- Le paiement échelonné (feature `credits`) crée un crédit avec échéancier et
  les échéances apparaissent dans « Crédits clients ».
- Une inscription à un cours plein est refusée avec un message explicite.
- La fiche membre affiche formules, passages et paiements du membre seulement.

---

## 8. Tests

| Fichier | Couverture |
|---|---|
| `tests/Feature/Sport/SportModuleTest.php` | accès/404 selon le type, menu sidebar et mobile, non-régression salon |
| `tests/Feature/Sport/SportMembreTest.php` | création (client réutilisé), numéro unique, fiche filtrée par établissement, recherche AJAX |
| `tests/Feature/Sport/SportAbonnementTest.php` | souscription comptant/partiel, date de fin calculée, encaissement et statuts, renouvellement, annulation, plafond crédit |
| `tests/Feature/Sport/SportPassageTest.php` | pointage couvert, séance décomptée, abonnement épuisé, séance à l'unité + encaissement, annulation et recrédit |
| `tests/Feature/Sport/SportCoursTest.php` | inscription, capacité, présence (pointage créé), absence, double réservation |

Chaque test utilise `RefreshDatabase` et `Cache::forget('etablissement_type_modules')`.

---

## 9. Déploiement

```bash
cd ~/maelya && git pull origin main && php artisan migrate --force && php artisan view:clear && php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan queue:restart
```

Le rattachement du type d'établissement se fait par la migration : aucune
action manuelle dans l'espace super admin n'est nécessaire. Un établissement
dont le type est déjà `salle_de_sport` obtient son module dès le déploiement ;
les autres ne voient aucun changement.
