# Abonnements : renouvellement, rétrogradation et mise à niveau

**Dernière mise à jour :** 8 décembre 2026

Ce document fixe les règles de période et de facturation lors d'un changement
de plan, et décrit l'activation immédiate par crédit intégral.

---

## 1. Les trois cas

| Cas | Définition | Nouvelle période |
|---|---|---|
| **Renouvellement** | même plan, échéance future | commence **le lendemain de l'échéance** en cours (les jours déjà payés ne sont pas perdus) |
| **Rétrogradation** | plan plus bas dans `plans_abonnement.ordre` | idem : enchaîne après l'échéance, aucun jour perdu |
| **Mise à niveau** | plan plus haut dans `ordre` | commence **aujourd'hui** : l'accès supérieur est immédiat |

Ces règles vivent dans **`app/Services/AbonnementPeriodeService.php`**
(`calculer()`, `activer()`). Ne jamais recalculer une date ailleurs.

---

## 2. Crédit de mise à niveau

Une mise à niveau démarre tout de suite : les jours restants de l'ancien plan ne
sont donc pas reportés, ils sont **convertis en crédit** déduit du prix à payer.

```
crédit = (valeur de la période / durée de la période) × jours restants
```

La **valeur de la période** n'est pas le montant encaissé mais ce que le client a
réellement donné pour elle (`AbonnementPeriodeService::valeurPeriode()`) :

1. `metadata.valeur_periode`, figée à la souscription — prix plein **plus** le
   crédit sacrifié ;
2. à défaut (données antérieures), `montant` (ce qui a été encaissé) ;
3. `0` pour un abonnement offert, qui n'alimente donc aucun crédit.

C'est indispensable : une mise à niveau réglée en partie par un crédit a un
`montant` de 100 F alors que sa période vaut 9 900 F, et une activation
intégralement couverte a un `montant` de 0. Sans cette valeur de référence, la
mise à niveau suivante ne pourrait plus reprendre les jours restants.

Le crédit est plafonné à la valeur de la période, jamais au montant encaissé.

**Exemple.** Premium trimestre payé 14 700 F pour 90 jours, 60 jours restants
→ crédit 9 800 F. Passage à Premium+ mensuel (9 900 F) → **100 F à payer**.
La nouvelle période est enregistrée avec `valeur_periode = 9 900 F` : dix jours
plus tard, une montée en Ultra reprend 9 900 / 30 × 20 = 6 600 F.

L'ancien abonnement passe au statut `expire` le jour de l'activation.

---

## 3. Activation immédiate quand le crédit couvre tout

Si `net = prix dû − crédit = 0`, il n'y a rien à encaisser. Le client **ne passe
ni par GeniusPay ni par une demande en attente** : l'abonnement est activé
immédiatement (`AbonnementController::activerParCredit()`).

- Aucune demande `en_attente` n'est laissée à valider par un administrateur.
- L'abonnement est créé avec `montant = 0` (rien n'a été encaissé) et le détail
  du crédit dans `metadata.credit_mise_a_niveau`. `metadata.valeur_periode`
  conserve ce que vaut la période, indispensable à une mise à niveau ultérieure.
- `metadata.activation_immediate = true` et `valide_par = null` distinguent ce
  circuit dans l'historique.
- L'opération est transactionnelle : en cas d'échec, rien n'est écrit.
- Une demande déjà en attente bloque l'activation automatique (message d'erreur).

**Côté écran** (`resources/views/dashboard/abonnement/souscrire.blade.php`) :
la carte « Moyen de paiement » est remplacée par une carte verte « Aucun
paiement nécessaire », et le bouton principal devient **« Activer maintenant »**.
Le basculement est réactif (`netAPayer()` en Alpine) : changer de période ou
cocher une boutique recalcule tout.

---

## 4. Chemin d'activation unique

`app/Services/AbonnementActivationService.php` applique les effets d'une
activation, quel que soit le guichet :

1. dates et statuts (`AbonnementPeriodeService::activer()`) ;
2. réconciliation des quotas (`PlanLimitesService::appliquer()` : réveil ou mise
   en sommeil des établissements/employés) ;
3. option boutique des établissements cochés, alignée sur la nouvelle échéance ;
4. parrainage (bonus filleul et parrain) ;
5. commission commerciale (uniquement si `montant > 0`) ;
6. notifications in-app, e-mail `AbonnementValide`, push.

Appelé par `AdminAbonnementController::valider()` (validation manuelle) **et**
par `AbonnementController::activerParCredit()` (crédit intégral). Toute
évolution de ces règles doit passer par ce service, sinon les deux circuits
divergent.

---

## 5. Points d'attention

- **Surplus de crédit.** Quand le crédit dépasse le prix du plan visé, le net est
  nul et le surplus n'est pas remboursé : il est intégré à
  `metadata.valeur_periode` (donc repris à la mise à niveau suivante) et affiché
  au client sur la page de souscription. Il n'est en revanche pas reporté sur un
  renouvellement au même plan, qui repart au prix catalogue.
- **Aucun remboursement en argent** : le crédit est une déduction.
- **Net nul sur GeniusPay** : le flux est court-circuité avant l'appel à la
  passerelle (aucune transaction n'est créée).
- **Validation tardive** : le montant net et le crédit sont figés au moment de
  la demande ; si l'administrateur valide plusieurs jours plus tard, la période
  démarre à la validation (léger avantage au client, jamais de perte).
- **`actingAs()` en test.** `actingAs()` réutilise l'instance de `User` : sa
  relation `abonnementActif` reste celle chargée par la requête précédente.
  Rafraîchir l'utilisateur entre deux souscriptions, sinon le crédit est calculé
  sur l'ancien abonnement.

---

## 6. Tests

- `tests/Feature/Abonnement/ActivationParCreditTest.php` (13 tests) — crédit
  intégral, crédit partiel, boutique offerte par le crédit, notification,
  blocage si demande en attente, **reprise de la valeur sur une mise à niveau
  ultérieure** (activation par crédit et paiement partiel), abonnement offert
  sans crédit.
- `tests/Feature/Abonnement/RenouvellementAbonnementTest.php` — périodes des
  trois cas.
- `tests/Feature/Abonnement/LimitesPlanRetrogradationTest.php` — quotas.
- `tests/Feature/Commercial/CommissionGenerationTest.php` et
  `tests/Feature/Notifications/AbonnementNotificationsTest.php` — effets de
  bord du chemin d'activation partagé.

```bash
php -d memory_limit=1G vendor/bin/phpunit tests/Feature/Abonnement
```
