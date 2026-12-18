<?php

namespace App\Support;

use App\Models\AvisClient;
use App\Models\Client;
use App\Models\CodeReduction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Données et réponse AJAX de la page « Clients ».
 *
 * La page et son fragment (`dashboard.clients._contenu`) partagent les mêmes
 * variables : après une mutation le serveur re-rend le fragment avec les mêmes
 * vues que le chargement initial. Les filtres, l'onglet et le statut d'avis
 * sont relus dans la requête (query string conservée par le JS) : la liste
 * re-rendue reste dans l'état où l'utilisateur l'avait laissée.
 */
class FragmentClients
{
    public static function institutId(): string
    {
        return session('current_institut_id', Auth::user()->institut_id);
    }

    /**
     * Variables attendues par `dashboard.clients.index` et `_contenu`.
     *
     * @return array<string, mixed>
     */
    public static function donnees(Request $request): array
    {
        $search = $request->input('q');
        $segment = $request->input('segment'); // nouveau | fidele | vip | inactif
        $pointsMin = $request->integer('points_min');
        $moisAnniv = $request->input('mois_anniv'); // 01..12
        $inactifJours = $request->integer('inactif_jours'); // ex: 90

        $clients = Client::query()
            ->withCount('ventes')
            ->withMax(['ventes as derniere_vente_le' => fn ($q) => $q->where('statut', 'validee')], 'created_at')
            ->when($search, fn ($q) => $q->recherche($search))
            ->when($pointsMin > 0, fn ($q) => $q->where('points_fidelite', '>=', $pointsMin))
            ->when($moisAnniv, fn ($q) => $q->whereNotNull('date_naissance')
                ->where('date_naissance', 'like', $moisAnniv.'-%'))
            ->when($segment === 'nouveau', fn ($q) => $q->where('created_at', '>=', now()->subDays(30)))
            ->when($segment === 'fidele', fn ($q) => $q
                ->whereHas('ventes', fn ($q2) => $q2->where('statut', 'validee'), '>=', 3)
                ->whereHas('ventes', fn ($q2) => $q2->where('statut', 'validee'), '<', 10))
            ->when($segment === 'vip', fn ($q) => $q
                ->whereHas('ventes', fn ($q2) => $q2->where('statut', 'validee'), '>=', 10))
            ->when($segment === 'inactif' || $inactifJours > 0, function ($q) use ($inactifJours) {
                $jours = $inactifJours > 0 ? $inactifJours : 90;
                $q->whereDoesntHave('ventes', function ($q2) use ($jours) {
                    $q2->where('statut', 'validee')
                        ->where('created_at', '>=', now()->subDays($jours));
                });
            })
            ->orderBy('prenom')
            ->paginate(25)
            ->withQueryString();

        // Clients fêtant leur anniversaire aujourd'hui sans cadeau déjà créé
        $cadeauClientIds = CodeReduction::withoutGlobalScopes()
            ->where('institut_id', self::institutId())
            ->where('code', 'like', 'ANNIV-%')
            ->whereDate('date_debut', now()->toDateString())
            ->pluck('client_id')
            ->toArray();

        $anniversairesAujourdhui = Client::where('actif', true)
            ->where('date_naissance', now()->format('m-d'))
            ->whereNotIn('id', $cadeauClientIds)
            ->take(50)
            ->get();

        $statutAvis = $request->input('statut_avis');
        $avis = AvisClient::query()
            ->with(['rdv.prestations'])
            ->whereNotNull('repondu_le')
            ->when($statutAvis, fn ($q) => $q->where('statut', $statutAvis))
            ->orderByDesc('repondu_le')
            ->paginate(25)
            ->withQueryString();

        // KPIs globaux (tous les clients, pas seulement la page courante).
        // Mis en cache 5 min : ce sont 3 sous-requêtes corrélées (whereHas /
        // whereDoesntHave) exécutées à chaque affichage de la liste.
        $kpis = Cache::remember(
            'clients_kpis_'.self::institutId(),
            now()->addMinutes(5),
            fn () => [
                'total' => Client::count(),
                'vip' => Client::whereHas('ventes', fn ($q) => $q->where('statut', 'validee'), '>=', 10)->count(),
                'inactif' => Client::whereDoesntHave('ventes', fn ($q) => $q->where('statut', 'validee')->where('created_at', '>=', now()->subDays(90)))->count(),
                'anniv' => Client::whereNotNull('date_naissance')->where('date_naissance', 'like', now()->format('m').'-%')->count(),
            ]
        );

        $totalClients = $kpis['total'];
        $vipTotal = $kpis['vip'];
        $inactifTotal = $kpis['inactif'];
        $annivMoisTotal = $kpis['anniv'];

        return compact('clients', 'search', 'anniversairesAujourdhui', 'avis', 'statutAvis', 'totalClients', 'vipTotal', 'inactifTotal', 'annivMoisTotal');
    }

    /**
     * Charge utile JSON d'une mutation réussie : message + fragment re-rendu.
     *
     * `$cible` désigne l'élément à mettre en évidence dans le fragment
     * (`['type' => 'client'|'avis', 'id' => …, 'etat' => 'nouvelle'|'modifiee']`).
     *
     * @param  array{type:string, id:string, etat:string}|null  $cible
     * @return array<string, mixed>
     */
    public static function charge(Request $request, string $message, ?array $cible = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.clients._contenu', self::donnees($request))->render(),
            'cible' => $cible,
        ];
    }

    /**
     * @return array{type:string, id:string, etat:string}
     */
    public static function cibleClient(string $clientId, string $etat): array
    {
        return ['type' => 'client', 'id' => $clientId, 'etat' => $etat];
    }
}
