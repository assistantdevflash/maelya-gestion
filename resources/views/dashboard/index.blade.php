<x-dashboard-layout>
    <div class="space-y-6">

        {{-- ═══ EN-TÊTE ═══ --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 tracking-tight">Bonjour, {{ auth()->user()->prenom }} <span class="inline-block animate-bounce-sm">👋</span></h1>
                <p class="text-sm text-gray-500 mt-1">{{ now()->isoFormat('dddd D MMMM YYYY') }} — Voici vos performances</p>
            </div>
            <a href="{{ route('dashboard.caisse') }}" class="btn-primary group">
                <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                Nouvelle vente
            </a>
        </div>

        {{-- Alerte abonnement : gérée par la carte ci-dessous --}}

        {{-- Bonus parrainage récent --}}
        @php
            $parrainagesRecents = auth()->user()->parrainagesEffectues()
                ->where('statut', 'valide')
                ->where('updated_at', '>=', now()->subDays(7))
                ->with('filleul')
                ->get();
        @endphp
        @if($parrainagesRecents->isNotEmpty())
        @php $lastParrainageKey = $parrainagesRecents->max('updated_at')->timestamp; @endphp
        <div x-data="{ show: localStorage.getItem('parrainage_dismissed') !== '{{ $lastParrainageKey }}' }" x-show="show" x-transition class="relative card p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/40 flex items-start gap-3">
            <button @click="show = false; localStorage.setItem('parrainage_dismissed', '{{ $lastParrainageKey }}')" class="absolute top-2 right-2 p-1 text-emerald-400 dark:text-emerald-600 hover:text-emerald-600 dark:hover:text-emerald-400 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/40 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
            <div class="w-9 h-9 bg-emerald-100 dark:bg-emerald-900/40 rounded-full flex items-center justify-center text-emerald-600 dark:text-emerald-400 flex-shrink-0 mt-0.5">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
            </div>
            <div class="flex-1 pr-6">
                <p class="font-semibold text-emerald-900 dark:text-emerald-300">🎉 Bonus parrainage crédité !</p>
                <p class="text-sm text-emerald-700 dark:text-emerald-400 mt-0.5">
                    @foreach($parrainagesRecents as $pr)
                        <strong>{{ $pr->filleul->nom_complet ?? $pr->filleul->name }}</strong> a souscrit un abonnement — vous avez reçu <strong>+{{ $pr->jours_offerts_parrain }} jours</strong> gratuits.@if(!$loop->last)<br>@endif
                    @endforeach
                </p>
            </div>
        </div>
        @endif

        {{-- Carte abonnement (alerte si < 8 jours) --}}
        @if(isset($abonnement) && $abonnement && $abonnement->joursRestants() <= 8)
        @php
            $jours = $abonnement->joursRestants();
            $urgent = $jours <= 1;
            if ($jours <= 0)       $expiryLabel = 'Expire aujourd\'hui — renouvelez pour continuer';
            elseif ($jours === 1)  $expiryLabel = 'Expire demain';
            else                   $expiryLabel = $jours . ' jours restants';
            $bgClass   = $urgent ? 'bg-gradient-to-r from-amber-50 to-orange-50 dark:from-amber-950/40 dark:to-orange-950/40 border-amber-200/60 dark:border-amber-700/40' : 'bg-gradient-to-r from-primary-50/50 to-secondary-50/50 dark:from-primary-950/30 dark:to-secondary-950/30 border-primary-100/50 dark:border-primary-800/30';
            $iconBg    = $urgent ? 'background:linear-gradient(135deg,#f59e0b,#ef4444)' : 'background:linear-gradient(135deg,#9333ea,#ec4899)';
            $badgeClass = $urgent ? 'badge badge-warning' : 'badge badge-success';
            $badgeLabel = $urgent ? 'Urgent' : 'Actif';
        @endphp
        <div class="card p-4 flex items-center gap-4 {{ $bgClass }}">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0" style="{{ $iconBg }}">
                @if($urgent)
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                @else
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
                @endif
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2">
                    <p class="font-semibold text-gray-900 dark:text-gray-100 text-sm">{{ $abonnement->plan->nom ?? 'Abonnement' }}</p>
                    <span class="{{ $badgeClass }} text-[10px]">{{ $badgeLabel }}</span>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    {{ $expiryLabel }}
                    @if($abonnement->plan->max_employes)
                        <span class="text-gray-400 dark:text-gray-600">·</span>
                        {{ \App\Helpers\TexteHelper::pluriel($abonnement->plan->max_employes, 'employé', 'employés') }} max
                    @endif
                </p>
            </div>
            <a href="{{ route('abonnement.plans') }}" class="{{ $urgent ? 'btn-primary' : 'btn-outline' }} text-xs py-1.5 px-3 flex-shrink-0">
                {{ $urgent ? 'Renouveler' : 'Gérer' }}
            </a>
        </div>
        @endif

        {{-- Carte sursis / abonnement expiré --}}
        @if($abonnementSursis ?? false)
        @php $dansSursis = $sursisJours <= 2; @endphp
        <div class="card p-4 flex items-center gap-4 {{ $dansSursis ? 'bg-gradient-to-r from-amber-50 to-yellow-50 dark:from-amber-950/40 dark:to-yellow-950/30 border-amber-200/60 dark:border-amber-700/40' : 'bg-gradient-to-r from-red-50 to-amber-50 dark:from-red-950/40 dark:to-amber-950/30 border-red-200/60 dark:border-red-700/40' }}">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0" style="background:{{ $dansSursis ? 'linear-gradient(135deg,#f59e0b,#eab308)' : 'linear-gradient(135deg,#ef4444,#f59e0b)' }}">
                @if($dansSursis)
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                @else
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                @endif
            </div>
            <div class="flex-1 min-w-0">
                <p class="font-semibold text-gray-900 dark:text-gray-100 text-sm">
                    {{ $abonnementSursis->plan->nom ?? 'Abonnement' }} — {{ $dansSursis ? 'Période de sursis' : 'Expiré' }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Expiré depuis {{ \App\Helpers\TexteHelper::pluriel($sursisJours, 'jour', 'jours') }} ({{ $abonnementSursis->expire_le->format('d/m/Y') }})
                    · {{ $dansSursis ? 'Tout fonctionne normalement. Renouvelez avant la fin du sursis.' : 'Accès en lecture seule. Renouvelez pour rétablir toutes les fonctions.' }}
                </p>
            </div>
            <a href="{{ route('abonnement.plans') }}" class="btn-primary text-xs py-1.5 px-3 flex-shrink-0">Renouveler</a>
        </div>
        @endif

        {{-- ═══ BANNIÈRES ANNIVERSAIRE ═══ --}}
        <x-banniere-anniversaire :clients="$anniversairesAujourdhui" />

        {{-- ═══ BANNIÈRES PROCHAINS RDV ═══ --}}
        <x-banniere-rdv :rdvs="$rdvsAvenir" />

        {{-- ═══ MODULE MÉTIER : PRESSING / LAVERIE ═══ --}}
        @if(!empty($pressingStats))
        <div class="card p-5">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">👕 Pressing / Laverie</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">Activité des dépôts et retraits.</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('dashboard.pressing.depots.create') }}" class="btn-primary text-xs py-1.5 px-3">Nouveau dépôt</a>
                    <a href="{{ route('dashboard.pressing.retraits') }}" class="btn-secondary text-xs py-1.5 px-3">Retraits du jour</a>
                </div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                @php
                    $pressingCartes = [
                        ['label' => 'En cours', 'valeur' => $pressingStats['en_cours'], 'suffixe' => ''],
                        ['label' => 'Prêts', 'valeur' => $pressingStats['prets'], 'suffixe' => ''],
                        ['label' => 'Retraits du jour', 'valeur' => $pressingStats['retraits_jour'], 'suffixe' => ''],
                        ['label' => 'Impayés', 'valeur' => $pressingStats['impayes'], 'suffixe' => ''],
                        ['label' => 'Recette du jour', 'valeur' => $pressingStats['recette_jour'], 'suffixe' => ' F'],
                    ];
                @endphp
                @foreach($pressingCartes as $carte)
                <a href="{{ route('dashboard.pressing.depots.index') }}" class="rounded-xl bg-gray-50 dark:bg-slate-800/60 px-3 py-2.5 hover:bg-gray-100 dark:hover:bg-slate-800 transition">
                    <p class="text-[11px] font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="text-lg font-bold text-gray-900 dark:text-white leading-tight">{{ number_format($carte['valeur'], 0, ',', ' ') }}{{ $carte['suffixe'] }}</p>
                </a>
                @endforeach
            </div>
        </div>
        @endif

        @if(!empty($lavageStats))
        <div class="card p-5">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">🚿 Lavage auto</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">File d'attente et recette du jour.</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('dashboard.lavage.passages.create') }}" class="btn-primary text-xs py-1.5 px-3">Nouveau lavage</a>
                    <a href="{{ route('dashboard.lavage.file') }}" class="btn-secondary text-xs py-1.5 px-3">File d'attente</a>
                </div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                @php
                    $lavageCartes = [
                        ['label' => 'En attente', 'valeur' => $lavageStats['en_attente'], 'suffixe' => ''],
                        ['label' => 'En cours', 'valeur' => $lavageStats['en_cours'], 'suffixe' => ''],
                        ['label' => 'Terminés du jour', 'valeur' => $lavageStats['termines_jour'], 'suffixe' => ''],
                        ['label' => 'Impayés', 'valeur' => $lavageStats['impayes'], 'suffixe' => ''],
                        ['label' => 'Recette du jour', 'valeur' => $lavageStats['recette_jour'], 'suffixe' => ' F'],
                    ];
                @endphp
                @foreach($lavageCartes as $carte)
                <a href="{{ route('dashboard.lavage.passages.index') }}" class="rounded-xl bg-gray-50 dark:bg-slate-800/60 px-3 py-2.5 hover:bg-gray-100 dark:hover:bg-slate-800 transition">
                    <p class="text-[11px] font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="text-lg font-bold text-gray-900 dark:text-white leading-tight">{{ number_format($carte['valeur'], 0, ',', ' ') }}{{ $carte['suffixe'] }}</p>
                </a>
                @endforeach
            </div>
        </div>
        @endif

        {{-- ═══ MODULE MÉTIER : RESTAURANT ═══ --}}
        @if(!empty($restaurantStats))
        <div class="card p-5">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">🍽️ Restaurant</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">Service en salle et recette du jour.</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('dashboard.restaurant.commandes.create') }}" class="btn-primary text-xs py-1.5 px-3">Nouvelle commande</a>
                    <a href="{{ route('dashboard.restaurant.cuisine') }}" class="btn-secondary text-xs py-1.5 px-3">Cuisine</a>
                </div>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                @php
                    $restaurantCartes = [
                        ['label' => 'En cours', 'valeur' => $restaurantStats['en_cours'], 'suffixe' => ''],
                        ['label' => 'En cuisine', 'valeur' => $restaurantStats['en_cuisine'], 'suffixe' => ''],
                        ['label' => 'À encaisser', 'valeur' => $restaurantStats['a_encaisser'], 'suffixe' => ''],
                        ['label' => 'Tables occupées', 'valeur' => $restaurantStats['tables_occupees'], 'suffixe' => ''],
                        ['label' => 'Recette du jour', 'valeur' => $restaurantStats['recette_jour'], 'suffixe' => ' F'],
                    ];
                @endphp
                @foreach($restaurantCartes as $carte)
                <a href="{{ route('dashboard.restaurant.commandes.index') }}" class="rounded-xl bg-gray-50 dark:bg-slate-800/60 px-3 py-2.5 hover:bg-gray-100 dark:hover:bg-slate-800 transition">
                    <p class="text-[11px] font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="text-lg font-bold text-gray-900 dark:text-white leading-tight">{{ number_format($carte['valeur'], 0, ',', ' ') }}{{ $carte['suffixe'] }}</p>
                </a>
                @endforeach
            </div>
        </div>
        @endif

        {{-- ═══ KPI CARDS ═══ --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            {{-- CA du jour --}}
            <a href="{{ route('dashboard.ventes.index') }}" class="stat-card group block cursor-pointer hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center" style="background: linear-gradient(135deg, rgba(147,51,234,0.1), rgba(168,85,247,0.15));">
                        <svg class="w-5 h-5 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <x-evolution-badge :pct="$evolutionCaJour ?? 0" title="vs hier" />
                </div>
                <p class="text-2xl font-display font-bold text-gray-900 tracking-tight">{{ number_format($caJour ?? 0, 0, ',', ' ') }}</p>
                <p class="text-xs text-gray-400 mt-1">FCFA aujourd'hui</p>
                <div class="mt-2 pt-2 border-t border-gray-100/80 space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-medium text-primary-600">{{ number_format($caMois ?? 0, 0, ',', ' ') }} F ce mois</p>
                        <x-evolution-badge :pct="$evolutionCaMois ?? 0" title="vs mois précédent" />
                    </div>
                    @if(($creditMois ?? 0) > 0)
                        {{-- Le CA n'est pas tout encaissé : sans cette ligne, on
                             croit avoir 73 500 F en caisse alors qu'une part est à crédit. --}}
                        <p class="text-[10px] font-medium text-amber-600">
                            dont {{ number_format($creditMois, 0, ',', ' ') }} F à crédit
                        </p>
                    @endif
                </div>
            </a>

            {{-- Ventes du jour --}}
            <a href="{{ route('dashboard.caisse') }}" class="stat-card group block cursor-pointer hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center" style="background: linear-gradient(135deg, rgba(236,72,153,0.1), rgba(244,114,182,0.15));">
                        <svg class="w-5 h-5 text-secondary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                        </svg>
                    </div>
                    <x-evolution-badge :pct="$evolutionVentesJour ?? 0" title="vs hier" />
                </div>
                <p class="text-2xl font-display font-bold text-gray-900 tracking-tight">{{ $ventesJour ?? 0 }}</p>
                <p class="text-xs text-gray-400 mt-1">Ventes aujourd'hui</p>
                <div class="mt-2 pt-2 border-t border-gray-100/80 flex items-center justify-between gap-2">
                    <p class="text-xs font-medium text-secondary-600">{{ $ventesMois ?? 0 }} ce mois</p>
                    <x-evolution-badge :pct="$evolutionVentesMois ?? 0" title="vs mois précédent" />
                </div>
            </a>

            {{-- Clients --}}
            <a href="{{ route('dashboard.clients.index') }}" class="stat-card group block cursor-pointer hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-blue-50">
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                    </div>
                    <x-evolution-badge :pct="$evolutionClientsJour ?? 0" title="nouveaux clients vs hier" />
                </div>
                <p class="text-2xl font-display font-bold text-gray-900 tracking-tight">{{ $nbClients ?? 0 }}</p>
                <p class="text-xs text-gray-400 mt-1">Clients actifs</p>
                <div class="mt-2 pt-2 border-t border-gray-100/80">
                    <p class="text-xs font-medium text-blue-600">+{{ $nouveauxClientsJour ?? 0 }} aujourd'hui</p>
                </div>
            </a>

            {{-- Résultat du mois --}}
            <a href="{{ route('dashboard.finances.index') }}" class="stat-card group block cursor-pointer hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center {{ ($resultatMois['resultat'] ?? 0) >= 0 ? 'bg-emerald-50' : 'bg-red-50' }}">
                        <svg class="w-5 h-5 {{ ($resultatMois['resultat'] ?? 0) >= 0 ? 'text-emerald-600' : 'text-red-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                        </svg>
                    </div>
                    <x-evolution-badge :pct="$evolutionResultat ?? 0" title="vs mois précédent" />
                </div>
                {{-- Le signe compte : masquer le « moins » d'un déficit affiche
                     une perte comme un bénéfice. --}}
                <p class="text-2xl font-display font-bold tracking-tight {{ ($resultatMois['resultat'] ?? 0) < 0 ? 'text-red-600' : 'text-gray-900' }}">
                    {{ ($resultatMois['resultat'] ?? 0) < 0 ? '−' : '' }}{{ number_format(abs($resultatMois['resultat'] ?? 0), 0, ',', ' ') }}
                </p>
                <p class="text-xs text-gray-400 mt-1">Résultat ce mois</p>
                <div class="mt-2 pt-2 border-t border-gray-100/80">
                    <p class="text-xs font-medium text-gray-500">
                        marge brute {{ number_format($resultatMois['marge_brute'] ?? 0, 0, ',', ' ') }} F
                    </p>
                </div>
            </a>
        </div>

        {{-- ═══ GRAPHIQUE + SIDE PANELS ═══ --}}
        <div class="grid lg:grid-cols-3 gap-6">
            {{-- Graphique CA --}}
            <div class="lg:col-span-2 card">
                <div class="p-6 pb-0">
                    <div class="flex items-center justify-between mb-1">
                        <div>
                            <h2 class="font-display font-bold text-gray-900">Chiffre d'affaires</h2>
                            <p class="text-xs text-gray-400 mt-0.5">30 derniers jours</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="w-2 h-2 rounded-full" style="background: linear-gradient(135deg, #9333ea, #ec4899);"></div>
                            <span class="text-xs text-gray-500">CA (FCFA)</span>
                        </div>
                    </div>
                </div>
                <div class="p-6 pt-4">
                    <canvas id="caChart" height="180"></canvas>
                </div>
            </div>

            {{-- Panels latéraux --}}
            <div class="space-y-4">
                {{-- Stock en alerte --}}
                <div class="card p-5">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-lg bg-red-50 flex items-center justify-center">
                                <svg class="w-3.5 h-3.5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                </svg>
                            </div>
                            <h3 class="font-semibold text-gray-900 text-sm">Alertes stock</h3>
                        </div>
                        <a href="{{ route('dashboard.stock.index') }}" class="text-xs text-primary-600 hover:text-primary-700 font-medium">Voir →</a>
                    </div>
                    @if(isset($alertesStock) && count($alertesStock) > 0)
                        <div class="space-y-2.5">
                            @foreach($alertesStock->take(4) as $produit)
                                <div class="flex items-center justify-between group">
                                    <span class="text-sm text-gray-600 truncate group-hover:text-gray-900 transition-colors">{{ $produit->nom }}</span>
                                    <span class="badge-danger ml-2 flex-shrink-0">{{ $produit->stock }} {{ $produit->unite }}</span>
                                </div>
                            @endforeach
                        </div>
                        @if(($nbAlertesStock ?? 0) > 4)
                            <p class="text-xs text-gray-400 mt-3 pt-2 border-t border-gray-100">
                                +{{ $nbAlertesStock - 4 }} {{ \App\Helpers\TexteHelper::pluriel($nbAlertesStock - 4, 'autre produit', 'autres produits') }}
                            </p>
                        @endif
                    @else
                        <div class="text-center py-4">
                            <div class="w-10 h-10 rounded-full bg-emerald-50 flex items-center justify-center mx-auto mb-2">
                                <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <p class="text-xs text-gray-400">Tout va bien !</p>
                        </div>
                    @endif
                </div>

                {{-- Dernières ventes --}}
                <div class="card p-5">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-lg bg-primary-50 flex items-center justify-center">
                                <svg class="w-3.5 h-3.5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                                </svg>
                            </div>
                            <h3 class="font-semibold text-gray-900 text-sm">Dernières ventes</h3>
                        </div>
                        <a href="{{ route('dashboard.ventes.index') }}" class="text-xs text-primary-600 hover:text-primary-700 font-medium">Tout →</a>
                    </div>
                    @if(isset($dernieresVentes) && count($dernieresVentes) > 0)
                        <div class="space-y-3">
                            @foreach($dernieresVentes->take(4) as $vente)
                                <div class="flex items-center justify-between group">
                                    <div>
                                        <p class="text-sm font-semibold text-gray-900">{{ number_format($vente->total, 0, ',', ' ') }} F</p>
                                        <p class="text-[11px] text-gray-400">{{ $vente->created_at->diffForHumans() }}</p>
                                    </div>
                                    <span class="badge {{ match($vente->mode_paiement) {
                                        'mobile_money' => 'badge-primary',
                                        'carte'        => 'bg-blue-100 text-blue-700',
                                        'mixte'        => 'bg-purple-100 text-purple-700',
                                        'credit'       => 'bg-amber-100 text-amber-700',
                                        default        => 'bg-gray-100 text-gray-600',
                                    } }} text-[10px]">
                                        {{ $vente->libelle_mode_paiement }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-gray-400 text-center py-4">Aucune vente enregistrée</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- ═══ RÉSUMÉ BAS ═══ --}}
        <div class="grid sm:grid-cols-2 gap-4">
            {{-- Modes de paiement --}}
            <div class="card p-5">
                <div class="flex items-center gap-2 mb-4">
                    <div class="w-7 h-7 rounded-lg bg-indigo-50 flex items-center justify-center">
                        <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                        </svg>
                    </div>
                    <h3 class="font-semibold text-gray-900 text-sm">Paiements ce mois</h3>
                </div>
                @php
                    // Chaque pourcentage est calculé sur le même total. La
                    // version précédente obtenait le mixte par soustraction :
                    // tout mode inattendu venait gonfler la part « Mixte ».
                    $totalPaiements = ($paiementsCash ?? 0) + ($paiementsMobile ?? 0) + ($paiementsCarte ?? 0) + ($paiementsMixte ?? 0) + ($paiementsCredit ?? 0);
                    $part = fn ($valeur) => $totalPaiements > 0 ? round(($valeur ?? 0) / $totalPaiements * 100) : 0;
                    $pctCash   = $part($paiementsCash);
                    $pctCarte  = $part($paiementsCarte);
                    $pctMobile = $part($paiementsMobile);
                    $pctMixte  = $part($paiementsMixte);
                    $pctCredit = $part($paiementsCredit);
                @endphp
                <div class="space-y-3">
                    @if($pctCash > 0)
                    <div>
                        <div class="flex justify-between text-xs mb-1.5">
                            <span class="text-gray-600 font-medium">💵 Espèces</span>
                            <span class="font-bold text-gray-900">{{ $pctCash }}%</span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-700" style="width: {{ $pctCash }}%; background: linear-gradient(90deg, #9333ea, #a855f7);"></div>
                        </div>
                    </div>
                    @endif
                    @if($pctCarte > 0)
                    <div>
                        <div class="flex justify-between text-xs mb-1.5">
                            <span class="text-gray-600 font-medium">💳 Carte</span>
                            <span class="font-bold text-gray-900">{{ $pctCarte }}%</span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-700" style="width: {{ $pctCarte }}%; background: linear-gradient(90deg, #2563eb, #3b82f6);"></div>
                        </div>
                    </div>
                    @endif
                    @if($pctMobile > 0)
                    <div>
                        <div class="flex justify-between text-xs mb-1.5">
                            <span class="text-gray-600 font-medium">📱 Mobile Money</span>
                            <span class="font-bold text-gray-900">{{ $pctMobile }}%</span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-700" style="width: {{ $pctMobile }}%; background: linear-gradient(90deg, #db2777, #ec4899);"></div>
                        </div>
                    </div>
                    @endif
                    @if($pctMixte > 0)
                    <div>
                        <div class="flex justify-between text-xs mb-1.5">
                            <span class="text-gray-600 font-medium">💵+📱 Mixte</span>
                            <span class="font-bold text-gray-900">{{ $pctMixte }}%</span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-700" style="width: {{ $pctMixte }}%; background: linear-gradient(90deg, #7c3aed, #ec4899);"></div>
                        </div>
                    </div>
                    @endif
                    @if($pctCredit > 0)
                    <div>
                        <div class="flex justify-between text-xs mb-1.5">
                            <span class="text-gray-600 font-medium">📅 Crédit</span>
                            <span class="font-bold text-gray-900">{{ $pctCredit }}%</span>
                        </div>
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-700" style="width: {{ $pctCredit }}%; background: linear-gradient(90deg, #7c3aed, #a78bfa);"></div>
                        </div>
                    </div>
                    @endif
                    @if($totalPaiements === 0)
                        <p class="text-xs text-gray-400 text-center py-2">Aucune vente ce mois</p>
                    @endif
                </div>
            </div>

            {{-- Résumé mensuel --}}
            <div class="card p-5">
                <div class="flex items-center gap-2 mb-4">
                    <div class="w-7 h-7 rounded-lg bg-emerald-50 flex items-center justify-center">
                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                        </svg>
                    </div>
                    <h3 class="font-semibold text-gray-900 text-sm">Résumé mensuel</h3>
                </div>
                {{-- Chaîne complète : un « bénéfice » qui ne déduit pas le coût
                     des marchandises n'est pas un bénéfice. --}}
                <div class="space-y-2.5">
                    <div class="flex justify-between items-center">
                        <span class="text-sm text-gray-500">Chiffre d'affaires encaissé</span>
                        <span class="text-sm font-bold text-gray-900">{{ number_format($resultatMois['ca'] ?? 0, 0, ',', ' ') }} F</span>
                    </div>
                    @if(($creditMois ?? 0) > 0)
                    <div class="flex justify-between items-center">
                        <span class="text-xs text-amber-600 pl-3">dont à crédit, non encaissé</span>
                        <span class="text-xs font-semibold text-amber-600">{{ number_format($creditMois, 0, ',', ' ') }} F</span>
                    </div>
                    @endif
                    <div class="flex justify-between items-center">
                        <span class="text-sm text-gray-500">Coût des marchandises</span>
                        <span class="text-sm font-bold text-red-500">−{{ number_format($resultatMois['couts_marchandises'] ?? 0, 0, ',', ' ') }} F</span>
                    </div>
                    <div class="flex justify-between items-center border-t border-gray-100 pt-2.5">
                        <span class="text-sm font-semibold text-gray-700">Marge brute</span>
                        <span class="text-sm font-bold text-emerald-600">
                            {{ number_format($resultatMois['marge_brute'] ?? 0, 0, ',', ' ') }} F
                            <span class="text-[10px] font-normal text-gray-400">({{ number_format($resultatMois['taux_marge_brute'] ?? 0, 1, ',', ' ') }} %)</span>
                        </span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-sm text-gray-500">Dépenses</span>
                        <span class="text-sm font-bold text-red-500">−{{ number_format($resultatMois['depenses'] ?? 0, 0, ',', ' ') }} F</span>
                    </div>
                    <div class="border-t border-gray-100 pt-3">
                        <div class="flex justify-between items-center">
                            <span class="text-sm font-bold text-gray-900">Résultat net</span>
                            <span class="text-base font-display font-bold {{ ($resultatMois['resultat'] ?? 0) >= 0 ? 'text-emerald-600' : 'text-red-600' }}">
                                {{ ($resultatMois['resultat'] ?? 0) < 0 ? '−' : '' }}{{ number_format(abs($resultatMois['resultat'] ?? 0), 0, ',', ' ') }} F
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <x-slot:scripts>
        {{-- Les données du graphique voyagent en JSON : aucun PHP interpolé
             dans du JavaScript, et Chart.js est servi par l'application. --}}
        <script type="application/json" id="caChartData">@json($chartData ?? ['labels' => [], 'values' => []])</script>
        @vite('resources/js/chart-dashboard.js')
    </x-slot:scripts>
</x-dashboard-layout>
