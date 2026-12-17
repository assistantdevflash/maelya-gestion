<?php

namespace App\Support;

use App\Models\Institut;
use App\Models\PlanAbonnement;
use Illuminate\Support\Facades\Schema;

/**
 * Source unique de l'aide en ligne (Aide & FAQ) et de la documentation PDF.
 *
 * Les deux documents sont générés depuis ce tableau : ils ne peuvent plus
 * diverger. Les réponses qui dépendent de l'offre (prix, limites, inclus)
 * sont construites depuis la table `plans_abonnement` et la matrice
 * `config/plans-features.php` ; les catégories des modules métier ne sont
 * ajoutées que pour un établissement qui en dispose réellement.
 */
class Faq
{
    public const VERSION = 'v3';

    public const DATE = 'Décembre 2026';

    /** Délai de réponse du support annoncé au client (« en moins de 2h »). */
    public const SUPPORT = '2h';

    /** Repli quand la table des plans est vide (base non seedée) ou absente. */
    private const PLANS_PAR_DEFAUT = [
        ['nom' => 'Essai gratuit', 'slug' => 'essai', 'prix' => 0, 'essai' => true, 'duree_jours' => 14, 'max_instituts' => 1, 'max_employes' => 1],
        ['nom' => 'Premium', 'slug' => 'premium', 'prix' => 4900, 'essai' => false, 'duree_jours' => 30, 'max_instituts' => 1, 'max_employes' => 3],
        ['nom' => 'Premium+', 'slug' => 'premium-plus', 'prix' => 9900, 'essai' => false, 'duree_jours' => 30, 'max_instituts' => null, 'max_employes' => null],
    ];

    /** Libellés lisibles des fonctionnalités déclarées dans config/plans-features.php. */
    private const FEATURES_NOMS = [
        'prestations' => 'prestations',
        'caisse' => 'caisse',
        'clients' => 'clients',
        'rdv' => 'rendez-vous',
        'codes_reduction' => 'codes de réduction',
        'fidelite' => 'fidélité',
        'finances' => 'finances',
        'stock' => 'stock',
        'produits' => 'produits',
        'equipe' => 'équipe',
        'parrainage' => 'parrainage',
        'boutique' => 'boutique en ligne',
        'historique_export_pdf' => 'exports PDF',
        'caisse_impression' => 'impression de tickets',
    ];

    /** Couleurs par module métier (les libellés viennent de config/modules-metier.php). */
    private const COULEURS_MODULES = [
        'pressing' => ['#2563eb', '#eff6ff'],
        'restaurant' => ['#ea580c', '#fff7ed'],
        'salle_de_sport' => ['#16a34a', '#f0fdf4'],
        'lavage_auto' => ['#0891b2', '#ecfeff'],
    ];

    /**
     * Toutes les catégories visibles pour cet établissement.
     *
     * @return array<int, array{id:string, icon:string, color:string, bg:string, label:string, emoji?:string, faqs:array<int, array{q:string, a:string}>}>
     */
    public static function categories(?Institut $institut = null): array
    {
        $categories = self::categoriesGenerales($institut);

        $categorieModule = self::categorieModule($institut?->moduleMetier());

        if ($categorieModule) {
            // Juste après « Prise en main » : c'est ce que l'utilisateur d'un
            // pressing, d'un restaurant… cherche en premier.
            array_splice($categories, 1, 0, [$categorieModule]);
        }

        return $categories;
    }

    /** @param array<int, array> $categories */
    public static function totalQuestions(array $categories): int
    {
        return array_sum(array_map(fn (array $categorie) => count($categorie['faqs']), $categories));
    }

    /** Nombre de modules métier actifs (pressing, restaurant, sport, lavage). */
    public static function nbModulesMetier(): int
    {
        return collect(config('modules-metier', []))
            ->filter(fn ($module) => is_array($module) && ($module['actif'] ?? false))
            ->count();
    }

    // ─────────────────────────────────────────────────────────────────────
    // Assemblage
    // ─────────────────────────────────────────────────────────────────────

    private static function categoriesGenerales(?Institut $institut): array
    {
        $parId = [];

        foreach (self::categoriesHistoriques() as $categorie) {
            $parId[$categorie['id']] = $categorie;
        }

        // Les réponses qui dépendent de l'offre suivent la base, pas un texte figé.
        self::remplacerReponse($parId['demarrage'], 'Comment changer de plan', self::reponsePlans());
        self::remplacerReponse($parId['multi'], 'Comment gérer plusieurs établissements', self::reponseMultiInstituts());

        // La boutique en ligne a désormais sa propre catégorie.
        $parId['devis-factures']['label'] = 'Devis & Factures';
        $parId['devis-factures']['faqs'] = array_values(array_filter(
            $parId['devis-factures']['faqs'],
            fn (array $faq) => ! str_contains($faq['q'], 'boutique en ligne')
        ));

        foreach (self::questionsSupplementaires() as $id => $questions) {
            if (isset($parId[$id])) {
                $parId[$id]['faqs'] = array_merge($parId[$id]['faqs'], $questions);
            }
        }

        $parId['boutique'] = self::categorieBoutique($institut);
        $parId['abonnement'] = self::categorieAbonnement();
        $parId['application'] = self::categorieApplication();

        return array_values($parId);
    }

