<?php

namespace App\Support;

use App\Models\RendezVous;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Données et réponse AJAX de la page « Rendez-vous ».
 *
 * La page et son fragment (`dashboard.rdv._contenu`) partagent les mêmes
 * variables : après une action (confirmer, terminer, annuler) le serveur
 * re-rend le fragment avec les mêmes vues que le chargement initial. La
 * période, le statut, l'employé et la recherche sont relus dans la requête
 * (query string conservée par le JS) : la liste reste dans l'état affiché.
 */
class FragmentRdv
{
    public static function institutId(): string
    {
        return session('current_institut_id', Auth::user()->institut_id);
    }

    /**
     * Variables attendues par `dashboard.rdv.index` et `_contenu`.
     *
     * @return array<string, mixed>
     */
    public static function donnees(Request $request): array
    {
        // ⚠️ `$request->get()` (Symfony, déprécié) peut renvoyer null quand le
        // paramètre est présent mais vide (?statut=&employe=), ce qui faisait
        // échouer le typage `string $statut` de appliquerFiltres() → 500.
        // On normalise systématiquement en chaîne.
        $filtre = self::parametre($request, 'filtre') ?: 'semaine'; // today | semaine | mois | tous
        $statut = self::parametre($request, 'statut');
        $employe = self::parametre($request, 'employe');
        $search = self::parametre($request, 'q');
        $isEmploye = Auth::user()->isEmploye();
        $institutId = self::institutId();

        $query = RendezVous::with(['client', 'prestations', 'employe'])
            ->orderBy('debut_le');

        self::appliquerFiltres($query, $filtre, $statut, $employe, $search, $isEmploye);

        // Pagination réelle : l'ancien `->limit(300)` tronquait la liste sans
        // le dire (des RDV disparaissaient silencieusement).
        $pagines = $query->paginate(60)->withQueryString();
        $rdvs = $pagines->getCollection()->groupBy(fn ($r) => $r->debut_le->toDateString());

        // Compteurs des onglets en UNE requête (au lieu de 4 COUNT)
        $base = RendezVous::query();
        self::appliquerFiltres($base, null, $statut, $employe, $search, $isEmploye);
        $counts = self::compterPeriodes($base);

        // Prochain RDV (respecte rôle, employé et statut affichés)
        $prochainQuery = RendezVous::with('prestations')->aVenir()->orderBy('debut_le');
        if ($isEmploye) {
            $prochainQuery->where('employe_id', Auth::id());
        } elseif ($employe) {
            $prochainQuery->where('employe_id', $employe);
        }
        if ($statut) {
            $prochainQuery->where('statut', $statut);
        }
        $prochainRdv = $prochainQuery->first();

        // Filtre « employé » (inutile pour un employé : il ne voit que lui)
        $employes = $isEmploye
            ? collect()
            : User::where('institut_id', $institutId)
                ->whereIn('role', ['admin', 'employe'])
                ->where('actif', true)
                ->orderBy('prenom')
                ->get(['id', 'prenom', 'nom_famille']);

        return compact(
            'rdvs', 'pagines', 'filtre', 'statut', 'employe', 'search',
            'prochainRdv', 'counts', 'employes'
        );
    }

    /**
     * Charge utile JSON d'une action réussie : message + fragment re-rendu.
     *
     * `$cible` désigne le rendez-vous à mettre en évidence dans la liste
     * (`['type' => 'rdv', 'id' => …, 'etat' => 'modifiee']`).
     *
     * @param  array{type:string, id:string, etat:string}|null  $cible
     * @return array<string, mixed>
     */
    public static function charge(Request $request, string $message, ?array $cible = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.rdv._contenu', self::donnees($request))->render(),
            'cible' => $cible,
        ];
    }

    /**
     * Fiche d'un rendez-vous (`dashboard.rdv.show`).
     *
     * @return array<string, mixed>
     */
    public static function donneesShow(RendezVous $rdv): array
    {
        $rdv->loadMissing(['client', 'prestations', 'employe']);

        return ['rdv' => $rdv];
    }

    /** @return array<string, mixed> */
    public static function chargeShow(RendezVous $rdv, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.rdv._show', self::donneesShow($rdv))->render(),
        ];
    }

    /**
     * @return array{type:string, id:string, etat:string}
     */
    public static function cibleRdv(string $rdvId, string $etat = 'modifiee'): array
    {
        return ['type' => 'rdv', 'id' => $rdvId, 'etat' => $etat];
    }

    /** Lit un paramètre de requête et le normalise en chaîne (jamais null). */
    private static function parametre(Request $request, string $cle): string
    {
        $valeur = $request->input($cle);

        return is_scalar($valeur) ? trim((string) $valeur) : '';
    }

    /** Applique période / statut / employé / recherche à une requête de RDV. */
    private static function appliquerFiltres($query, ?string $filtre, ?string $statut, ?string $employe, ?string $search, bool $isEmploye): void
    {
        $statut = (string) $statut;
        $employe = (string) $employe;
        $search = (string) $search;

        if ($isEmploye) {
            $query->where('employe_id', Auth::id());
        } elseif ($employe) {
            $query->where('employe_id', $employe);
        }

        $query->when($filtre === 'today', fn ($q) => $q->whereDate('debut_le', today()))
            ->when($filtre === 'semaine', fn ($q) => $q->whereBetween('debut_le', [now()->startOfWeek(), now()->endOfWeek()]))
            ->when($filtre === 'mois', fn ($q) => $q->whereBetween('debut_le', [now()->startOfMonth(), now()->endOfMonth()]))
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('client_nom', 'like', "%{$search}%")
                        ->orWhere('client_telephone', 'like', "%{$search}%")
                        ->orWhere('client_email', 'like', "%{$search}%");
                });
            });
    }

    /** Compteurs Aujourd'hui / Semaine / Mois / Tous en une seule requête. */
    private static function compterPeriodes($query): array
    {
        $row = $query->selectRaw(
            'COUNT(*) as total,
             SUM(CASE WHEN debut_le >= ? AND debut_le < ? THEN 1 ELSE 0 END) as aujourdhui,
             SUM(CASE WHEN debut_le BETWEEN ? AND ? THEN 1 ELSE 0 END) as semaine,
             SUM(CASE WHEN debut_le BETWEEN ? AND ? THEN 1 ELSE 0 END) as mois',
            [
                today()->toDateString(), today()->addDay()->toDateString(),
                now()->startOfWeek()->toDateTimeString(), now()->endOfWeek()->toDateTimeString(),
                now()->startOfMonth()->toDateTimeString(), now()->endOfMonth()->toDateTimeString(),
            ]
        )->first();

        return [
            'tous' => (int) ($row->total ?? 0),
            'today' => (int) ($row->aujourdhui ?? 0),
            'semaine' => (int) ($row->semaine ?? 0),
            'mois' => (int) ($row->mois ?? 0),
        ];
    }
}
