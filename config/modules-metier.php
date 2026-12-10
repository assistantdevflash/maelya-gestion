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
        'tables' => ['pressing_depots', 'pressing_depot_retraits'],
        'menu' => [
            [
                'route' => 'dashboard.pressing.depots.index',
                'match' => 'dashboard.pressing.depots.*',
                'label' => 'Dépôts',
                'label_mobile' => 'Dépôts',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3',
            ],
            [
                'route' => 'dashboard.pressing.retraits',
                'match' => 'dashboard.pressing.retraits*',
                'label' => 'Retraits du jour',
                'label_mobile' => 'Retraits',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
            ],
            [
                'route' => 'dashboard.pressing.tarifs',
                'match' => 'dashboard.pressing.tarifs*',
                'label' => 'Tarifs',
                'label_mobile' => 'Tarifs',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z',
            ],
            [
                'route' => 'dashboard.pressing.statistiques',
                'match' => 'dashboard.pressing.statistiques*',
                'label' => 'Statistiques',
                'label_mobile' => 'Stats',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
            ],
        ],
    ],

    'lavage_auto' => [
        'libelle' => 'Lavage auto',
        'emoji' => '🚿',
        'description' => 'Véhicules, formules, carnets de lavages et production des laveurs.',
        'actif' => true,
        'route_prefix' => 'dashboard.lavage.',
        'feature' => null,
        'categorie_prestation' => 'Lavage auto',
        // Sans ces tables, le module est considéré indisponible : menu masqué
        // et routes en 404, sans régression pour les autres établissements.
        'tables' => ['lavage_passages', 'lavage_abonnements'],
        'menu' => [
            [
                'route' => 'dashboard.lavage.passages.index',
                'match' => 'dashboard.lavage.passages.*',
                'label' => 'Lavages',
                'label_mobile' => 'Lavages',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
            ],
            [
                'route' => 'dashboard.lavage.file',
                'match' => 'dashboard.lavage.file*',
                'label' => "File d'attente",
                'label_mobile' => 'File',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            [
                'route' => 'dashboard.lavage.abonnements.index',
                'match' => 'dashboard.lavage.abonnements.*',
                'label' => 'Carnets',
                'label_mobile' => 'Carnets',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z',
            ],
            [
                'route' => 'dashboard.lavage.vehicules.index',
                'match' => 'dashboard.lavage.vehicules.*',
                'label' => 'Véhicules',
                'label_mobile' => 'Véhicules',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M8 7h8M8 11h8M6 3h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2zm1 14h10',
            ],
            [
                'route' => 'dashboard.lavage.formules',
                'match' => 'dashboard.lavage.formules*',
                'label' => 'Formules',
                'label_mobile' => 'Formules',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z',
            ],
            [
                'route' => 'dashboard.lavage.statistiques',
                'match' => 'dashboard.lavage.statistiques*',
                'label' => 'Statistiques',
                'label_mobile' => 'Stats',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
            ],
        ],
    ],
    'restaurant' => [
        'libelle' => 'Restaurant',
        'emoji' => '🍽️',
        'description' => 'Salle, commandes, envoi en cuisine, menu et encaissement.',
        'actif' => true,
        'route_prefix' => 'dashboard.restaurant.',
        'feature' => null,
        'categorie_prestation' => 'Restaurant',
        // Sans ces tables, le module est considéré indisponible : menu masqué
        // et routes en 404, sans régression pour les autres établissements.
        'tables' => ['restaurant_commandes', 'restaurant_tables'],
        'menu' => [
            [
                'route' => 'dashboard.restaurant.commandes.index',
                'match' => 'dashboard.restaurant.commandes.*',
                'label' => 'Commandes',
                'label_mobile' => 'Commandes',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3',
            ],
            [
                'route' => 'dashboard.restaurant.salle',
                'match' => 'dashboard.restaurant.salle*',
                'label' => 'Salle',
                'label_mobile' => 'Salle',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M3 9h18M4.5 9L6 4h12l1.5 5M6 9v10m12-10v10M4 19h4m8 0h4',
            ],
            [
                'route' => 'dashboard.restaurant.cuisine',
                'match' => 'dashboard.restaurant.cuisine*',
                'label' => 'Cuisine',
                'label_mobile' => 'Cuisine',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657zM9.879 16.121A3 3 0 1012.015 11L11 14h2.879z',
            ],
            [
                'route' => 'dashboard.restaurant.menu',
                'match' => 'dashboard.restaurant.menu*',
                'label' => 'Menu',
                'label_mobile' => 'Menu',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
            ],
            [
                'route' => 'dashboard.restaurant.statistiques',
                'match' => 'dashboard.restaurant.statistiques*',
                'label' => 'Statistiques',
                'label_mobile' => 'Stats',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
            ],
        ],
    ],

    'salle_de_sport' => [
        'libelle' => 'Salle de sport',
        'emoji' => '💪',
        'description' => 'Membres, formules, abonnements, pointage et cours collectifs.',
        'actif' => true,
        'route_prefix' => 'dashboard.sport.',
        // Aucune restriction de plan : le module suit le type d'établissement.
        // La seule dépendance de plan concerne le paiement échelonné, qui
        // réutilise la feature `credits`.
        'feature' => null,
        'categorie_prestation' => 'Salle de sport',
        // Sans ces tables, le module est considéré indisponible : menu masqué
        // et routes en 404, sans régression pour les autres établissements.
        'tables' => ['sport_membres', 'sport_abonnements'],
        'menu' => [
            [
                'route' => 'dashboard.sport.accueil',
                'match' => 'dashboard.sport.accueil',
                'label' => 'Accueil / pointage',
                'label_mobile' => 'Pointage',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1',
            ],
            [
                'route' => 'dashboard.sport.membres.index',
                'match' => 'dashboard.sport.membres.*',
                'label' => 'Membres',
                'label_mobile' => 'Membres',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
            ],
            [
                'route' => 'dashboard.sport.abonnements.index',
                'match' => 'dashboard.sport.abonnements.*',
                'label' => 'Abonnements',
                'label_mobile' => 'Abos',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z',
            ],
            [
                'route' => 'dashboard.sport.cours.index',
                'match' => 'dashboard.sport.cours.*',
                'label' => 'Cours collectifs',
                'label_mobile' => 'Cours',
                'roles' => ['admin', 'gerant', 'employe'],
                'icon' => 'M8 7V3m8 4V3M4 11h16M5 11a7 7 0 0114 0v1H5v-1zM5 12h14v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6z',
            ],
            [
                'route' => 'dashboard.sport.formules',
                'match' => 'dashboard.sport.formules*',
                'label' => 'Formules',
                'label_mobile' => 'Formules',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z',
            ],
            [
                'route' => 'dashboard.sport.statistiques',
                'match' => 'dashboard.sport.statistiques*',
                'label' => 'Statistiques',
                'label_mobile' => 'Stats',
                'roles' => ['admin', 'gerant'],
                'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
            ],
        ],
    ],

];