    /** @param array{faqs: array<int, array{q:string, a:string}>} $categorie */
    private static function remplacerReponse(array &$categorie, string $debutQuestion, string $reponse): void
    {
        foreach ($categorie['faqs'] as $i => $faq) {
            if (str_starts_with($faq['q'], $debutQuestion)) {
                $categorie['faqs'][$i]['a'] = $reponse;

                return;
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    // Offre réelle (plans)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Offre commerciale telle que paramétrée par le super admin.
     *
     * @return array<int, array{nom:string, slug:string, prix:int, essai:bool, max_instituts:?int, max_employes:?int}>
     */
    private static function plans(): array
    {
        if (! Schema::hasTable('plans_abonnement')) {
            return self::PLANS_PAR_DEFAUT;
        }

        $plans = PlanAbonnement::query()->where('actif', true)->orderBy('ordre')->get();

        if ($plans->isEmpty()) {
            return self::PLANS_PAR_DEFAUT;
        }

        return $plans->map(fn (PlanAbonnement $plan) => [
            'nom' => $plan->nom,
            'slug' => $plan->slug,
            'prix' => (int) $plan->prix,
            'essai' => $plan->duree_type === 'essai',
            'duree_jours' => (int) $plan->duree_jours,
            'max_instituts' => $plan->max_instituts,
            'max_employes' => $plan->max_employes,
        ])->all();
    }

    private static function reponsePlans(): string
    {
        $html = '<p>Allez dans <strong>Abonnement</strong> dans le menu. Choisissez votre plan et la durée de facturation '
            .'(mensuel, trimestre −5 %, semestre −10 %, annuel −15 %, triennal −20 %), puis réglez par '
            .'<strong>GeniusPay</strong> (Wave, Orange Money, MTN ou carte bancaire) ou par transfert mobile '
            .'Orange Money / Wave avec justificatif.</p><ul>';

        foreach (self::plans() as $plan) {
            if ($plan['essai']) {
                $details = 'gratuit pendant '.$plan['duree_jours'].' jours, accès complet à toutes les fonctionnalités, sans engagement';
            } else {
                $details = number_format($plan['prix'], 0, ',', ' ').' FCFA/mois — '
                    .self::libelleLimite($plan['max_instituts'], 'établissement', 'établissements').', '
                    .self::libelleLimite($plan['max_employes'], 'employé', 'employés');
            }

            $inclus = $plan['essai'] ? '' : self::inclusDuPlan($plan['slug']);

            $html .= '<li><strong>'.e($plan['nom']).'</strong> : '.$details
                .($inclus !== '' ? ' — inclus : '.$inclus : '').'</li>';
        }

        return $html.'</ul><div class="tip">Les prix, durées et limites affichés ici sont ceux de votre espace '
            .'Abonnement. La boutique en ligne est une option facturée en plus, par établissement.</div>';
    }

    private static function reponseMultiInstituts(): string
    {
        $details = collect(self::plans())
            ->reject(fn (array $plan) => $plan['essai'])
            ->map(fn (array $plan) => '<strong>'.e($plan['nom']).'</strong> : '
                .self::libelleLimite($plan['max_instituts'], 'établissement', 'établissements'))
            ->implode(' · ');

        return '<p>Selon votre plan ('.$details.'), créez plusieurs établissements depuis '
            .'<strong>Mes établissements</strong> → <strong>Nouvel établissement</strong>. Chaque établissement a ses '
            .'propres données (ventes, clients, stock, prestations, équipe, apparence, module métier) et son propre type '
            .'d\'activité. Basculez d\'un établissement à l\'autre depuis le sélecteur en haut de la barre latérale : '
            .'les données sont totalement indépendantes.</p>'
            .'<div class="tip">Le type d\'activité d\'un établissement ne peut être modifié que par l\'administrateur '
            .'de la plateforme (choisir un autre type reviendrait à changer de formule).</div>';
    }

    /** « établissements illimités », « 1 établissement », « jusqu'à 3 employés ». */
    private static function libelleLimite(?int $max, string $singulier, string $pluriel): string
    {
        if ($max === null) {
            return $pluriel.' illimités';
        }

        if ($max <= 1) {
            return '1 '.$singulier;
        }

        return 'jusqu\'à '.$max.' '.$pluriel;
    }

    /** Fonctionnalités incluses d'après la matrice réelle des plans. */
    private static function inclusDuPlan(string $slug): string
    {
        $features = config("plans-features.plans.{$slug}");

        if (! is_array($features) || $features === []) {
            return '';
        }

        if (in_array('*', $features, true)) {
            return 'toutes les fonctionnalités';
        }

        $noms = array_values(array_filter(array_map(
            fn (string $feature) => self::FEATURES_NOMS[$feature] ?? null,
            $features
        )));

        return implode(', ', $noms);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Questions ajoutées aux catégories historiques
    // ─────────────────────────────────────────────────────────────────────

    /** @return array<string, array<int, array{q:string, a:string}>> */
    private static function questionsSupplementaires(): array
    {
        return [
            'demarrage' => [
                [
                    'q' => 'Que contient mon tableau de bord ?',
                    'a' => <<<'HTML'
<p>Le <strong>Tableau de bord</strong> résume votre activité : chiffre d'affaires du jour et du mois, nombre de ventes, nouveaux clients, graphique des 30 derniers jours, alertes de stock, anniversaires de la journée et derniers rendez-vous.</p>
<div class="tip">Les chiffres sont mis en cache quelques minutes : si vous venez de saisir une vente ou une dépense, rechargez la page pour les voir à jour.</div>
HTML,
                ],
                [
                    'q' => 'Comment modifier les couleurs de mon établissement ?',
                    'a' => <<<'HTML'
<p>Allez dans <strong>Mes établissements</strong> → votre établissement → <strong>Apparence</strong>. Choisissez la <strong>couleur principale</strong>, la <strong>couleur secondaire</strong> et la <strong>couleur d'accent</strong> : un aperçu en temps réel montre le résultat.</p>
<p>Ces couleurs s'appliquent à vos <strong>factures</strong>, à vos <strong>e-mails</strong> et à votre <strong>boutique en ligne</strong>.</p>
HTML,
                ],
                [
                    'q' => 'Comment créer une prestation ou une catégorie de prestation ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Mon établissement</strong> → <strong>Prestations</strong> : cliquez sur <strong>Nouvelle prestation</strong> et renseignez le nom, la catégorie, le prix et la durée (utilisée pour les rendez-vous).</p>
<p>Les <strong>catégories de prestations</strong> (Entrées, Plats, Soins…) se gèrent depuis le bouton <strong>Catégories</strong> de la même page. Une prestation peut être désactivée sans être supprimée : elle reste dans l'historique.</p>
HTML,
                ],
            ],

            'caisse' => [
                [
                    'q' => 'Qu\'est-ce que la caisse simplifiée ?',
                    'a' => <<<'HTML'
<p>Depuis <strong>Caisse</strong>, le bouton <strong>Caisse simplifiée</strong> ouvre un écran de passage rapide pensé pour la vente au comptoir (commerce de détail) : on ajoute les articles au panier en scannant les codes-barres ou en tapant le code, puis on encaisse.</p>
<p>Elle est réservée au plan <strong>Premium+</strong> (et disponible pendant l'essai gratuit).</p>
HTML,
                ],
            ],

            'stock' => [
                [
                    'q' => 'Comment importer mes produits depuis un fichier CSV ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Produits</strong> → <strong>Importer</strong>, téléchargez le <strong>modèle CSV</strong> puis déposez votre fichier : une ligne par produit.</p>
<p>Colonnes attendues : <strong>nom</strong>, <strong>reference</strong>, <strong>prix_achat</strong>, <strong>prix_vente</strong>, <strong>stock</strong>, <strong>seuil_alerte</strong>, <strong>unite</strong>.</p>
HTML,
                ],
            ],

            'equipe' => [
                [
                    'q' => 'Qu\'est-ce que le journal d\'activité ?',
                    'a' => <<<'HTML'
<p>Le <strong>journal d'activité</strong> (dans <strong>Profil</strong>, pour les administrateurs et gérants) retrace toutes les actions sensibles de votre établissement : créations, modifications, suppressions, connexions, validations et annulations, avec l'auteur, la date et le détail.</p>
<p>Vous pouvez filtrer par <strong>action</strong>, par <strong>type d'élément</strong> (vente, client, rendez-vous, dépense…) ou par recherche libre.</p>
HTML,
                ],
            ],

            'devis-factures' => [
                [
                    'q' => 'Comment enregistrer un paiement ou relancer une facture ?',
                    'a' => <<<'HTML'
<p>Sur la <strong>fiche d'une facture</strong> :</p>
<ul>
    <li><strong>Enregistrer un paiement</strong> : montant, date et mode (espèces, Wave, Orange Money, carte, virement…). Un paiement partiel est possible, l'historique des paiements est conservé et le reste à payer est recalculé ;</li>
    <li><strong>Marquer comme payée</strong> : solde la facture en un clic ;</li>
    <li><strong>Relancer</strong> : envoie un e-mail de relance au client, avec l'historique des relances.</li>
</ul>
<p>L'échéance de la facture est indiquée sur la fiche et sur le PDF.</p>
HTML,
                ],
            ],

            'credits' => [
                [
                    'q' => 'Comment partager le suivi d\'un crédit avec mon client ?',
                    'a' => <<<'HTML'
<p>Chaque crédit dispose d'un <strong>lien public de suivi</strong> (sans compte à créer) à envoyer à votre client depuis la <strong>fiche du crédit</strong>, ou de la <strong>fiche de crédit PDF</strong> à partager par WhatsApp.</p>
<p>Le client y voit le montant restant et l'échéancier ; vous continuez de gérer les paiements depuis <strong>Crédits</strong>.</p>
HTML,
                ],
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    // Nouvelles catégories
    // ─────────────────────────────────────────────────────────────────────

    private static function categorieBoutique(?Institut $institut): array
    {
        $prixBoutique = number_format($institut?->getBoutiqueOptionPrixMensuel() ?? 3900, 0, ',', ' ');
        $reponseActivation = '<p>La boutique est une <strong>option payante</strong> ('.$prixBoutique.' FCFA/mois par '
            .'établissement), <strong>offerte pendant l\'essai gratuit</strong>.</p><ol>'
            .'<li><strong>Activez la boutique</strong> → Mes établissements → votre établissement → Boutique (ou Abonnement)</li>'
            .'<li><strong>Rendez vos produits visibles</strong> → Produits → « Visible en boutique »</li>'
            .'<li><strong>Configurez la livraison</strong> → Boutique → Configuration</li>'
            .'<li><strong>Gérez les commandes</strong> → Boutique → Commandes</li></ol>'
            .'<div class="tip">Votre boutique est en ligne à l\'adresse <strong>maelyagestion.com/shop/votre-slug</strong>.</div>';

        return [
            'id' => 'boutique',
            'icon' => 'M3 9l1.5-5h15L21 9M4 9v11h16V9M9 20v-6h6v6',
            'color' => '#0ea5e9',
            'bg' => '#f0f9ff',
            'label' => 'Boutique en ligne',
            'faqs' => [
                ['q' => 'Comment activer ma boutique en ligne ?', 'a' => $reponseActivation],
                [
                    'q' => 'Comment configurer la livraison (frais, délai, zones) ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Boutique</strong> → <strong>Configuration</strong> :</p>
<ul>
    <li><strong>Frais de livraison</strong> (mettez 0 pour une livraison gratuite) ;</li>
    <li><strong>Délai de livraison</strong> annoncé au client ;</li>
    <li><strong>Zones de livraison</strong> : chaque zone porte un nom et son propre tarif.</li>
</ul>
<div class="tip">Le client voit les frais et le délai dès son panier, avant de valider la commande.</div>
HTML,
                ],
                [
                    'q' => 'Comment traiter une commande ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Boutique</strong> → <strong>Commandes</strong>, chaque commande suit son statut : <strong>nouvelle</strong> → <strong>acceptée</strong> → <strong>en préparation</strong> → <strong>en livraison</strong> → <strong>livrée</strong> (ou <strong>annulée / refusée</strong>).</p>
<ul>
    <li>Le client est prévenu par e-mail à chaque changement de statut ;</li>
    <li><strong>Marquer comme payée</strong> au moment de la livraison (paiement en espèces) : la vente entre alors dans votre chiffre d'affaires ;</li>
    <li>La fiche commande donne le <strong>bon de livraison</strong> et la <strong>facture PDF</strong> ; la liste des commandes s'exporte.</li>
</ul>
HTML,
                ],
                [
                    'q' => 'Comment être averti d\'une nouvelle commande ?',
                    'a' => <<<'HTML'
<p>Dès qu'une commande est passée, vous recevez une <strong>notification</strong> dans l'application (cloche en haut à droite), un <strong>e-mail</strong> et un <strong>signal sonore</strong>. Un compteur de commandes en attente s'affiche sur <strong>Boutique → Commandes</strong> dans le menu et se met à jour automatiquement, sans recharger la page.</p>
<div class="tip">Laissez l'application ouverte sur un ordinateur du comptoir : le son signale chaque nouvelle commande.</div>
HTML,
                ],
                [
                    'q' => 'Comment mes clients suivent-ils leur commande ?',
                    'a' => <<<'HTML'
<p>Après la commande, le client reçoit un <strong>lien de suivi</strong> (e-mail) qui affiche l'état de sa commande sans créer de compte. Il peut aussi retrouver toutes ses commandes depuis la page <strong>« Mes commandes »</strong> de votre boutique, avec son e-mail ou son téléphone.</p>
<p>Avant que la commande ne soit acceptée, le client peut l'<strong>annuler lui-même</strong>.</p>
HTML,
                ],
                [
                    'q' => 'Comment promouvoir ma boutique (Meta / Facebook & Instagram) ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Boutique</strong> → <strong>Marketing</strong>, connectez votre <strong>pixel Meta</strong> (Facebook & Instagram) : les visites de votre boutique et les commandes sont alors remontées à Meta pour vos campagnes publicitaires. L'état « Connecté / Non connecté » s'affiche en haut de la page.</p>
<p>Chaque produit dispose d'un lien unique à partager (WhatsApp, réseaux sociaux) avec un aperçu soigné (photo, nom, prix).</p>
HTML,
                ],
            ],
        ];
    }

    private static function categorieAbonnement(): array
    {
        return [
            'id' => 'abonnement',
            'icon' => 'M2 8a2 2 0 012-2h16a2 2 0 012 2v8a2 2 0 01-2 2H4a2 2 0 01-2-2V8zm0 4h20',
            'color' => '#0d9488',
            'bg' => '#f0fdfa',
            'label' => 'Abonnement & Facturation',
            'faqs' => [
                [
                    'q' => 'Comment souscrire ou renouveler mon abonnement ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Abonnement</strong>, choisissez votre plan et la durée de facturation (mensuel, trimestre −5 %, semestre −10 %, annuel −15 %, triennal −20 %).</p>
<ol>
    <li><strong>GeniusPay</strong> : vous êtes redirigé vers la page de paiement sécurisée (Wave, Orange Money, MTN ou carte bancaire) ; l'abonnement est activé dès la confirmation du paiement ;</li>
    <li><strong>Transfert mobile Orange Money / Wave</strong> : indiquez la référence de la transaction et joignez le justificatif ; l'équipe Maëlya valide l'abonnement.</li>
</ol>
<div class="tip">Le renouvellement se fait de la même manière, et un passage à un plan supérieur dans la même commande crédite automatiquement les jours déjà payés.</div>
HTML,
                ],
                [
                    'q' => 'Où retrouver mes factures d\'abonnement ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Abonnement</strong> → <strong>Historique</strong> : chaque abonnement et chaque paiement disposent de leur <strong>facture PDF</strong> à télécharger.</p>
HTML,
                ],
                [
                    'q' => 'Que se passe-t-il quand mon abonnement expire ?',
                    'a' => <<<'HTML'
<p>Un <strong>plan payant</strong> expire à la date de fin de la période : vous disposez alors d'une <strong>période de sursis de 2 jours</strong> pendant laquelle l'application reste pleinement utilisable, avec une bannière d'avertissement.</p>
<p>Au-delà, l'accès au tableau de bord est bloqué jusqu'au renouvellement : vos données sont conservées et redeviennent accessibles dès le paiement. L'<strong>essai gratuit</strong> n'ouvre pas droit au sursis.</p>
HTML,
                ],
                [
                    'q' => 'Que se passe-t-il si je change de plan ?',
                    'a' => <<<'HTML'
<p><strong>Passage à un plan supérieur</strong> : immédiat, les limites en plus et les nouvelles fonctionnalités sont disponibles tout de suite.</p>
<p><strong>Rétrogradation</strong> : avant de valider, l'application affiche ce qui sera perdu (fonctionnalités retirées) et ce qui passera <strong>en sommeil</strong> (établissements ou employés au-delà des limites du nouveau plan). Rien n'est supprimé : tout revient si vous remontez de plan.</p>
HTML,
                ],
            ],
        ];
    }

    private static function categorieApplication(): array
    {
        return [
            'id' => 'application',
            'icon' => 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z',
            'color' => '#64748b',
            'bg' => '#f1f5f9',
            'label' => 'Application, thème & profil',
            'faqs' => [
                [
                    'q' => 'Comment installer Maëlya sur mon téléphone ?',
                    'a' => <<<'HTML'
<p>Maëlya est une application web installable (PWA) : aucun magasin d'applications n'est nécessaire.</p>
<ul>
    <li><strong>Android (Chrome)</strong> : tapez sur <strong>« Installer l'application »</strong> ou dans le menu du navigateur « Ajouter à l'écran d'accueil » ;</li>
    <li><strong>iPhone (Safari)</strong> : bouton <strong>Partager</strong> → « Sur l'écran d'accueil ».</li>
</ul>
<p>L'application s'installe comme une vraie app (icône, plein écran) et fonctionne en <strong>mode hors connexion</strong> pour la page de secours : une connexion reste nécessaire pour consulter et enregistrer vos données.</p>
HTML,
                ],
                [
                    'q' => 'Comment activer le mode sombre ?',
                    'a' => <<<'HTML'
<p>Utilisez le sélecteur de thème (icônes soleil / lune) en bas de la barre latérale : <strong>Clair</strong>, <strong>Sombre</strong> ou <strong>Système</strong> (suit le réglage de l'appareil). Le choix est mémorisé sur chaque appareil.</p>
HTML,
                ],
                [
                    'q' => 'Comment modifier mon profil ou mon mot de passe ?',
                    'a' => <<<'HTML'
<p>Dans <strong>Profil</strong> (menu <strong>Compte</strong>, ou votre nom en bas de la barre latérale) :</p>
<ul>
    <li><strong>Informations personnelles</strong> : prénom, nom, e-mail, téléphone ;</li>
    <li><strong>Sécurité</strong> : mot de passe actuel, nouveau mot de passe (8 caractères minimum) et confirmation ;</li>
    <li><strong>Journal d'activité</strong> : pour les administrateurs et gérants.</li>
</ul>
HTML,
                ],
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    // Modules métier (affichés uniquement pour l'établissement concerné)
    // ─────────────────────────────────────────────────────────────────────

    private static function categorieModule(?string $module): ?array
    {
        return match ($module) {
            'pressing' => self::categoriePressing(),
            'restaurant' => self::categorieRestaurant(),
            'salle_de_sport' => self::categorieSalleDeSport(),
            'lavage_auto' => self::categorieLavageAuto(),
            default => null,
        };
    }

    /**
     * Enveloppe commune des catégories de module : libellé, emoji et couleurs
     * viennent de config/modules-metier.php, ce qui suit automatiquement.
     *
     * @param  array<int, array{q:string, a:string}>  $faqs
     * @return array{id:string, icon:string, color:string, bg:string, label:string, emoji:string, faqs:array<int, array{q:string, a:string}>}
     */
    private static function categorieDeModule(string $module, string $id, array $faqs): array
    {
        $config = (array) config('modules-metier.'.$module, []);
        [$color, $bg] = self::COULEURS_MODULES[$module] ?? ['#6b7280', '#f3f4f6'];

        return [
            'id' => $id,
            'icon' => '',
            'emoji' => (string) ($config['emoji'] ?? '🧩'),
            'color' => $color,
            'bg' => $bg,
            'label' => ($config['libelle'] ?? $module).' — module métier',
            'faqs' => $faqs,
        ];
    }

    private static function categoriePressing(): array
    {
        return self::categorieDeModule('pressing', 'module_pressing', [
            [
                'q' => 'Comment enregistrer un dépôt au pressing ?',
                'a' => <<<'HTML'
<p>Dans <strong>Dépôts</strong> → <strong>Nouveau dépôt</strong> : choisissez un client existant ou un client de passage (nom + téléphone), ajoutez une ou plusieurs lignes d'articles (désignation, type de pièce, quantité, prix unitaire, options, observations), indiquez la <strong>date de retrait promise</strong> puis validez.</p>
<p>Un <strong>numéro de ticket unique</strong> est généré (format <code>P-YYMMDD-XXXX</code>), avec un <strong>code de retrait court</strong>. Le total est calculé par le serveur à partir de votre grille tarifaire.</p>
HTML,
            ],
            [
                'q' => 'Comment faire évoluer le statut d\'un dépôt ?',
                'a' => <<<'HTML'
<p>Un dépôt passe successivement par : <strong>déposé</strong> → <strong>en traitement</strong> → <strong>prêt</strong> → <strong>partiellement retiré</strong> → <strong>retiré</strong> (ou <strong>annulé</strong>).</p>
<p>Depuis la <strong>fiche du dépôt</strong>, les boutons d'action n'affichent que les transitions autorisées ; chaque changement de statut est historisé avec son auteur et un commentaire facultatif.</p>
HTML,
            ],
            [
                'q' => 'Comment gérer un retrait partiel ?',
                'a' => <<<'HTML'
<p>Sur la fiche d'un dépôt <strong>prêt</strong> ou déjà partiellement retiré, la section <strong>« Retirer les articles »</strong> liste les lignes restantes : cochez les pièces retirées, ajustez la quantité si besoin, puis <strong>Valider le retrait</strong>.</p>
<p>Le dépôt passe en <em>partiellement retiré</em>, ou en <em>retiré</em> quand tout a été repris. Un dépôt dont des articles ont déjà été retirés ne peut plus être annulé.</p>
HTML,
            ],
            [
                'q' => 'Comment encaisser un dépôt ?',
                'a' => <<<'HTML'
<p>Vous pouvez encaisser <strong>à la création</strong>, <strong>au retrait</strong>, ou prendre un <strong>acompte</strong> puis le solde. Chaque encaissement crée une <strong>vente réelle</strong> rattachée au dépôt : elle apparaît donc dans l'historique des ventes, les tickets et les rapports financiers.</p>
<p>Le dépôt affiche son statut de paiement : <strong>impayé</strong>, <strong>partiel</strong> ou <strong>payé</strong>.</p>
HTML,
            ],
            [
                'q' => 'Comment imprimer le ticket et partager le suivi avec le client ?',
                'a' => <<<'HTML'
<p>Le ticket du dépôt s'imprime au format rouleau 80 mm directement depuis la fiche (bouton <strong>Imprimer</strong>), avec une <strong>barre d'état</strong> de la pièce.</p>
<p>Un <strong>lien public de suivi</strong> (signé, sans compte) permet au client d'ouvrir son ticket et de suivre l'état du dépôt. Sur mobile, l'impression passe par la feuille de partage du téléphone.</p>
HTML,
            ],
            [
                'q' => 'Comment configurer mes tarifs pressing ?',
                'a' => <<<'HTML'
<p>Dans <strong>Tarifs</strong>, le module reprend votre catalogue de prestations (catégorie « Pressing ») : ajoutez ou modifiez les articles et leurs prix.</p>
<p>Le prix d'une pièce est la <strong>somme des services cochés</strong> (lavage, séchage, repassage…) selon votre grille par catégorie ; un prix saisi à la main prime toujours sur le calcul.</p>
HTML,
            ],
            [
                'q' => 'Comment voir les dépôts à rendre aujourd\'hui et mes statistiques ?',
                'a' => <<<'HTML'
<p><strong>Retraits du jour</strong> liste les dépôts dont la date de retrait promise est aujourd'hui ou dépassée, avec deux actions rapides : <strong>Marquer prêt</strong> et <strong>Retirer</strong>.</p>
<p><strong>Statistiques</strong> résume l'activité du module (dépôts, pièces, recette). Les dépôts sont aussi retrouvables depuis la <strong>recherche globale</strong> par numéro, code de retrait, nom ou téléphone du client.</p>
HTML,
            ],
        ]);
    }

    private static function categorieRestaurant(): array
    {
        return self::categorieDeModule('restaurant', 'module_restaurant', [
            [
                'q' => 'Comment gérer ma salle et mes tables ?',
                'a' => <<<'HTML'
<p>L'écran <strong>Salle</strong> affiche vos tables en grille (nom, zone — salle, terrasse, bar… —, capacité), avec leur état <strong>libre</strong> ou <strong>occupée</strong> déduit des commandes en cours.</p>
<p>Vous ouvrez une commande sur une table ou vous la modifiez d'un clic ; une table peut être désactivée sans effacer l'historique des commandes passées.</p>
HTML,
            ],
            [
                'q' => 'Comment prendre une commande et l\'envoyer en cuisine ?',
                'a' => <<<'HTML'
<p>Depuis <strong>Commandes</strong> → <strong>Nouvelle commande</strong> : choisissez le service (<strong>sur place</strong> avec table, <strong>à emporter</strong> ou <strong>livraison</strong>), le nombre de couverts et éventuellement le client, puis ajoutez les plats et leurs notes (« sans oignon », « bien cuit »).</p>
<p><strong>Envoyer en cuisine</strong> passe les lignes en préparation. L'écran <strong>Cuisine</strong> liste les plats à préparer par table, triés par ancienneté, et se rafraîchit tout seul toutes les 30 secondes : la cuisine tape <strong>Prêt</strong> sur chaque ligne.</p>
HTML,
            ],
            [
                'q' => 'Comment encaisser et clôturer une commande ?',
                'a' => <<<'HTML'
<p>Quand les plats sont apportés en salle, le bouton <strong>Plats remis au client</strong> marque les lignes restantes comme servies (la table reste occupée tant que la commande n'est pas payée).</p>
<p>L'<strong>encaissement</strong> est une action explicite : choisissez le mode de paiement (espèces, Wave, Orange Money, carte, mixte), appliquez un code de réduction ou un avoir si besoin, puis validez. Le <strong>ticket</strong> imprimable est généré (format 80 mm).</p>
HTML,
            ],
            [
                'q' => 'Comment composer la carte (menu) ?',
                'a' => <<<'HTML'
<p>Dans <strong>Menu</strong>, créez vos <strong>sections</strong> (Entrées, Plats, Grillades, Boissons, Desserts…) et ajoutez les <strong>plats</strong> avec leur prix, leur temps de préparation, leur description et une <strong>photo</strong>.</p>
<p>Le bouton <strong>« En ligne »</strong> sur la ligne du plat le propose à la vente sur votre boutique en ligne, avec un prix en ligne facultatif. Retirer une section de la carte ne supprime ni la catégorie ni ses plats.</p>
HTML,
            ],
            [
                'q' => 'Comment fonctionne le menu du jour ?',
                'a' => <<<'HTML'
<p>Dans <strong>Menu</strong>, l'<strong>étoile</strong> sur chaque plat l'ajoute ou le retire du <strong>menu du jour</strong> (sans recharger la page), et le bouton <strong>activer / désactiver</strong> publie ou masque le menu du jour d'un seul clic.</p>
<p>Le menu du jour est mis en avant sur votre fiche de menu publique et votre vitrine, avec le nom de la catégorie affiché sous chaque plat.</p>
HTML,
            ],
            [
                'q' => 'Comment partager ma carte publique (QR code) ?',
                'a' => <<<'HTML'
<p>Le module génère une <strong>fiche de menu publique</strong> à l'adresse <strong>maelyagestion.com/menu/votre-slug</strong>, aux couleurs de votre établissement, avec un <strong>QR code</strong> à imprimer depuis l'écran Menu (carte « Fiche de menu »).</p>
<p>La page s'imprime proprement (une feuille de style dédiée masque les boutons) et propose un bouton <strong>« Commander en ligne »</strong> quand la boutique est active.</p>
HTML,
            ],
            [
                'q' => 'Puis-je vendre mes plats en ligne ?',
                'a' => <<<'HTML'
<p>Oui, si votre <strong>boutique en ligne</strong> est active : les plats marqués « En ligne » apparaissent dans une section <strong>« Notre carte »</strong> de la boutique, avec photo, description et prix.</p>
<p>Les commandes en ligne arrivent dans <strong>Commandes</strong> avec les mêmes étapes que sur place (acceptation, préparation, livraison, encaissement) et les mêmes notifications (cloche, e-mail, son).</p>
HTML,
            ],
        ]);
    }

    private static function categorieSalleDeSport(): array
    {
        return self::categorieDeModule('salle_de_sport', 'module_salle_de_sport', [
            [
                'q' => 'Comment enregistrer un membre ?',
                'a' => <<<'HTML'
<p>Dans <strong>Membres</strong> → <strong>Nouveau membre</strong> (ou <strong>création éclair</strong> depuis l'accueil) : prénom et nom, téléphone, e-mail, date de naissance et notes éventuelles. La fiche membre centralise les abonnements, les pointages, les cours et les paiements.</p>
HTML,
            ],
            [
                'q' => 'Comment créer une formule et souscrire un abonnement ?',
                'a' => <<<'HTML'
<p>Dans <strong>Formules</strong>, définissez vos offres (nom, durée, nombre de séances, prix). Puis dans <strong>Abonnements</strong> → <strong>Nouvelle souscription</strong> : choisissez le membre, la formule et le mode de paiement.</p>
<p>La <strong>fiche d'abonnement</strong> s'imprime en PDF pour le membre. Deux actions restent disponibles : <strong>encaisser</strong> un paiement (total ou complément) et <strong>renouveler</strong> l'abonnement en un clic.</p>
HTML,
            ],
            [
                'q' => 'Comment suspendre ou annuler un abonnement ?',
                'a' => <<<'HTML'
<p>Sur la fiche d'abonnement, un administrateur ou un gérant peut <strong>suspendre</strong> l'abonnement (il ne couvre plus les entrées), le <strong>réactiver</strong> ou l'<strong>annuler</strong>. L'historique des paiements est conservé.</p>
HTML,
            ],
            [
                'q' => 'Comment fonctionne le pointage des entrées ?',
                'a' => <<<'HTML'
<p>L'écran <strong>Accueil / pointage</strong> est le comptoir de la salle : <strong>1. Choisir le membre</strong> (recherche par nom, téléphone ou numéro, plus les 8 derniers venus), puis <strong>2. Enregistrer l'entrée</strong>.</p>
<ul>
    <li>Si le membre est couvert par une formule : bandeau vert avec les séances restantes et le bouton <strong>Pointer l'entrée</strong> ;</li>
    <li>Sinon : bandeau ambre avec le montant, le mode d'encaissement et le bouton <strong>Encaisser et pointer</strong>.</li>
</ul>
HTML,
            ],
            [
                'q' => 'Comment gérer les cours collectifs ?',
                'a' => <<<'HTML'
<p>Dans <strong>Cours</strong>, créez les créneaux (nom, coach, jour, heure, capacité). L'accueil affiche les <strong>cours du jour</strong> avec le nombre d'inscrits et un badge <em>complet</em> ; le bouton <strong>Inscrire</strong> recherche un membre et l'inscrit immédiatement.</p>
<p>Depuis le planning, vous pouvez modifier ou supprimer un cours et saisir les <strong>présences / absences</strong> de chaque inscrit.</p>
HTML,
            ],
            [
                'q' => 'Où voir les statistiques de ma salle ?',
                'a' => <<<'HTML'
<p>Dans <strong>Statistiques</strong> : pointages, entrées couvertes par abonnement ou payées à l'unité, abonnements en cours et arrives à échéance, taux de présence aux cours, chiffre d'affaires du module.</p>
HTML,
            ],
        ]);
    }

    private static function categorieLavageAuto(): array
    {
        return self::categorieDeModule('lavage_auto', 'module_lavage_auto', [
            [
                'q' => 'Comment enregistrer un lavage ?',
                'a' => <<<'HTML'
<p>Dans <strong>Lavages</strong> → <strong>Nouveau lavage</strong> : recherchez le véhicule par <strong>plaque</strong> (ou saisissez la plaque, la fiche véhicule est créée automatiquement), choisissez le client ou un client de passage, ajoutez une ou plusieurs <strong>formules</strong>, le laveur affecté et, si besoin, un encaissement immédiat.</p>
<p>Un numéro unique (format <code>L-YYMMDD-0001</code>) et un code de suivi sont générés.</p>
HTML,
            ],
            [
                'q' => 'Comment suivre un lavage et sa file d\'attente ?',
                'a' => <<<'HTML'
<p>Un lavage suit les statuts <strong>en attente</strong> → <strong>en cours</strong> → <strong>terminé</strong> (ou <strong>annulé</strong>). La <strong>file d'attente</strong> montre les véhicules à laver dans l'ordre d'arrivée, et la fiche lavage donne les actions contextuelles : <em>Démarrer</em>, <em>Terminer</em>, encaisser le solde, imprimer le ticket, partager le lien de suivi.</p>
HTML,
            ],
            [
                'q' => 'Comment fonctionnent les carnets de lavages ?',
                'a' => <<<'HTML'
<p>Les <strong>carnets</strong> sont des forfaits prépayés (par exemple 10 lavages pour un véhicule) : le client règle une fois et chaque passage décompte une prestation du carnet.</p>
<p>À la création d'un lavage, sélectionnez le carnet du véhicule pour régler sans encaissement ; chaque carnet dispose de sa fiche imprimable et les lavages couverts n'y figurent pas comme impayés.</p>
HTML,
            ],
            [
                'q' => 'Comment gérer mes véhicules et leurs immatriculations ?',
                'a' => <<<'HTML'
<p>Dans <strong>Véhicules</strong>, chaque véhicule a une fiche : plaque, type, marque, modèle, couleur et client propriétaire. Le champ plaque applique le <strong>masque des immatriculations ivoiriennes</strong> et accepte les plaques des pays voisins.</p>
<p>Une recherche par plaque est disponible depuis l'accueil et dans la recherche globale. Un véhicule peut être archivé ou supprimé s'il n'a aucun lavage.</p>
HTML,
            ],
            [
                'q' => 'Comment configurer les catégories de véhicule et les formules ?',
                'a' => <<<'HTML'
<p>Dans <strong>Formules</strong>, créez vos prestations (lavage simple, complet, aspiration…) et, par <strong>catégorie de véhicule</strong> (citadine, berline, SUV…), le tarif applicable à chaque formule.</p>
HTML,
            ],
            [
                'q' => 'Comment partager le suivi du lavage et voir la production des laveurs ?',
                'a' => <<<'HTML'
<p>Le <strong>ticket</strong> et le <strong>lien de suivi public</strong> (sans compte) sont accessibles depuis la fiche lavage : le client suit l'avancement de son véhicule et le ticket s'imprime en rouleau 80 mm.</p>
<p>Les <strong>Statistiques</strong> donnent les lavages, la recette, le temps moyen et la <strong>production par employé</strong> (nombre de lavages et recette par laveur).</p>
HTML,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // Contenu historique (repris à l'identique de l'ancienne page FAQ)
    // ─────────────────────────────────────────────────────────────────────

    /** @return array<int, array> */
    private static function categoriesHistoriques(): array
    {
        return [
            [
                'id' => 'demarrage',
                'icon' => 'M13 10V3L4 14h7v7l9-11h-7z',
                'color' => '#f59e0b',
                'bg' => '#fffbeb',
                'label' => 'Prise en main',
                'faqs' => [
                    [
                        'q' => 'Comment démarrer rapidement avec Maëlya ?',
                        'a' => '<p>Voici les 5 étapes pour être opérationnel en quelques minutes :</p>
                        <ol>
                            <li><strong>Configurez votre établissement</strong> → Mes établissements → Modifier (nom, logo, adresse, téléphone, horaires)</li>
                            <li><strong>Ajoutez vos prestations</strong> → Prestations → Nouvelle prestation (nom + prix)</li>
                            <li><strong>Ajoutez vos produits</strong> (optionnel) → Produits → Nouveau produit (nom, prix de vente, stock initial)</li>
                            <li><strong>Faites votre première vente</strong> → Caisse → sélectionnez les articles → choisissez le mode de paiement → Valider</li>
                            <li><strong>Ajoutez votre équipe</strong> (si applicable) → Mon équipe → Inviter</li>
                        </ol>
                        <div class="tip">Commencez par la Caisse — c\'est le cœur de l\'application !</div>',
                    ],
                    [
                        'q' => 'Comment configurer mon établissement (logo, nom, adresse) ?',
                        'a' => '<p>Allez dans <strong>Mes établissements</strong> depuis le menu. Cliquez sur votre établissement puis <strong>Modifier</strong>. Vous pouvez y renseigner :</p>
                        <ul>
                            <li>Nom de l\'établissement et description</li>
                            <li>Logo (cliquez sur l\'icône d\'upload)</li>
                            <li>Adresse, téléphone, email</li>
                            <li>Horaires d\'ouverture</li>
                            <li>Activer/désactiver la page vitrine publique et la réservation en ligne</li>
                        </ul>
                        <div class="tip">Votre logo et vos informations apparaissent sur les tickets, factures et votre page vitrine publique.</div>',
                    ],
                    [
                        'q' => 'Comment changer de plan / m\'abonner ?',
                        'a' => '<p>Allez dans <strong>Abonnement</strong> dans le menu. Choisissez votre plan et réglez par <strong>Orange Money ou Wave</strong>. Aucune carte bancaire nécessaire.</p>
                        <ul>
                            <li><strong>Essai gratuit</strong> (14 jours) : accès complet à toutes les fonctionnalités, sans engagement</li>
                            <li><strong>Premium</strong> (4 900 FCFA/mois) : caisse, clients, RDV, prestations, stock, produits, fidélité, finances, équipe, vitrine, réservation en ligne, codes de réduction</li>
                            <li><strong>Premium+</strong> (9 900 FCFA/mois) : tout Premium + multi-établissements (jusqu\'à 3), jusqu\'à 10 employés par établissement, vente à crédit, comparatif, scanner code-barres</li>
                            <li><strong>Ultra</strong> (24 900 FCFA/mois) : tout Premium+ + établissements illimités, employés illimités, support prioritaire</li>
                        </ul>',
                    ],
                ],
            ],
            [
                'id' => 'caisse',
                'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4m1.6 8a2 2 0 100 4 2 2 0 000-4zm10 0a2 2 0 100 4 2 2 0 000-4z',
                'color' => '#3b82f6',
                'bg' => '#eff6ff',
                'label' => 'Caisse & Ventes',
                'faqs' => [
                    [
                        'q' => 'Comment enregistrer une vente ?',
                        'a' => '<p>Allez dans <strong>Caisse</strong> :</p>
                        <ol>
                            <li>Sélectionnez les prestations ou produits dans le catalogue</li>
                            <li>Associez un client (optionnel — recherche rapide ou création à la volée)</li>
                            <li>Appliquez un code de réduction si besoin</li>
                            <li>Choisissez le mode de paiement : <strong>Espèces, Wave, Orange Money, Carte, Mixte</strong> ou <strong>Crédit</strong></li>
                            <li>Cliquez <strong>Valider la vente</strong></li>
                        </ol>
                        <div class="tip">Un numéro de vente unique est généré automatiquement (format V-XXXXXXXX). Le ticket est partageable par WhatsApp.</div>',
                    ],
                    [
                        'q' => 'Comment envoyer un ticket de caisse au client ?',
                        'a' => '<p>Depuis le <strong>détail d\'une vente</strong> (Ventes → cliquer sur une vente) :</p>
                        <ul>
                            <li><strong>Par WhatsApp</strong> : le bouton "Envoyer ticket par WhatsApp" crée un message pré-rempli avec le lien du ticket. Disponible si le client a un numéro de téléphone.</li>
                            <li><strong>Ticket PDF imprimable</strong> : bouton "Télécharger le ticket" — format A4 avec logo et détail du panier (disponible avec le plan Premium).</li>
                            <li><strong>Facture PDF</strong> : bouton "Télécharger la facture" avec numéro de facture auto-généré (Premium).</li>
                        </ul>',
                    ],
                    [
                        'q' => 'Comment annuler une vente ?',
                        'a' => '<p>Dans le <strong>détail de la vente</strong>, cliquez sur <strong>Annuler la vente</strong> (bouton rouge, réservé aux administrateurs). Vous devez choisir un motif d\'annulation. Le stock des produits est restauré automatiquement et les points de fidélité sont reversés.</p>
                        <div class="warn">Cette action est irréversible. Préférez créer un avoir si vous souhaitez un remboursement partiel.</div>',
                    ],
                    [
                        'q' => 'Comment créer un avoir (remboursement partiel) ?',
                        'a' => '<p>Dans le <strong>détail d\'une vente validée</strong>, cliquez sur <strong>Créer un avoir</strong>. Saisissez le montant et le motif. Un code de réduction est généré automatiquement, utilisable par le client lors d\'une prochaine vente.</p>',
                    ],
                    [
                        'q' => 'Comment envoyer un sondage de satisfaction après une vente ?',
                        'a' => '<p>Dans le <strong>détail d\'une vente validée</strong>, section "Sondage satisfaction" :</p>
                        <ul>
                            <li>Si aucun lien n\'existe : cliquez <strong>Générer lien sondage</strong></li>
                            <li>Puis envoyez par <strong>Email</strong> (si le client a une adresse email) ou par <strong>WhatsApp</strong></li>
                            <li>Le client reçoit un lien unique pour noter son expérience de 1 à 5 étoiles et laisser un commentaire</li>
                        </ul>
                        <div class="tip">Pour les rendez-vous, le sondage est créé et envoyé automatiquement quand vous marquez le RDV comme "Terminé".</div>',
                    ],
                    [
                        'q' => 'Comment utiliser les brouillons de caisse ?',
                        'a' => '<p>Sur la page <strong>Caisse</strong>, cliquez sur <strong>Brouillons</strong>. Vous pouvez sauvegarder une vente en cours et la reprendre plus tard — utile si vous devez interrompre une transaction ou si un client hésite.</p>',
                    ],
                    [
                        'q' => 'Comment scanner les codes-barres des produits ?',
                        'a' => '<p>Disponible pendant l\'<strong>essai gratuit</strong> et avec les plans <strong>Premium+</strong> et <strong>Ultra</strong>. Deux options :</p>
                        <ul>
                            <li><strong>Caméra du téléphone</strong> : dans l\'onglet Produits, cliquez sur "Scanner" → visez le code-barres → le produit s\'ajoute automatiquement au panier</li>
                            <li><strong>Scanner externe USB/Bluetooth</strong> : branchez votre scanner, placez le curseur dans le champ "Scanner externe ou saisir code-barres", scannez → le produit s\'ajoute automatiquement</li>
                        </ul>
                        <div class="tip">Les scanners externes fonctionnent comme un clavier : ils tapent le code et appuient sur Entrée automatiquement.</div>',
                    ],
                    [
                        'q' => 'Quels modes de paiement sont disponibles ?',
                        'a' => '<p>La caisse accepte 5 modes de paiement :</p>
                        <ul>
                            <li><strong>Espèces</strong> : paiement en cash</li>
                            <li><strong>Mobile Money</strong> : Wave ou Orange Money</li>
                            <li><strong>Carte bancaire</strong> : paiement par carte</li>
                            <li><strong>Mixte</strong> : combinaison espèces + mobile money + carte</li>
                            <li><strong>Crédit</strong> : vente à crédit avec apport initial et échéancier (Premium+)</li>
                        </ul>',
                    ],
                ],
            ],
            [
                'id' => 'rdv',
                'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                'color' => '#8b5cf6',
                'bg' => '#f5f3ff',
                'label' => 'Rendez-vous & Agenda',
                'faqs' => [
                    [
                        'q' => 'Comment créer un rendez-vous ?',
                        'a' => '<p>Allez dans <strong>Rendez-vous</strong> → <strong>Nouveau RDV</strong>. Renseignez :</p>
                        <ul>
                            <li>Client (existant dans la liste ou à créer)</li>
                            <li>Date et heure de début</li>
                            <li>Durée estimée</li>
                            <li>Prestations prévues</li>
                            <li>Employé assigné (optionnel)</li>
                            <li>Notes éventuelles</li>
                        </ul>
                        <div class="tip">Un email de confirmation est envoyé automatiquement au client s\'il a une adresse email renseignée.</div>',
                    ],
                    [
                        'q' => 'Comment utiliser le calendrier interactif ?',
                        'a' => '<p>Dans <strong>Rendez-vous</strong>, cliquez sur l\'onglet <strong>Calendrier</strong>. Vous visualisez tous vos RDV en vue semaine, mois, jour ou liste. Vous pouvez <strong>déplacer un rendez-vous en le glissant-déposant</strong> (drag & drop) vers un autre créneau. Cliquez sur un RDV pour voir ou modifier son détail.</p>',
                    ],
                    [
                        'q' => 'Comment marquer un RDV comme terminé ?',
                        'a' => '<p>Dans la liste des rendez-vous ou dans le détail d\'un RDV, cliquez sur le bouton <strong>Terminé</strong>. Cela :</p>
                        <ol>
                            <li>Marque le RDV comme terminé dans le planning</li>
                            <li>Crée automatiquement un lien de sondage de satisfaction</li>
                            <li>Envoie automatiquement l\'email de sondage au client (s\'il a un email)</li>
                        </ol>
                        <div class="tip">Vous pouvez aussi <strong>encaisser directement</strong> depuis un RDV : le panier est pré-rempli avec les prestations du rendez-vous.</div>',
                    ],
                    [
                        'q' => 'Comment fonctionnent les réservations en ligne ?',
                        'a' => '<p>Les clients peuvent réserver depuis votre <strong>page vitrine publique</strong> (si activée). La réservation arrive dans votre agenda avec le statut "En attente de confirmation". Vous recevez une notification et pouvez <strong>confirmer ou refuser</strong> la réservation. Un email est envoyé automatiquement au client à chaque changement de statut.</p>',
                    ],
                ],
            ],
            [
                'id' => 'clients',
                'icon' => 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75M13 7a4 4 0 11-8 0 4 4 0 018 0z',
                'color' => '#ec4899',
                'bg' => '#fdf2f8',
                'label' => 'Clients & Fidélité',
                'faqs' => [
                    [
                        'q' => 'Comment ajouter un client ?',
                        'a' => '<p>Allez dans <strong>Clients</strong> → <strong>Nouveau client</strong>. Renseignez le prénom, nom, téléphone, email et date d\'anniversaire. La date d\'anniversaire permet d\'envoyer automatiquement un code cadeau le jour J.</p>',
                    ],
                    [
                        'q' => 'Que contient la fiche d\'un client ?',
                        'a' => '<p>Chaque client possède une fiche complète avec :</p>
                        <ul>
                            <li>Informations de contact (nom, téléphone, email, adresse)</li>
                            <li>Historique complet des ventes et rendez-vous</li>
                            <li>Points de fidélité accumulés et historique détaillé</li>
                            <li>Codes cadeaux reçus et utilisés</li>
                            <li>Galerie photos avant/après</li>
                            <li>Crédits en cours (si applicable)</li>
                        </ul>',
                    ],
                    [
                        'q' => 'Comment fonctionne le programme de fidélité ?',
                        'a' => '<p>Chaque vente génère automatiquement des <strong>points de fidélité</strong> pour le client. Depuis <strong>Fidélité</strong>, vous configurez :</p>
                        <ul>
                            <li><strong>La tranche FCFA</strong> : montant de vente qui donne droit à des points (ex: 1 000 FCFA = X points)</li>
                            <li><strong>Le seuil de récompense</strong> : nombre de points pour déclencher un cadeau</li>
                            <li><strong>Le type et la valeur de la récompense</strong> : pourcentage de réduction ou montant fixe</li>
                        </ul>
                        <div class="tip">Un code cadeau est généré automatiquement quand un client atteint un palier, et aussi le jour de son anniversaire !</div>',
                    ],
                    [
                        'q' => 'Comment utiliser la galerie photos avant/après ?',
                        'a' => '<p>Dans la <strong>fiche d\'un client</strong>, cliquez sur l\'onglet <strong>Galerie photos</strong>. Vous pouvez télécharger des photos avant/après pour chaque prestation réalisée. Les photos sont classées par date et vous pouvez les visualiser en plein écran. C\'est votre portfolio pour montrer vos résultats.</p>',
                    ],
                    [
                        'q' => 'Comment gérer les avis clients ?',
                        'a' => '<p>Dans <strong>Avis clients</strong> (menu accessible aux administrateurs), vous voyez tous les avis soumis via les sondages de satisfaction. Vous pouvez :</p>
                        <ul>
                            <li><strong>Approuver</strong> : l\'avis et sa note en étoiles apparaissent sur votre page vitrine publique</li>
                            <li><strong>Rejeter</strong> : l\'avis n\'est pas publié</li>
                        </ul>
                        <div class="tip">Les avis approuvés avec les étoiles rassurent les nouveaux clients qui visitent votre page publique.</div>',
                    ],
                    [
                        'q' => 'Comment partager la carte de fidélité d\'un client ?',
                        'a' => '<p>Chaque client possède un <strong>token de fidélité unique</strong> (lien partageable). Depuis la fiche client, vous pouvez télécharger la carte au format PDF ou copier le lien public. Le client peut scanner un QR code pour consulter son solde de points.</p>',
                    ],
                ],
            ],
            [
                'id' => 'finances',
                'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
                'color' => '#10b981',
                'bg' => '#ecfdf5',
                'label' => 'Finances & Trésorerie',
                'faqs' => [
                    [
                        'q' => 'Comment suivre mes dépenses et mon bénéfice net ?',
                        'a' => '<p>Allez dans <strong>Finances</strong>. L\'onglet <strong>Dépenses</strong> vous permet d\'enregistrer toutes vos charges (loyer, électricité, salaires, matériel, etc.) par catégorie et par date. Le tableau de bord financier calcule automatiquement votre <strong>bénéfice net = chiffre d\'affaires encaissé − total des dépenses</strong>.</p>
                        <div class="tip">Vous pouvez exporter un rapport PDF mensuel ou annuel pour votre comptable, ainsi que des exports CSV des ventes et des dépenses.</div>',
                    ],
                    [
                        'q' => 'Comment fonctionne la Trésorerie prévisionnelle ?',
                        'a' => '<p>Dans <strong>Finances</strong>, cliquez sur l\'onglet <strong>Trésorerie prévisionnelle</strong>. Choisissez un horizon (7, 14, 30, 60 ou 90 jours) :</p>
                        <ul>
                            <li><strong>Entrées prévues</strong> : basées sur vos rendez-vous confirmés et en attente à venir, avec le montant estimé des prestations</li>
                            <li><strong>Sorties prévues</strong> : basées sur la moyenne quotidienne de vos dépenses des 90 derniers jours</li>
                            <li><strong>Solde prévisionnel</strong> : différence entre les entrées et les sorties attendues, jour par jour</li>
                        </ul>
                        <p>Un graphique en courbes montre l\'évolution projetée et un tableau liste tous les RDV futurs avec leur montant estimé.</p>
                        <div class="tip">Utilisez cet onglet en début de mois pour anticiper vos besoins de trésorerie !</div>',
                    ],
                    [
                        'q' => 'Comment analyser mes ventes par catégorie ?',
                        'a' => '<p>Allez dans <strong>Finances</strong>, onglet <strong>Par catégorie</strong>. Vous visualisez quelles catégories de prestations génèrent le plus de chiffre d\'affaires sur la période choisie. Utile pour orienter votre stratégie commerciale et identifier vos services les plus rentables.</p>',
                    ],
                ],
            ],
            [
                'id' => 'stock',
                'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
                'color' => '#f97316',
                'bg' => '#fff7ed',
                'label' => 'Stock & Produits',
                'faqs' => [
                    [
                        'q' => 'Comment gérer mon stock de produits ?',
                        'a' => '<p>Dans <strong>Stock</strong>, vous visualisez le stock actuel de chaque produit. Le stock est <strong>mis à jour automatiquement</strong> à chaque vente (sortie) et à chaque réception de commande (entrée). Chaque produit a un <strong>seuil d\'alerte</strong> configurable : vous recevez une notification quand le stock passe sous ce seuil.</p>',
                    ],
                    [
                        'q' => 'Comment faire un inventaire physique ?',
                        'a' => '<p>Dans <strong>Stock</strong> → <strong>Inventaires</strong> → <strong>Nouvel inventaire</strong>. Saisissez les quantités réelles que vous comptez physiquement pour chaque produit. L\'application compare automatiquement avec le stock théorique et affiche les <strong>écarts</strong> (positifs ou négatifs), ainsi que leur valeur. Vous pouvez ensuite valider l\'inventaire pour mettre à jour les stocks.</p>
                        <div class="tip">Les écarts négatifs peuvent indiquer des pertes, vols, erreurs de caisse ou produits périmés.</div>',
                    ],
                    [
                        'q' => 'Comment commander chez mes fournisseurs ?',
                        'a' => '<p>Dans <strong>Bons de commande</strong> → <strong>Nouveau bon</strong>. Sélectionnez le fournisseur (préalablement enregistré dans la liste des fournisseurs), puis ajoutez les produits et quantités à commander. Le bon passe par les statuts : Brouillon → Envoyé → Reçu partiel → Reçu. Quand la livraison arrive, cliquez <strong>Réceptionner</strong> : le stock est mis à jour automatiquement et le coût moyen pondéré (CMP) est recalculé.</p>',
                    ],
                    [
                        'q' => 'Comment fonctionne le coût moyen pondéré (CMP) ?',
                        'a' => '<p>À chaque entrée de stock, le <strong>coût moyen pondéré</strong> du produit est recalculé automatiquement : ((stock actuel × CMP actuel) + (quantité entrée × prix unitaire)) ÷ (stock actuel + quantité entrée). Cela permet de toujours avoir une valorisation précise de votre stock et de calculer vos marges réelles. La marge unitaire et le pourcentage de marge sont affichés dans la fiche produit.</p>',
                    ],
                ],
            ],
            [
                'id' => 'vitrine',
                'icon' => 'M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9',
                'color' => '#06b6d4',
                'bg' => '#ecfeff',
                'label' => 'Vitrine & Réservation',
                'faqs' => [
                    [
                        'q' => 'Comment activer ma page vitrine publique ?',
                        'a' => '<p>Dans <strong>Mes établissements</strong> → Modifier → activez <strong>"Page vitrine visible"</strong>. Votre page est accessible à l\'adresse <strong>maelyagestion.com/e/votre-slug</strong>. Elle affiche automatiquement vos prestations, photos, horaires et les avis clients approuvés.</p>
                        <div class="tip">Téléchargez le QR code de votre vitrine depuis la page de configuration et affichez-le à l\'entrée de votre établissement pour que les clients scannent et découvrent vos services.</div>',
                    ],
                    [
                        'q' => 'Comment télécharger le QR code de ma vitrine ?',
                        'a' => '<p>Dans <strong>Mes établissements</strong> → Modifier → section Vitrine, cliquez sur <strong>Télécharger le QR code</strong>. C\'est une image PNG à imprimer et afficher dans votre établissement.</p>',
                    ],
                    [
                        'q' => 'Comment activer la réservation en ligne ?',
                        'a' => '<p>Dans <strong>Mes établissements</strong> → Modifier → activez <strong>"Réservation en ligne"</strong>. Les clients peuvent alors prendre rendez-vous directement depuis votre page vitrine, 24h/24. Ils choisissent une prestation et un créneau disponible. Vous recevez une notification pour chaque nouvelle réservation et pouvez la confirmer ou la refuser depuis l\'agenda.</p>',
                    ],
                ],
            ],
            [
                'id' => 'equipe',
                'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z',
                'color' => '#6366f1',
                'bg' => '#eef2ff',
                'label' => 'Équipe & Accès',
                'faqs' => [
                    [
                        'q' => 'Comment ajouter un employé ?',
                        'a' => '<p>Dans <strong>Mon équipe</strong> → <strong>Inviter</strong>. Saisissez l\'email de la personne. Elle reçoit un lien pour créer son compte avec ses propres identifiants. Elle pourra encaisser des ventes et accéder aux clients et RDV, mais ne verra pas les données financières globales ni ne pourra modifier les paramètres de l\'établissement.</p>
                        <div class="tip">Chaque employé a ses propres identifiants. Vous voyez leurs ventes séparément dans l\'historique et le tableau de bord.</div>',
                    ],
                    [
                        'q' => 'Quelle est la différence entre Admin et Employé ?',
                        'a' => '<table style="font-size:.8rem;margin:8px 0;">
                            <thead><tr><th style="padding:6px 10px;background:#f3f4f6;">Fonctionnalité</th><th style="padding:6px 10px;background:#f3f4f6;">Admin</th><th style="padding:6px 10px;background:#f3f4f6;">Employé</th></tr></thead>
                            <tbody>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Encaisser des ventes</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td></tr>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Voir toutes les ventes</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">Ses ventes uniquement</td></tr>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Accéder aux clients et RDV</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td></tr>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Gérer le stock (entrées, corrections)</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td></tr>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Finances & dépenses</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">❌</td></tr>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Annuler une vente / Créer un avoir</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">❌</td></tr>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Modifier les paramètres établissement</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">❌</td></tr>
                                <tr><td style="padding:5px 10px;border:1px solid #e5e7eb;">Gérer les codes de réduction et avoirs</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">✅</td><td style="padding:5px 10px;border:1px solid #e5e7eb;">❌</td></tr>
                            </tbody>
                        </table>',
                    ],
                ],
            ],
            [
                'id' => 'notifications',
                'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9',
                'color' => '#ef4444',
                'bg' => '#fef2f2',
                'label' => 'Notifications',
                'faqs' => [
                    [
                        'q' => 'Quelles sont les notifications disponibles ?',
                        'a' => '<p>Maëlya vous notifie automatiquement pour :</p>
                        <ul>
                            <li>Nouvelle réservation en ligne reçue</li>
                            <li>RDV confirmé, annulé ou reprogrammé</li>
                            <li>Stock sous le seuil d\'alerte</li>
                            <li>Paiement d\'abonnement reçu ou en retard</li>
                            <li>Anniversaire d\'un client (la veille)</li>
                            <li>Nouvel avis client reçu</li>
                            <li>Bon de commande livré</li>
                        </ul>
                        <p>Les notifications sont disponibles <strong>en temps réel dans l\'application</strong> (cloche en haut à droite) et par <strong>email</strong>.</p>',
                    ],
                    [
                        'q' => 'Comment accéder à toutes mes notifications ?',
                        'a' => '<p>Cliquez sur l\'icône <strong>cloche en haut à droite</strong> de votre tableau de bord. Un panneau latéral affiche les 20 notifications les plus récentes. En bas, cliquez <strong>"Voir toutes les notifications"</strong> pour accéder à la page complète avec pagination et un bouton "Tout marquer comme lu".</p>',
                    ],
                    [
                        'q' => 'Comment fonctionnent les notifications push ?',
                        'a' => '<p>Les notifications push web vous alertent même lorsque vous n\'êtes pas sur l\'application. Lors de votre première connexion, votre navigateur vous demande l\'autorisation d\'afficher des notifications. Vous pouvez vous désabonner à tout moment depuis votre profil.</p>',
                    ],
                ],
            ],
            [
                'id' => 'multi',
                'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 00-1-1h-2a1 1 0 00-1 1v5m4 0H9',
                'color' => '#9333ea',
                'bg' => '#faf5ff',
                'label' => 'Multi-établissements',
                'faqs' => [
                    [
                        'q' => 'Comment gérer plusieurs établissements avec un seul compte ?',
                        'a' => '<p>Avec les plans <strong>Premium+</strong> (jusqu\'à 3 établissements) ou <strong>Ultra</strong> (établissements illimités), vous pouvez créer plusieurs établissements depuis <strong>Mes établissements</strong> → <strong>Nouvel établissement</strong>. Chaque établissement a ses propres données (ventes, clients, stock, prestations, équipe). Basculez entre les établissements depuis le sélecteur en haut de la barre latérale. Les données sont totalement indépendantes.</p>',
                    ],
                    [
                        'q' => 'Comment comparer les performances de mes établissements ?',
                        'a' => '<p>Dans <strong>Comparatif</strong> (menu accessible uniquement si vous avez plusieurs établissements en Premium+ ou Ultra), vous pouvez comparer sur une même période :</p>
                        <ul>
                            <li>Chiffre d\'affaires par établissement</li>
                            <li>Nombre de clients et de ventes</li>
                            <li>Top prestations par établissement</li>
                            <li>Évolution mois par mois</li>
                        </ul>',
                    ],
                ],
            ],
            [
                'id' => 'credits',
                'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
                'color' => '#0891b2',
                'bg' => '#ecfeff',
                'label' => 'Vente à crédit',
                'faqs' => [
                    [
                        'q' => 'Comment faire une vente à crédit ?',
                        'a' => '<p>Disponible avec le plan <strong>Premium+</strong>. Dans la caisse, sélectionnez le mode de paiement <strong>Crédit</strong>. Saisissez l\'apport initial (optionnel), le nombre d\'échéances et la fréquence (hebdomadaire ou mensuelle). Le système génère automatiquement un échéancier avec les dates et montants de chaque versement.</p>',
                    ],
                    [
                        'q' => 'Comment suivre les crédits en cours ?',
                        'a' => '<p>Dans <strong>Crédits</strong>, vous visualisez tous les crédits avec leur statut (en cours, terminé, en retard). Pour chaque crédit, vous pouvez :</p>
                        <ul>
                            <li>Voir l\'échéancier complet avec les dates de paiement</li>
                            <li>Enregistrer un paiement partiel</li>
                            <li>Télécharger la fiche de crédit en PDF (partageable par WhatsApp)</li>
                            <li>Recevoir des rappels automatiques J-1 avant chaque échéance</li>
                        </ul>
                        <div class="tip">Les crédits en retard sont détectés automatiquement et signalés dans le tableau de bord.</div>',
                    ],
                ],
            ],
            [
                'id' => 'parrainage',
                'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197',
                'color' => '#d97706',
                'bg' => '#fffbeb',
                'label' => 'Parrainage',
                'faqs' => [
                    [
                        'q' => 'Comment fonctionne le parrainage ?',
                        'a' => '<p>Dans <strong>Parrainage</strong>, vous trouvez votre <strong>lien de parrainage unique</strong>. Quand quelqu\'un s\'inscrit avec votre lien et souscrit un plan payant :</p>
                        <ul>
                            <li>Vous gagnez <strong>des jours gratuits</strong> sur votre abonnement</li>
                            <li>Le filleul bénéficie également de jours offerts sur son abonnement</li>
                        </ul>
                        <div class="tip">Partagez votre lien sur WhatsApp, les réseaux sociaux ou en personne à d\'autres propriétaires d\'établissement !</div>',
                    ],
                ],
            ],
            [
                'id' => 'recherche',
                'icon' => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
                'color' => '#84cc16',
                'bg' => '#f7fee7',
                'label' => 'Recherche & Codes promo',
                'faqs' => [
                    [
                        'q' => 'Comment utiliser la recherche globale ?',
                        'a' => '<p>Depuis le tableau de bord, utilisez la <strong>barre de recherche globale</strong>. Elle recherche simultanément dans vos clients, ventes, prestations, produits et rendez-vous. Idéal pour retrouver rapidement une information sans naviguer dans les menus.</p>',
                    ],
                    [
                        'q' => 'Comment créer un code de réduction ?',
                        'a' => '<p>Dans <strong>Codes de réduction</strong> (menu accessible aux administrateurs avec le plan Premium) :</p>
                        <ul>
                            <li><strong>Type</strong> : pourcentage (%) ou montant fixe (FCFA)</li>
                            <li><strong>Code</strong> : personnalisé ou généré automatiquement</li>
                            <li><strong>Validité</strong> : dates de début et de fin</li>
                            <li><strong>Limite</strong> : nombre maximum d\'utilisations (illimité si non défini)</li>
                            <li><strong>Client</strong> : nominatif (lié à un client) ou global (utilisable par tous)</li>
                        </ul>
                        <div class="tip">Les codes sont validés en temps réel à la caisse : périmés, épuisés ou inactifs sont automatiquement refusés.</div>',
                    ],
                ],
            ],
            [
                'id' => 'devis-factures',
                'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
                'color' => '#8b5cf6',
                'bg' => '#f5f3ff',
                'label' => 'Devis, Factures & Boutique',
                'faqs' => [
                    [
                        'q' => 'Comment créer un devis ?',
                        'a' => '<p>Allez dans <strong>Devis & Factures → Devis</strong> et cliquez sur <strong>Nouveau devis</strong>.</p>
                        <ol>
                            <li>Choisissez votre client (recherche ou création rapide)</li>
                            <li>Ajoutez des articles : saisie manuelle ou via le sélecteur 📦 de vos prestations/produits</li>
                            <li>Configurez : remise globale (pourcentage ou montant), TVA (18% par défaut)</li>
                            <li>Définissez la date d\'expiration et ajoutez des notes</li>
                            <li>Cliquez sur <strong>Créer le devis</strong></li>
                        </ol>
                        <div class="tip">Vous pouvez dupliquer un devis existant : les données sont préremplies, il ne reste qu\'à valider.</div>',
                    ],
                    [
                        'q' => 'Comment partager un devis ou une facture au client ?',
                        'a' => '<p>Depuis la fiche du devis ou de la facture :</p>
                        <ul>
                            <li><strong>WhatsApp</strong> : message avec résumé et lien du PDF</li>
                            <li><strong>Email</strong> : PDF en pièce jointe</li>
                            <li><strong>Télécharger PDF</strong> : document pro avec votre logo, coordonnées, articles et totaux</li>
                        </ul>
                        <div class="tip">Le PDF inclut automatiquement votre RCCM et numéro fiscal (si configurés dans les paramètres).</div>',
                    ],
                    [
                        'q' => 'Comment transformer un devis en facture ?',
                        'a' => '<p>Ouvrez le devis et cliquez sur <strong>Transformer en facture</strong>. La facture est créée avec les mêmes articles, une échéance à J+30 et un nouveau numéro. Vous pouvez ensuite enregistrer des paiements ou marquer la facture payée.</p>
                        <div class="warn">Un devis ne peut être transformé qu\'une seule fois en facture.</div>',
                    ],
                    [
                        'q' => 'Comment fonctionne la boutique en ligne ?',
                        'a' => '<p>La boutique permet à vos clients de commander vos produits depuis une page web publique.</p>
                        <ol>
                            <li><strong>Activez</strong> la boutique → Mes établissements</li>
                            <li><strong>Rendez visibles</strong> vos produits → Produits → "Visible en boutique"</li>
                            <li><strong>Gérez</strong> les commandes → Boutique → Commandes (accepter, préparer, livrer)</li>
                        </ol>
                        <div class="tip">L\'option Boutique est un add-on payant (3 900 F/mois), gratuit pendant l\'essai.</div>',
                    ],
                    [
                        'q' => 'Puis-je modifier un devis après l\'avoir envoyé ?',
                        'a' => '<p><strong>Oui</strong>, tant que le devis n\'a pas été converti en facture, vous pouvez le modifier (articles, prix, dates, TVA). Une fois la facture créée, le devis n\'est plus modifiable.</p>',
                    ],
                ],
            ],
        ];
    }
}
