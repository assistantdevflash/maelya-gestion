<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\CodeReduction;
use App\Models\Vente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ClientController extends Controller
{
    private function institutId(): string
    {
        return session('current_institut_id', Auth::user()->institut_id);
    }

    public function index(Request $request)
    {
        $search        = $request->input('q');
        $segment       = $request->input('segment'); // nouveau | fidele | vip | inactif
        $pointsMin     = $request->integer('points_min');
        $moisAnniv     = $request->input('mois_anniv'); // 01..12
        $inactifJours  = $request->integer('inactif_jours'); // ex: 90

        $clients = Client::query()
            ->withCount('ventes')
            ->withMax(['ventes as derniere_vente_le' => fn ($q) => $q->where('statut', 'validee')], 'created_at')
            ->when($search, fn ($q) => $q->recherche($search))
            ->when($pointsMin > 0, fn ($q) => $q->where('points_fidelite', '>=', $pointsMin))
            ->when($moisAnniv, fn ($q) => $q->whereNotNull('date_naissance')
                ->where('date_naissance', 'like', $moisAnniv . '-%'))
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
            ->where('institut_id', $this->institutId())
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
        $avis = \App\Models\AvisClient::query()
            ->with(['rdv.prestations'])
            ->whereNotNull('repondu_le')
            ->when($statutAvis, fn ($q) => $q->where('statut', $statutAvis))
            ->orderByDesc('repondu_le')
            ->paginate(25)
            ->withQueryString();

        // KPIs globaux (tous les clients, pas seulement la page courante).
        // Mis en cache 5 min : ce sont 3 sous-requêtes corrélées (whereHas /
        // whereDoesntHave) exécutées à chaque affichage de la liste.
        $iid = $this->institutId();
        $kpis = \Illuminate\Support\Facades\Cache::remember(
            'clients_kpis_' . $iid,
            now()->addMinutes(5),
            fn () => [
                'total'  => Client::count(),
                'vip'    => Client::whereHas('ventes', fn ($q) => $q->where('statut', 'validee'), '>=', 10)->count(),
                'inactif' => Client::whereDoesntHave('ventes', fn ($q) => $q->where('statut', 'validee')->where('created_at', '>=', now()->subDays(90)))->count(),
                'anniv'  => Client::whereNotNull('date_naissance')->where('date_naissance', 'like', now()->format('m') . '-%')->count(),
            ]
        );

        $totalClients   = $kpis['total'];
        $vipTotal       = $kpis['vip'];
        $inactifTotal   = $kpis['inactif'];
        $annivMoisTotal = $kpis['anniv'];

        return view('dashboard.clients.index', compact('clients', 'search', 'anniversairesAujourdhui', 'avis', 'statutAvis', 'totalClients', 'vipTotal', 'inactifTotal', 'annivMoisTotal'));
    }

    public function create()
    {
        return view('dashboard.clients.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type_client'               => ['required', 'in:personne_physique,entreprise'],
            'est_patient'               => ['nullable', 'boolean'],
            'prenom'                    => ['nullable', 'string', 'max:50'],
            'nom'                       => ['nullable', 'string', 'max:50'],
            'raison_sociale'            => ['nullable', 'string', 'max:255'],
            'numero_registre_commerce'  => ['nullable', 'string', 'max:100'],
            'adresse_entreprise'        => ['nullable', 'string', 'max:1000'],
            'telephone'                 => ['required', 'string', 'max:30'],
            'email'                     => ['nullable', 'email', 'max:255'],
            'date_naissance'            => ['nullable', 'regex:/^\d{2}-\d{2}$/'],
            'notes'                     => ['nullable', 'string'],
            'adresse'                   => ['nullable', 'string', 'max:255'],
            'piece_identite'            => ['nullable', 'string', 'max:100'],
        ]);

        // Validation conditionnelle selon le type
        if ($data['type_client'] === 'personne_physique') {
            $request->validate([
                'prenom' => ['required', 'string', 'max:50'],
                'nom'    => ['required', 'string', 'max:50'],
            ]);
        } else {
            $request->validate([
                'raison_sociale' => ['required', 'string', 'max:255'],
            ]);
        }

        // Vérifier l'unicité : téléphone OU email
        $existing = $this->findExistingClient(
            session('current_institut_id', Auth::user()->institut_id),
            $data['telephone'] ?? null,
            $data['email'] ?? null
        );
        if ($existing) {
            return back()->withInput()
                ->with('error', "Un client existe déjà avec ce téléphone ou email : {$existing->nom_complet}.");
        }

        Client::create($data);

        // Le nombre de clients / VIP / inactifs est mis en cache : on l'invalide
        // immédiatement pour que les compteurs restent justes.
        \Illuminate\Support\Facades\Cache::forget('clients_kpis_' . $this->institutId());
        DashboardController::purgerCache();

        return redirect()->route('dashboard.clients.index')
            ->with('success', 'Client ajouté avec succès.');
    }

    /**
     * Trouve un client existant par téléphone OU email (critère d'unicité).
     */
    private function findExistingClient(string $institutId, ?string $telephone, ?string $email): ?Client
    {
        // Source unique de vérité (utilisée aussi par la création automatique
        // de fiche client depuis un RDV vitrine).
        return Client::trouverParTelephoneOuEmail($institutId, $telephone, $email);
    }

    /**
     * Création rapide d'un client (AJAX) — utilisé par Caisse et Devis/Factures.
     */
    public function quickStore(Request $request)
    {
        $data = $request->validate([
            'type_client'           => ['required', 'in:personne_physique,entreprise'],
            'prenom'                => ['required_if:type_client,personne_physique', 'nullable', 'string', 'max:50'],
            'nom'                   => ['required_if:type_client,personne_physique', 'nullable', 'string', 'max:50'],
            'raison_sociale'        => ['required_if:type_client,entreprise', 'nullable', 'string', 'max:255'],
            'telephone'             => ['required', 'string', 'max:30'],
            'email'                 => ['nullable', 'email', 'max:255'],
            'date_naissance'        => ['nullable', 'string', 'max:5'],
            'notes'                 => ['nullable', 'string', 'max:1000'],
            'adresse'               => ['nullable', 'string', 'max:255'],
            'piece_identite'        => ['nullable', 'string', 'max:100'],
        ]);

        $data['institut_id'] = $this->institutId();

        // Vérifier si un client existe déjà avec le même téléphone ou email
        $existing = $this->findExistingClient($data['institut_id'], $data['telephone'] ?? null, $data['email'] ?? null);
        if ($existing) {
            return response()->json([
                'id'             => $existing->id,
                'prenom'         => $existing->prenom,
                'nom'            => $existing->nom,
                'nom_affichage'  => $existing->nom_complet,
                'telephone'      => $existing->telephone,
                'email'          => $existing->email,
                'adresse'        => $existing->adresse,
                'initiale'       => strtoupper(substr($existing->nom_complet, 0, 1)),
                'search'         => Str::lower(($existing->raison_sociale ?? '') . ' ' . $existing->nom . ' ' . $existing->prenom . ' ' . $existing->telephone),
            ]);
        }

        $client = Client::create($data);
        $client->loadCount('ventes');

        return response()->json([
            'id'             => $client->id,
            'prenom'         => $client->prenom,
            'nom'            => $client->nom,
            'nom_affichage'  => $client->nom_complet,
            'telephone'      => $client->telephone,
            'email'          => $client->email,
            'adresse'        => $client->adresse,
            'initiale'       => strtoupper(substr($client->nom_complet, 0, 1)),
            'search'         => Str::lower(($client->raison_sociale ?? '') . ' ' . $client->nom . ' ' . $client->prenom . ' ' . $client->telephone),
        ]);
    }

    /**
     * Recherche de clients pour les sélecteurs de la caisse.
     *
     * La caisse ne charge plus 200 clients en mémoire : elle interroge cet
     * endpoint. Un établissement avec 5 000 clients reste donc utilisable.
     */
    public function rechercheJson(Request $request)
    {
        $terme = trim((string) $request->input('q', ''));

        $query = Client::query()
            ->where('institut_id', $this->institutId())
            ->where('actif', true);

        if ($terme !== '') {
            $query->recherche($terme);
        }

        $clients = $query->orderBy('prenom')->orderBy('nom')->limit(15)->get();

        return response()->json(
            $clients->map(fn (Client $c) => [
                'id'        => $c->id,
                'nom'       => $c->nom_affichage,
                'initiale'  => $c->isEntreprise()
                    ? '🏢'
                    : strtoupper(substr($c->prenom ?? $c->nom ?? '?', 0, 1)),
                'telephone' => $c->telephone ?? '',
                'search'    => Str::lower(
                    ($c->prenom ?? '') . ' ' .
                    ($c->nom ?? '') . ' ' .
                    ($c->raison_sociale ?? '') . ' ' .
                    ($c->telephone ?? '')
                ),
            ])->values()
        );
    }

    public function show(Client $client)
    {
        $ventes = $client->ventes()->with('items')->where('statut', 'validee')->latest()->paginate(20);

        $rdvAVenir = $client->rendezVous()
            ->with('prestations')
            ->where('debut_le', '>=', now())
            ->whereIn('statut', ['en_attente', 'confirme'])
            ->orderBy('debut_le')
            ->get();

        $rdvPasses = $client->rendezVous()
            ->with('prestations')
            ->where(fn ($q) => $q->where('debut_le', '<', now())->orWhereIn('statut', ['termine', 'annule']))
            ->orderByDesc('debut_le')
            ->take(10)
            ->get();

        // Timeline fusionnée (ventes + RDV + avis), triée DESC
        $timeline = collect();
        foreach ($client->ventes()->where('statut', 'validee')->latest()->take(50)->get() as $v) {
            $timeline->push([
                'type'  => 'vente',
                'date'  => $v->created_at,
                'titre' => 'Vente · ' . number_format($v->total, 0, ',', ' ') . ' F',
                'sous'  => $v->numero_facture ?? '#' . substr($v->id, 0, 8),
                'url'   => route('dashboard.ventes.show', $v),
                'icon'  => '💳',
            ]);
        }

        // Lavages auto : uniquement si l'établissement a le module actif.
        if (auth()->user()->aModule('lavage_auto') && \Illuminate\Support\Facades\Schema::hasTable('lavage_passages')) {
            foreach ($client->lavagePassages()->with('vehicule')->take(50)->get() as $passage) {
                $timeline->push([
                    'type'  => 'lavage',
                    'date'  => $passage->date_passage,
                    'titre' => 'Lavage ' . ($passage->vehicule?->plaque ?? $passage->numero) . ' · ' . number_format($passage->montant_total, 0, ',', ' ') . ' F',
                    'sous'  => '#' . $passage->numero . ' · ' . $passage->statut_label,
                    'url'   => route('dashboard.lavage.passages.show', $passage),
                    'icon'  => '🚿',
                ]);
            }
        }

        // Dépôts pressing : uniquement si l'établissement a le module actif.
        if (auth()->user()->aModule('pressing') && \Illuminate\Support\Facades\Schema::hasTable('pressing_depots')) {
            foreach ($client->pressingDepots()->take(50)->get() as $depot) {
                $timeline->push([
                    'type'  => 'pressing',
                    'date'  => $depot->date_depot,
                    'titre' => 'Dépôt pressing · ' . number_format($depot->montant_total, 0, ',', ' ') . ' F',
                    'sous'  => '#' . $depot->numero . ' · ' . $depot->statut_label,
                    'url'   => route('dashboard.pressing.depots.show', $depot),
                    'icon'  => '👕',
                ]);
            }
        }
        foreach ($client->rendezVous()->with('prestations')->latest('debut_le')->take(50)->get() as $r) {
            $timeline->push([
                'type'  => 'rdv',
                'date'  => $r->debut_le,
                'titre' => 'RDV · ' . ucfirst(str_replace('_', ' ', $r->statut)),
                'sous'  => $r->prestations->pluck('nom')->implode(', ') ?: '—',
                'url'   => route('dashboard.rdv.show', $r),
                'icon'  => '📅',
            ]);
        }
        foreach (\App\Models\AvisClient::where('client_id', $client->id)->whereNotNull('repondu_le')->get() as $a) {
            $timeline->push([
                'type'  => 'avis',
                'date'  => $a->repondu_le,
                'titre' => 'Avis ' . str_repeat('★', (int) $a->note),
                'sous'  => $a->commentaire ? \Illuminate\Support\Str::limit($a->commentaire, 80) : '—',
                'url'   => route('dashboard.avis.index'),
                'icon'  => '⭐',
            ]);
        }
        $timeline = $timeline->sortByDesc('date')->values();

        // Crédits du client
        $credits = $client->credits()->with(['vente.items'])->latest()->take(20)->get();

        // Devis, Factures & Commandes boutique
        $devis = $client->devis()->latest()->take(20)->get();
        $factures = $client->factures()->with('paiements')->latest()->take(20)->get();
        $commandes = $client->commandes()->latest()->take(20)->get();

        // Codes de réduction et avoirs du client
        $codesReduction = $client->codesReduction()->latest()->take(50)->get();
        $avoirs = $client->avoirs()->with(['vente', 'codeReduction'])->latest()->take(20)->get();

        // Derniers dépôts pressing (module métier actif uniquement).
        $pressingDepots = collect();
        if (auth()->user()->aModule('pressing') && \Illuminate\Support\Facades\Schema::hasTable('pressing_depots')) {
            $pressingDepots = $client->pressingDepots()->take(5)->get();
        }

        // Derniers lavages (module métier actif uniquement).
        $lavagePassages = collect();
        if (auth()->user()->aModule('lavage_auto') && \Illuminate\Support\Facades\Schema::hasTable('lavage_passages')) {
            $lavagePassages = $client->lavagePassages()->with('vehicule')->take(5)->get();
        }

        return view('dashboard.clients.show', compact('client', 'ventes', 'rdvAVenir', 'rdvPasses', 'timeline', 'credits', 'devis', 'factures', 'commandes', 'codesReduction', 'avoirs', 'pressingDepots', 'lavagePassages'));
    }

    public function update(Request $request, Client $client)
    {
        $data = $request->validate([
            'type_client'               => ['required', 'in:personne_physique,entreprise'],
            'est_patient'               => ['nullable', 'boolean'],
            'prenom'                    => ['nullable', 'string', 'max:50'],
            'nom'                       => ['nullable', 'string', 'max:50'],
            'raison_sociale'            => ['nullable', 'string', 'max:255'],
            'numero_registre_commerce'  => ['nullable', 'string', 'max:100'],
            'adresse_entreprise'        => ['nullable', 'string', 'max:1000'],
            'telephone'                 => ['required', 'string', 'max:30'],
            'email'                     => ['nullable', 'email', 'max:255'],
            'date_naissance'            => ['nullable', 'regex:/^\d{2}-\d{2}$/'],
            'notes'                     => ['nullable', 'string'],
            'adresse'                   => ['nullable', 'string', 'max:255'],
            'piece_identite'            => ['nullable', 'string', 'max:100'],
        ]);

        // Validation conditionnelle selon le type
        if ($data['type_client'] === 'personne_physique') {
            $request->validate([
                'prenom' => ['required', 'string', 'max:50'],
                'nom'    => ['required', 'string', 'max:50'],
            ]);
        } else {
            $request->validate([
                'raison_sociale' => ['required', 'string', 'max:255'],
            ]);
        }

        // Vérifier l'unicité : téléphone OU email (exclure le client actuel)
        $existing = Client::where('institut_id', $client->institut_id)
            ->where('id', '!=', $client->id)
            ->where(function ($q) use ($data) {
                $q->where('telephone', $data['telephone']);
                if (!empty($data['email'])) {
                    $q->orWhere('email', $data['email']);
                }
            })->first();

        if ($existing) {
            return back()->withInput()
                ->with('error', "Ce téléphone ou email est déjà utilisé par : {$existing->nom_complet}.");
        }

        $client->update($data);

        DashboardController::purgerCache();

        return redirect()->back()
            ->with('success', 'Client mis à jour.');
    }

    public function destroy(Client $client)
    {
        // Vérifier les dépendances avant suppression
        $ventes = $client->ventes()->count();
        $rdvs = $client->rendezVous()->count();
        $credits = $client->credits()->count();
        $commandes = $client->commandes()->count();
        $devis = $client->devis()->count();
        $factures = $client->factures()->count();
        $photos = $client->photos()->count();
        $brouillons = \App\Models\CaisseBrouillon::where('client_id', $client->id)->count();
        $codesReduction = $client->codesReduction()->count();
        $avoirs = $client->avoirs()->count();
        $avis = \App\Models\AvisClient::where('client_id', $client->id)->count();
        $fidelite = $client->historiquePoints()->count();

        $bloqueurs = array_filter([
            $ventes > 0 ? \App\Helpers\TexteHelper::pluriel($ventes, 'vente', 'ventes') : '',
            $rdvs > 0 ? \App\Helpers\TexteHelper::pluriel($rdvs, 'rendez-vous', 'rendez-vous') : '',
            $credits > 0 ? \App\Helpers\TexteHelper::pluriel($credits, 'crédit', 'crédits') : '',
            $commandes > 0 ? \App\Helpers\TexteHelper::pluriel($commandes, 'commande', 'commandes') . ' boutique' : '',
            $devis > 0 ? \App\Helpers\TexteHelper::pluriel($devis, 'devis', 'devis') : '',
            $factures > 0 ? \App\Helpers\TexteHelper::pluriel($factures, 'facture', 'factures') : '',
            $brouillons > 0 ? \App\Helpers\TexteHelper::pluriel($brouillons, 'brouillon', 'brouillons') . ' caisse' : '',
            $codesReduction > 0 ? \App\Helpers\TexteHelper::pluriel($codesReduction, 'code', 'codes') . ' réduction' : '',
            $avoirs > 0 ? \App\Helpers\TexteHelper::pluriel($avoirs, 'avoir', 'avoirs') : '',
            $avis > 0 ? \App\Helpers\TexteHelper::pluriel($avis, 'avis', 'avis') : '',
            $photos > 0 ? \App\Helpers\TexteHelper::pluriel($photos, 'photo', 'photos') : '',
            $fidelite > 0 ? 'historique fidélité' : '',
        ]);

        if (!empty($bloqueurs)) {
            return back()->with('error', 'Impossible de supprimer ce client car il est lié à : ' . implode(', ', $bloqueurs) . '.');
        }

        $client->forceDelete();
        DashboardController::purgerCache();

        return redirect()->route('dashboard.clients.index')
            ->with('success', 'Client définitivement supprimé.');
    }

    public function archiver(Client $client)
    {
        $client->update(['actif' => !$client->actif]);
        DashboardController::purgerCache();
        $msg = $client->actif ? 'Client réactivé.' : 'Client archivé.';
        return back()->with('success', $msg);
    }

    /** Résout un token fidélité en client_id (pour le scan QR à la caisse) */
    public function rechercheParTokenFidelite(Request $request)
    {
        $raw = trim((string) $request->input('token', ''));
        // Si on reçoit l'URL complète, extraire la dernière segment
        if (str_contains($raw, '/')) {
            $raw = trim(parse_url($raw, PHP_URL_PATH) ?? '', '/');
            $parts = explode('/', $raw);
            $raw = end($parts);
        }
        $client = Client::where('fidelite_token', $raw)->where('actif', true)->first();
        if (! $client) {
            return response()->json(['found' => false], 404);
        }
        return response()->json([
            'found'  => true,
            'id'     => $client->id,
            'nom'    => trim($client->prenom . ' ' . $client->nom),
            'points' => $client->points_fidelite,
        ]);
    }

    /** Régénère le token de la carte de fidélité (invalide l'ancien lien) */
    public function regenererTokenFidelite(Client $client)
    {
        abort_unless($client->institut_id === $this->institutId(), 403);
        $client->forceFill(['fidelite_token' => \Illuminate\Support\Str::random(40)])->save();
        return back()->with('success', 'Token de la carte de fidélité régénéré. L\'ancien lien n\'est plus valide.');
    }

    /** PDF fiche client */
    public function fichePdf(Client $client)
    {
        abort_unless($client->institut_id === $this->institutId(), 403);
        $institut = \App\Models\Institut::find($client->institut_id);

        $sections = request('sections', []);
        $sections = is_array($sections) ? $sections : explode(',', $sections);
        $show = [
            'achats'    => in_array('achats', $sections),
            'rdv'       => in_array('rdv', $sections),
            'credits'   => in_array('credits', $sections),
            'factures'  => in_array('factures', $sections),
            'commandes' => in_array('commandes', $sections),
        ];

        $ventes     = $show['achats']    ? $client->ventes()->with('items')->where('statut', 'validee')->latest()->take(30)->get() : collect();
        $rdvs       = $show['rdv']       ? $client->rendezVous()->with('prestations')->latest('debut_le')->take(20)->get() : collect();
        $credits    = $show['credits']   ? $client->credits()->with('vente.items')->latest()->take(20)->get() : collect();
        $factures   = $show['factures']  ? $client->factures()->with('paiements')->latest()->take(20)->get() : collect();
        $commandes  = $show['commandes'] ? $client->commandes()->latest()->take(20)->get() : collect();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.fiche-client', compact('client', 'institut', 'show', 'ventes', 'rdvs', 'credits', 'factures', 'commandes'))
            ->setPaper('a4');
        return $pdf->download('fiche-client-' . \Illuminate\Support\Str::slug($client->nom_affichage) . '.pdf');
    }

    /** PDF carte de visite fidélité */
    public function carteFidelitePdf(Client $client)
    {
        abort_unless($client->institut_id === $this->institutId(), 403);
        $institut = \App\Models\Institut::find($client->institut_id);
        $lien = route('public.carte-fidelite', $client->fidelite_token);

        // Télécharge le QR en base64 (DomPDF n'accepte pas les images distantes par défaut)
        $qrBase64 = null;
        try {
            $ctx = stream_context_create(['http' => ['timeout' => 5]]);
            $png = @file_get_contents(
                'https://api.qrserver.com/v1/create-qr-code/?size=300x300&format=png&margin=0&data=' . urlencode($lien),
                false,
                $ctx
            );
            if ($png !== false) {
                $qrBase64 = 'data:image/png;base64,' . base64_encode($png);
            }
        } catch (\Throwable $e) {}

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.carte-fidelite', compact('client', 'institut', 'lien', 'qrBase64'))
            ->setPaper([0, 0, 240, 150]); // ~85x55mm (carte de visite)
        return $pdf->download('carte-fidelite-' . $client->id . '.pdf');
    }

    /**
     * Crée un code de réduction d'anniversaire pour un client.
     */
    public function cadeauAnniversaire(Request $request, Client $client)
    {
        abort_unless($client->institut_id === $this->institutId(), 403);

        $data = $request->validate([
            'type'   => ['required', 'in:pourcentage,montant_fixe'],
            'valeur' => ['required', 'integer', 'min:1'],
        ]);

        $code = 'ANNIV-' . strtoupper(Str::slug($client->prenom)) . '-' . strtoupper(Str::random(4));

        // S'assurer de l'unicité
        while (CodeReduction::where('institut_id', $this->institutId())->where('code', $code)->exists()) {
            $code = 'ANNIV-' . strtoupper(Str::slug($client->prenom)) . '-' . strtoupper(Str::random(4));
        }

        CodeReduction::create([
            'institut_id'        => $this->institutId(),
            'client_id'          => $client->id,
            'code'               => $code,
            'description'        => 'Cadeau anniversaire — ' . $client->nom_complet,
            'type'               => $data['type'],
            'valeur'             => $data['valeur'],
            'date_debut'         => now()->toDateString(),
            'date_fin'           => now()->addDays(30)->toDateString(),
            'limite_utilisation' => 1,
            'actif'              => true,
        ]);

        return back()->with('success', "Cadeau créé ! Code : {$code} (valable 30 jours)");
    }
}
