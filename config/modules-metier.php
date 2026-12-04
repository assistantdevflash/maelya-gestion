<?php

/**
 * Registre des modules métier.
 *
 * Un module n'est PAS une fonctionnalité de plan : il dépend du type
 * d'établissement (table `etablissement_types`, colonne `module_metier`).
 * Cette séparation permet à un pressing en essai de disposer de ses écrans,
 * sans les afficher à un salon de coiffure en Premium.
 *
 * Pour ajouter un module :
 *  1. ajouter une entrée ici ;
 *  2. rattacher un ou plusieurs types d'établissement au module depuis
 *     l'espace super admin ;
 *  3. créer les routes dans un groupe protégé par `module:{code}`.
 *
 * `actif = false` désactive le module sans supprimer les données.
 */
return [

    'pressing' => [
        'libelle' => 'Pressing / Laverie',
        'emoji' => '👕',
        'description' => 'Dépôts, retraits, statuts et encaissements des pièces.',
        'actif' => true,
        'route_prefix' => 'dashboard.pressing.',
        // Feature optionnelle pour les fonctions avancées. `null` = aucune
        // restriction de plan : le module est disponible dès que le type est
        // rattaché.
        'feature' => null,
        'categorie_prestation' => 'Pressing',
        // Tables nécessaires au module. Si l'une manque (code déployé avant
        // migration), le module est considéré indisponible : menu masqué,
        // routes en 404, aucune régression pour les autres établissements.
        'tables' => ['pressing_depots'],
        'menu' => [
            [
                'route' => 'dashboard.pressing.depots.index',
                'match' => 'dashboard.pressing.depots.*',
                'label' => 'Dépôts',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3',
            ],
            [
                'route' => 'dashboard.pressing.depots.create',
                'match' => 'dashboard.pressing.depots.create',
                'label' => 'Nouveau dépôt',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M12 6v6m0 0v6m0-6h6m-6 0H6',
            ],
            [
                'route' => 'dashboard.pressing.retraits',
                'match' => 'dashboard.pressing.retraits*',
                'label' => 'Retraits du jour',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
            ],
            [
                'route' => 'dashboard.pressing.tarifs',
                'match' => 'dashboard.pressing.tarifs*',
                'label' => 'Tarifs',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z',
            ],
            [
                'route' => 'dashboard.pressing.statistiques',
                'match' => 'dashboard.pressing.statistiques*',
                'label' => 'Statistiques',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
            ],
        ],
    ],

];
