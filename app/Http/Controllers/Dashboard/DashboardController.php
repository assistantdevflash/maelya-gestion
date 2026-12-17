<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Depense;
use App\Models\Produit;
use App\Models\Vente;
use App\Services\FinanceService;
use App\Support\Faq;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /**
     * Préfixes de cache du tableau de bord.
     *
     * La version est dans le préfixe : changer la forme des données mises en
     * cache sans changer la clé laisserait `extract()` avec des variables
     * manquantes au premier chargement suivant le déploiement.
     */
    private const CACHE_DASHBOARD = 'dashboard_full:v2';
    private const CACHE_DASHBOARD_BASIC = 'dashboard_basic:v2';

    public static function cleCache(string $prefixe, string $institutId): string
    {
        return $prefixe . ':' . $institutId . ':' . now()->toDateString();
    }

    /**
     * Purge les indicateurs du jour.
     *
     * À appeler dès qu'une donnée entre dans les calculs. Sans cela, le patron
     * qui saisit une dépense de 50 000 F retrouve son ancien bénéfice pendant
     * cinq minutes, sans le moindre signal que la page est figée.
     */
    public static function purgerCache(?string $institutId = null): void
    {
        $institutId ??= session('current_institut_id') ?? Auth::user()?->institut_id;

        if (! $institutId) {
            return;
        }

        Cache::forget(self::cleCache(self::CACHE_DASHBOARD, $institutId));
        Cache::forget(self::cleCache(self::CACHE_DASHBOARD_BASIC, $institutId));
    }

    public function index()
    {
        if (Auth::user()->isEmploye()) {
            return redirect()->route('dashboard.caisse');
        }

        $user = Auth::user();
        $institutId = session('current_institut_id', $user->institut_id);

        $today = now()->toDateString();
        $startOfMonth = now()->startOfMonth()->toDateString();
        $endOfMonth = now()->endOfMonth()->toDateString();

        // ── Plan Basic : dashboard simplifié ─────────────────────────────────
        if (!$user->aFonctionnalite('dashboard_complet')) {
            $cacheKey = self::cleCache(self::CACHE_DASHBOARD_BASIC, $institutId);
            $stats = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($today, $startOfMonth, $endOfMonth) {
                return Vente::where('statut', 'validee')
                    ->selectRaw("
                        SUM(CASE WHEN DATE(created_at) = ? THEN total ELSE 0 END) as ca_jour,
                        COUNT(CASE WHEN DATE(created_at) = ? THEN 1 END) as ventes_jour,
                        SUM(CASE WHEN DATE(created_at) >= ? AND DATE(created_at) <= ? THEN total ELSE 0 END) as ca_mois,
                        COUNT(CASE WHEN DATE(created_at) >= ? AND DATE(created_at) <= ? THEN 1 END) as ventes_mois
                    ", [$today, $today, $startOfMonth, $endOfMonth, $startOfMonth, $endOfMonth])
                    ->first();
            });

            $caJour     = (int) ($stats->ca_jour ?? 0);
            $caMois     = (int) ($stats->ca_mois ?? 0);
            $ventesJour = (int) ($stats->ventes_jour ?? 0);
            $ventesMois = (int) ($stats->ventes_mois ?? 0);

            $abonnement = $user->abonnementActif;
            $abonnementSursis = $abonnement ? null : $user->abonnementEnSursis();
            $joursRestants = $abonnement?->expire_le ? (int) now()->diffInDays($abonnement->expire_le, false) : null;

            return view('dashboard.index-basic', compact(
                'caJour', 'caMois', 'ventesJour', 'ventesMois', 'abonnement', 'joursRestants', 'abonnementSursis'
            ));
        }

        $yesterday = now()->subDay()->toDateString();
        $startOfPrevMonth = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $endOfPrevMonth   = now()->subMonthNoOverflow()->endOfMonth()->toDateString();

        // ── 1. Stats ventes fusionnées (12 requêtes → 1, cache 5 min) ────────
        $cacheKey = self::cleCache(self::CACHE_DASHBOARD, $institutId);
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            extract($cached);
        } else {
            $statsVentes = Vente::where('statut', 'validee')
                ->selectRaw("
                    SUM(CASE WHEN DATE(created_at) = ? THEN CASE WHEN mode_paiement = 'credit' THEN montant_paye ELSE total END ELSE 0 END) as ca_jour,
                    COUNT(CASE WHEN DATE(created_at) = ? THEN 1 END) as ventes_jour,
                    SUM(CASE WHEN DATE(created_at) >= ? AND DATE(created_at) <= ? THEN CASE WHEN mode_paiement = 'credit' THEN montant_paye ELSE total END ELSE 0 END) as ca_mois,
                    COUNT(CASE WHEN DATE(created_at) >= ? AND DATE(created_at) <= ? THEN 1 END) as ventes_mois,
                    SUM(CASE WHEN mode_paiement = 'cash' AND DATE(created_at) >= ? AND DATE(created_at) <= ? THEN total ELSE 0 END) as paiements_cash,
                    SUM(CASE WHEN mode_paiement = 'mobile_money' AND DATE(created_at) >= ? AND DATE(created_at) <= ? THEN total ELSE 0 END) as paiements_mobile,
                    SUM(CASE WHEN mode_paiement = 'carte' AND DATE(created_at) >= ? AND DATE(created_at) <= ? THEN total ELSE 0 END) as paiements_carte,
                    SUM(CASE WHEN mode_paiement = 'mixte' AND DATE(created_at) >= ? AND DATE(created_at) <= ? THEN total ELSE 0 END) as paiements_mixte,
                    SUM(CASE WHEN mode_paiement = 'credit' AND DATE(created_at) >= ? AND DATE(created_at) <= ? THEN montant_paye ELSE 0 END) as paiements_credit,
                    SUM(CASE WHEN mode_paiement = 'credit' AND DATE(created_at) >= ? AND DATE(created_at) <= ? THEN total - COALESCE(montant_paye, 0) ELSE 0 END) as credit_mois,
                    SUM(CASE WHEN DATE(created_at) = ? THEN CASE WHEN mode_paiement = 'credit' THEN montant_paye ELSE total END ELSE 0 END) as ca_jour_prec,
                    COUNT(CASE WHEN DATE(created_at) = ? THEN 1 END) as ventes_jour_prec,
                    SUM(CASE WHEN DATE(created_at) >= ? AND DATE(created_at) <= ? THEN CASE WHEN mode_paiement = 'credit' THEN montant_paye ELSE total END ELSE 0 END) as ca_mois_prec,
                    COUNT(CASE WHEN DATE(created_at) >= ? AND DATE(created_at) <= ? THEN 1 END) as ventes_mois_prec
                ", [
                    $today, $today,
                    $startOfMonth, $endOfMonth, $startOfMonth, $endOfMonth,
                    $startOfMonth, $endOfMonth, $startOfMonth, $endOfMonth,
                    $startOfMonth, $endOfMonth, $startOfMonth, $endOfMonth,
                    $startOfMonth, $endOfMonth, $startOfMonth, $endOfMonth,
                    $yesterday, $yesterday,
                    $startOfPrevMonth, $endOfPrevMonth, $startOfPrevMonth, $endOfPrevMonth
                ])->first();

        $caJour          = (int) ($statsVentes->ca_jour ?? 0);
        $ventesJour      = (int) ($statsVentes->ventes_jour ?? 0);
        $caMois          = (int) ($statsVentes->ca_mois ?? 0);
        $ventesMois      = (int) ($statsVentes->ventes_mois ?? 0);
        $paiementsCash   = (int) ($statsVentes->paiements_cash ?? 0);
        $paiementsMobile = (int) ($statsVentes->paiements_mobile ?? 0);
        $paiementsCarte  = (int) ($statsVentes->paiements_carte ?? 0);
        $paiementsMixte  = (int) ($statsVentes->paiements_mixte ?? 0);
        $paiementsCredit = (int) ($statsVentes->paiements_credit ?? 0);
        $creditMois      = (int) ($statsVentes->credit_mois ?? 0);
        $caJourPrec      = (int) ($statsVentes->ca_jour_prec ?? 0);
        $ventesJourPrec  = (int) ($statsVentes->ventes_jour_prec ?? 0);
        $caMoisPrec      = (int) ($statsVentes->ca_mois_prec ?? 0);
        $ventesMoisPrec  = (int) ($statsVentes->ventes_mois_prec ?? 0);

        // ── 2. Stats clients fusionnées ──────────────────────────────────
        $statsClients = Client::where('actif', true)
            ->selectRaw("
                COUNT(*) as nb_clients,
                SUM(CASE WHEN DATE(created_at) = ? THEN 1 ELSE 0 END) as nouveaux_jour,
                SUM(CASE WHEN DATE(created_at) = ? THEN 1 ELSE 0 END) as nouveaux_jour_prec
            ", [$today, $yesterday])
            ->first();

        $nbClients             = (int) ($statsClients->nb_clients ?? 0);
        $nouveauxClientsJour   = (int) ($statsClients->nouveaux_jour ?? 0);
        $nouveauxClientsJourPrec = (int) ($statsClients->nouveaux_jour_prec ?? 0);

        // ── 3. Dépenses et résultat du mois ──────────────────────────────
        //
        // ⚠️ Le résultat ne peut pas être « CA − dépenses ». Il faut retirer le
        // coût des marchandises vendues, sinon le tableau de bord annonce un
        // bénéfice supérieur à celui du point financier, pour le même mois.
        // La chaîne complète vient de FinanceService : une seule définition.
        $depensesMois = (float) Depense::whereDate('date', '>=', $startOfMonth)
            ->whereDate('date', '<=', $endOfMonth)
            ->sum('montant');

        $finance          = app(FinanceService::class);
        $resultatMois     = $finance->resultat($institutId, now()->startOfMonth(), now()->endOfMonth());
        $resultatMoisPrec = $finance->resultat(
            $institutId,
            now()->subMonthNoOverflow()->startOfMonth(),
            now()->subMonthNoOverflow()->endOfMonth()
        );

        // ── 5. Graphique 30 derniers jours ───────────────────────────────
        $ventesParJour = Vente::where('statut', 'validee')
            ->whereDate('created_at', '>=', now()->subDays(29)->toDateString())
            ->selectRaw("DATE(created_at) as date, SUM(CASE WHEN mode_paiement = 'credit' THEN COALESCE(montant_paye, 0) ELSE total END) as total")
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date');

        $labels = [];
        $data = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $labels[] = now()->subDays($i)->format('d/m');
            $data[] = $ventesParJour[$date] ?? 0;
        }

        // ── 6. Dernières ventes ──────────────────────────────────────────
        $dernieresVentes = Vente::with('client')
            ->where('statut', 'validee')
            ->latest()
            ->limit(5)
            ->get();

        // ── 7. Produits en alerte (liste + compteur en une requête) ──────
        // La liste était limitée à 5 puis comptée dans la vue : le « +N
        // autres » affichait donc toujours « +1 » quel que soit le nombre
        // réel d'alertes. On charge jusqu'à 50 lignes et on compte dessus.
        $alertesStock    = Produit::where('actif', true)
            ->whereColumn('stock', '<=', 'seuil_alerte')
            ->orderBy('stock')
            ->limit(50)
            ->get();
        $nbAlertesStock  = $alertesStock->count();

        $cached = compact(
            'caJour', 'ventesJour', 'caMois', 'ventesMois', 'creditMois',
            'paiementsCash', 'paiementsMobile', 'paiementsCarte', 'paiementsMixte', 'paiementsCredit',
            'caJourPrec', 'ventesJourPrec', 'caMoisPrec', 'ventesMoisPrec',
            'nbClients', 'nouveauxClientsJour', 'nouveauxClientsJourPrec',
            'depensesMois', 'resultatMois', 'resultatMoisPrec',
            'labels', 'data', 'dernieresVentes', 'alertesStock', 'nbAlertesStock'
        );
        Cache::put($cacheKey, $cached, now()->addMinutes(5));
    }

        // ── 8. Abonnement ────────────────────────────────────────────────────
        $abonnement = $user->abonnementActif;
        $abonnementSursis = $abonnement ? null : $user->abonnementEnSursis();
        $joursRestants = $abonnement?->expire_le ? (int) now()->diffInDays($abonnement->expire_le, false) : null;
        $sursisJours = $abonnementSursis ? $abonnementSursis->joursDepuisExpiration() : 0;

        // ── 9. Évolutions ────────────────────────────────────────────────────
        $pct = function ($actuel, $prec) {
            if ($prec == 0) {
                return $actuel > 0 ? 100 : 0;
            }
            // Repartir d'une base négative (mois déficitaire) rend un
            // pourcentage trompeur : on ne retient que le sens du mouvement.
            if ($prec < 0) {
                return $actuel >= 0 ? 100 : -100;
            }
            return round((($actuel - $prec) / $prec) * 100, 1);
        };
        $evolutionCaJour       = $pct($caJour, $caJourPrec);
        $evolutionCaMois       = $pct($caMois, $caMoisPrec);
        $evolutionCa           = $evolutionCaMois;
        $evolutionVentesJour   = $pct($ventesJour, $ventesJourPrec);
        $evolutionVentesMois   = $pct($ventesMois, $ventesMoisPrec);
        $evolutionClientsJour  = $pct($nouveauxClientsJour, $nouveauxClientsJourPrec);
        $evolutionResultat     = $pct($resultatMois['resultat'], $resultatMoisPrec['resultat']);

        // ── 10. Anniversaires du jour sans cadeau déjà créé ──────────────────
        $cadeauClientIds = \App\Models\CodeReduction::withoutGlobalScopes()
            ->where('institut_id', $institutId)
            ->where('code', 'like', 'ANNIV-%')
            ->whereDate('date_debut', now()->toDateString())
            ->pluck('client_id')
            ->toArray();

        $anniversairesAujourdhui = \App\Models\Client::where('actif', true)
            ->where('date_naissance', now()->format('m-d'))
            ->whereNotIn('id', $cadeauClientIds)
            ->get();

        // ── 11. Prochains rendez-vous sur 7 jours (bandeau masquable) ───────
        $rdvsAvenir = \App\Models\RendezVous::with('client')
            ->aVenir()
            ->whereBetween('debut_le', [now(), now()->addDays(7)->endOfDay()])
            ->orderBy('debut_le')
            ->limit(5)
            ->get();

        $chartData = ['labels' => $labels, 'values' => $data];

        // Indicateurs du module métier (uniquement si le type est rattaché).
        // Aucune requête pressing n'est exécutée pour les autres établissements.
        $pressingStats = null;
        if ($user->aModule('pressing') && \Illuminate\Support\Facades\Schema::hasTable('pressing_depots')) {
            $pressingStats = [
                'en_cours'      => \App\Models\PressingDepot::enCours()->count(),
                'prets'         => \App\Models\PressingDepot::prets()->count(),
                'retraits_jour' => \App\Models\PressingDepot::retraitsDuJour()->count(),
                'impayes'       => \App\Models\PressingDepot::impayes()->count(),
                'recette_jour'  => (int) Vente::query()
                    ->whereNotNull('pressing_depot_id')
                    ->whereDate('created_at', $today)
                    ->sum('total'),
            ];
        }

        // Indicateurs du module lavage auto (uniquement si le type est rattaché).
        $lavageStats = null;
        if ($user->aModule('lavage_auto') && \Illuminate\Support\Facades\Schema::hasTable('lavage_passages')) {
            $lavageStats = [
                'en_attente'     => \App\Models\LavagePassage::enAttente()->count(),
                'en_cours'       => \App\Models\LavagePassage::enCours()->count(),
                'termines_jour'  => \App\Models\LavagePassage::termines()->duJour()->count(),
                'impayes'        => \App\Models\LavagePassage::impayes()->count(),
                'recette_jour'   => (int) Vente::query()
                    ->where(fn ($q) => $q->whereNotNull('lavage_passage_id')->orWhereNotNull('lavage_abonnement_id'))
                    ->whereDate('created_at', $today)
                    ->sum('total'),
            ];
        }

        // Indicateurs du module restaurant (uniquement si le type est rattaché).
        $restaurantStats = null;
        if ($user->aModule('restaurant') && \Illuminate\Support\Facades\Schema::hasTable('restaurant_commandes')) {
            $restaurantStats = [
                'en_cours'       => \App\Models\RestaurantCommande::enCours()->count(),
                'en_cuisine'     => \App\Models\RestaurantCommandeLigne::query()
                    ->where('statut', 'en_preparation')
                    ->count(),
                'a_encaisser'    => \App\Models\RestaurantCommande::servies()->count(),
                'tables_occupees' => \App\Models\RestaurantCommande::ouvertes()
                    ->whereNotNull('table_id')
                    ->distinct()
                    ->count('table_id'),
                'recette_jour'   => (int) Vente::query()
                    ->whereNotNull('restaurant_commande_id')
                    ->whereDate('created_at', $today)
                    ->where('statut', 'validee')
                    ->sum('total'),
            ];
        }

        return view('dashboard.index', compact(
            'caJour', 'caMois', 'creditMois', 'nbClients', 'ventesJour', 'ventesMois',
            'nouveauxClientsJour', 'depensesMois', 'resultatMois', 'resultatMoisPrec',
            'paiementsCash', 'paiementsMobile', 'paiementsCarte', 'paiementsMixte', 'paiementsCredit',
            'labels', 'data', 'chartData', 'dernieresVentes', 'alertesStock', 'nbAlertesStock',
            'abonnement', 'joursRestants', 'anniversairesAujourdhui', 'abonnementSursis', 'sursisJours',
            'rdvsAvenir', 'pressingStats', 'lavageStats', 'restaurantStats',
            'caJourPrec', 'caMoisPrec', 'ventesJourPrec', 'ventesMoisPrec',
            'evolutionCa', 'evolutionCaJour', 'evolutionCaMois',
            'evolutionVentesJour', 'evolutionVentesMois', 'evolutionClientsJour',
            'evolutionResultat'
        ));
    }

    public function faq()
    {
        return view('dashboard.faq', [
            'categories' => Faq::categories(Auth::user()?->institutActif),
        ]);
    }

    public function faqPdf()
    {
        $categories = Faq::categories(Auth::user()?->institutActif);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('dashboard.faq-pdf', [
            'categories'  => $categories,
            'totalFaqs'   => Faq::totalQuestions($categories),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('documentation-maelyagestion.pdf');
    }
}
