@php
    // Le partiel est rendu seul en AJAX : il reconstruit son propre état d'onglets.
    // 6 onglets groupés par nature (au lieu de 9) : tout tient sur une ligne, les
    // groupes « riches » portent leurs sous-onglets (bascule segmentée).
    $tabs = [
        ['id' => 'achats',    'label' => 'Achats',    'count' => $ventes->total() + $commandes->count()],
        ['id' => 'rdv',       'label' => 'RDV',       'count' => $rdvAVenir->count(), 'feature' => 'rdv'],
        ['id' => 'documents', 'label' => 'Documents', 'count' => $devis->count() + $factures->count()],
        ['id' => 'finances',  'label' => 'Finances',  'count' => $credits->count() + $codesReduction->count() + $avoirs->count()],
        ['id' => 'activite',  'label' => 'Activité',  'count' => $timeline->count()],
        ['id' => 'photos',    'label' => 'Photos',    'count' => $client->photos->count()],
    ];
    $ongletDemande = (string) request('onglet', 'achats');
    $currentTab = in_array($ongletDemande, array_column($tabs, 'id'), true) ? $ongletDemande : 'achats';
    $avecCredits = auth()->user()?->aFonctionnalite('credits');
    $typesTimeline = $timeline->groupBy('type')->map->count();
    $libellesTimeline = ['vente' => 'Ventes', 'rdv' => 'RDV', 'lavage' => 'Lavages', 'pressing' => 'Pressing', 'avis' => 'Avis'];
    $whatsapp = preg_replace('/\D/', '', $client->telephone ?? '');
    $codeClient = $client->code_client;

    // Styles des puces de la carte « À retenir » (une par nature d'alerte).
    $stylesAlerte = [
        'rdv' => ['bg' => 'bg-violet-100 dark:bg-violet-500/20', 'fg' => 'text-violet-600 dark:text-violet-300',
            'path' => 'M8 7V3m8 4V3M4 11h16M5 5h14a2 2 0 012 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z'],
        'credit' => ['bg' => 'bg-red-100 dark:bg-red-500/20', 'fg' => 'text-red-600 dark:text-red-300',
            'path' => 'M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z'],
        'anniversaire' => ['bg' => 'bg-pink-100 dark:bg-pink-500/20', 'fg' => 'text-pink-600 dark:text-pink-300',
            'path' => 'M20 12v10H4V12M2 7h20v5H2zM12 22V7M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z'],
        'note' => ['bg' => 'bg-gray-100 dark:bg-slate-700', 'fg' => 'text-gray-600 dark:text-slate-300',
            'path' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z'],
    ];
@endphp

{{-- Fil d'Ariane --}}
<div class="flex items-center gap-2 text-sm">
    <a href="{{ route('dashboard.clients.index') }}"
       class="inline-flex items-center gap-1 text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-200 transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        Clients
    </a>
    <span class="text-gray-300 dark:text-slate-600">/</span>
    <span class="font-medium text-gray-900 dark:text-white truncate">{{ $client->nom_affichage }}</span>
</div>

{{-- ═══ BANDEAU IDENTITÉ ═══ --}}
<div data-client="{{ $client->id }}" class="card overflow-hidden">
    <div class="p-5 sm:p-6 flex flex-col lg:flex-row lg:items-start gap-5">
        <div class="flex items-center gap-4 flex-1 min-w-0">
            <div class="flex-shrink-0">
                @if($client->isEntreprise())
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-purple-500 to-pink-500 flex items-center justify-center text-white text-2xl shadow-lg shadow-purple-500/20">🏢</div>
                @else
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-primary-500 to-secondary-500 flex items-center justify-center text-white text-2xl font-bold shadow-lg shadow-primary-500/20">
                        {{ strtoupper(substr($client->prenom ?? $client->nom ?? '?', 0, 1)) }}
                    </div>
                @endif
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl sm:text-2xl font-display font-bold text-gray-900 dark:text-white truncate">{{ $client->nom_affichage }}</h1>
                    @if($client->est_patient)<span class="px-2 py-0.5 text-[10px] font-bold uppercase bg-purple-100 dark:bg-purple-500/20 text-purple-700 dark:text-purple-300 rounded-full">Patient</span>@endif
                    @if($client->isEntreprise())<span class="px-2 py-0.5 text-[10px] font-bold uppercase bg-blue-100 dark:bg-blue-500/20 text-blue-700 dark:text-blue-300 rounded-full">Entreprise</span>@endif
                    @unless($client->actif)<span class="px-2 py-0.5 text-[10px] font-bold uppercase bg-gray-200 dark:bg-slate-700 text-gray-600 dark:text-slate-300 rounded-full">Archivé</span>@endunless
                </div>
                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Client depuis le {{ $client->created_at->translatedFormat('d F Y') }}</p>

                {{-- Contacts : ce sont des actions directes (plus de doublon dans une carte « Actions ») --}}
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    @if($client->telephone)
                    <a href="tel:{{ preg_replace('/\s+/', '', $client->telephone) }}" title="Appeler"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:bg-emerald-500/20 transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h2.28a1 1 0 01.95.68l1.1 3.3a1 1 0 01-.24 1L7.8 9.8a14 14 0 006.4 6.4l1.82-1.29a1 1 0 011-.24l3.3 1.1a1 1 0 01.68.95V19a2 2 0 01-2 2h-1C9.72 21 3 14.28 3 6V5z"/></svg>
                        {{ $client->telephone }}
                    </a>
                    @endif
                    @if($client->email)
                    <a href="mailto:{{ $client->email }}" title="Envoyer un e-mail"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 dark:bg-blue-500/10 dark:text-blue-300 dark:hover:bg-blue-500/20 transition max-w-full">
                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                        <span class="truncate">{{ $client->email }}</span>
                    </a>
                    @endif
                    @if($whatsapp)
                    <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" title="Écrire sur WhatsApp"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-semibold bg-green-50 text-green-700 hover:bg-green-100 dark:bg-green-500/10 dark:text-green-300 dark:hover:bg-green-500/20 transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                        WhatsApp
                    </a>
                    @endif
                </div>

                @if($client->adresse || $client->date_naissance || $client->numero_registre_commerce)
                <p class="mt-2.5 text-xs text-gray-500 dark:text-slate-400 flex flex-wrap items-center gap-x-3 gap-y-1">
                    @if($client->adresse)<span>{{ $client->isEntreprise() ? ($client->adresse_entreprise ?: $client->adresse) : $client->adresse }}</span>@endif
                    @if(!$client->isEntreprise() && $client->date_naissance)<span>Né(e) le {{ $client->naissance_formatee }}</span>@endif
                    @if($client->isEntreprise() && $client->numero_registre_commerce)<span class="font-mono">RC : {{ $client->numero_registre_commerce }}</span>@endif
                </p>
                @endif
            </div>
        </div>

        {{-- Actions principales : 2 boutons + menu « ⋯ » (le reste ne mérite pas un bouton) --}}
        <div class="flex items-center gap-2 flex-shrink-0 flex-wrap w-full lg:w-auto">
            <a href="{{ route('dashboard.caisse') }}?client={{ $client->id }}" class="btn-primary text-sm gap-1.5 flex-1 lg:flex-none justify-center whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                Nouvelle vente
            </a>
            <button type="button" @click="$dispatch('open-edit-show')" class="btn-outline text-sm gap-1.5 flex-1 lg:flex-none justify-center whitespace-nowrap">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Modifier
            </button>
            <div x-data="{open:false, ddStyle:{top:0,left:0}}" class="relative ml-auto lg:ml-0">
                <button type="button" aria-label="Plus d'actions" title="Plus d'actions"
                        @click="open=!open; if (open) { const r = $el.getBoundingClientRect(); const l = Math.min(r.right - 256, window.innerWidth - 264); ddStyle = {top: Math.min(r.bottom + 8, window.innerHeight - 132), left: Math.max(8, l)}; }"
                        class="btn-icon">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 8a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4zm0 6a2 2 0 100-4 2 2 0 000 4z"/></svg>
                </button>
                <template x-teleport="body">
                <div x-show="open" @click.away="open=false" x-cloak
                     :style="'position:fixed;top:'+ddStyle.top+'px;left:'+ddStyle.left+'px'"
                     class="w-64 bg-white dark:bg-slate-800 rounded-xl shadow-lg border border-gray-200 dark:border-slate-700 py-1.5 z-50">
                    <button type="button" @click="open=false; $dispatch('open-print-modal')"
                            class="w-full text-left flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-gray-50 dark:hover:bg-slate-700 transition">
                        Imprimer la fiche PDF
                    </button>
                    <hr class="my-1 border-gray-100 dark:border-slate-700">
                    <button type="button" @click="open=false"
                            onclick="window.dispatchEvent(new CustomEvent('confirm-action',{detail:{formId:'form-archiver-{{ $client->id }}',title:'{{ $client->actif ? 'Archiver' : 'Réactiver' }} ce client',message:'{{ $client->actif ? 'Ce client sera archivé.' : 'Ce client sera réactivé.' }}',confirmLabel:'{{ $client->actif ? 'Archiver' : 'Réactiver' }}',danger:{{ $client->actif ? 'true' : 'false' }}}}))"
                            class="w-full text-left flex items-center gap-2 px-4 py-2.5 text-sm text-amber-600 dark:text-amber-400 hover:bg-gray-50 dark:hover:bg-slate-700 transition">
                        {{ $client->actif ? 'Archiver le client' : 'Réactiver le client' }}
                    </button>
                </div>
                </template>
            </div>

            {{-- Formulaire hors du menu : le contenu téléporté sort du scope
                 Alpine/AJAX, le `data-ajax` n'y serait pas intercepté. --}}
            <form id="form-archiver-{{ $client->id }}" method="POST"
                  action="{{ route('dashboard.clients.archiver', $client) }}?fragment=show" data-ajax class="hidden">
                @csrf
            </form>
        </div>
    </div>

    {{-- Bandeau de synthèse : 4 repères + panier moyen, chaque tuile mène à sa section --}}
    <div class="grid grid-cols-2 sm:grid-cols-5 divide-x dark:divide-slate-700 divide-y sm:divide-y-0 divide-gray-100 border-t border-gray-100 dark:border-slate-700">
        <button type="button" @click="setTab('achats')" class="px-5 py-3.5 text-left hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
            <p class="text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ $nbVisites ?? $client->nombre_visites }}</p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Visites</p>
        </button>
        <button type="button" @click="setTab('achats')" class="px-5 py-3.5 text-left hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
            <p class="text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ number_format($totalDepense ?? $client->total_depense, 0, ',', ' ') }}<span class="text-sm font-semibold text-gray-400 ml-1">F</span></p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Dépensé</p>
        </button>
        <button type="button" @click="document.getElementById('fiche-fidelite')?.scrollIntoView({behavior:'smooth', block:'center'})" class="px-5 py-3.5 text-left hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
            <p class="text-2xl font-bold tabular-nums {{ $client->points_fidelite > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400' }}">{{ number_format($client->points_fidelite, 0, ',', ' ') }}</p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Points fidélité</p>
        </button>
        <button type="button" @click="setTab('achats')" class="px-5 py-3.5 text-left hover:bg-gray-50 dark:hover:bg-slate-800/50 transition"
                title="{{ ($derniereVisite ?? $client->derniere_visite)?->format('d/m/Y à H:i') }}">
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ ($derniereVisite ?? $client->derniere_visite)?->diffForHumans(['parts' => 1, 'short' => true]) ?? 'Jamais' }}</p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Dernière visite</p>
        </button>
        <button type="button" @click="setTab('achats')" class="px-5 py-3.5 text-left hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
            <p class="text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ number_format($panierMoyen ?? 0, 0, ',', ' ') }}<span class="text-sm font-semibold text-gray-400 ml-1">F</span></p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Panier moyen</p>
        </button>
    </div>
</div>

<div class="grid lg:grid-cols-4 gap-5">
    <div class="lg:col-span-1 space-y-4">

        {{-- À retenir : uniquement quand il y a quelque chose à signaler --}}
        @if(!empty($aRetenir))
        <div class="card p-5">
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-3">À retenir</h3>
            <ul class="space-y-3">
                @foreach($aRetenir as $alerte)
                @php $st = $stylesAlerte[$alerte['type']] ?? $stylesAlerte['note']; @endphp
                <li class="flex items-start gap-2.5">
                    <span class="w-7 h-7 rounded-lg flex items-center justify-center flex-shrink-0 {{ $st['bg'] }} {{ $st['fg'] }}">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $st['path'] }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        @if(!empty($alerte['url']))
                        <a href="{{ $alerte['url'] }}" class="block text-sm font-medium text-gray-900 dark:text-white hover:text-primary-600 dark:hover:text-primary-400 transition">{{ $alerte['titre'] }}</a>
                        @else
                        <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $alerte['titre'] }}</p>
                        @endif
                        @if(!empty($alerte['detail']))
                        <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5 line-clamp-3">{{ $alerte['detail'] }}</p>
                        @endif
                    </div>
                </li>
                @endforeach
            </ul>
        </div>
        @endif

        {{-- Informations --}}
        <div class="card p-5">
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-3">Informations</h3>
            <dl class="space-y-3">
                @if($client->piece_identite)
                <div>
                    <dt class="text-[11px] text-gray-400 dark:text-gray-500 uppercase tracking-wide">Pièce d'identité</dt>
                    <dd class="text-sm text-gray-700 dark:text-gray-300 mt-0.5">{{ $client->piece_identite }}</dd>
                </div>
                @endif
                @if($codeClient)
                <div>
                    <dt class="text-[11px] text-gray-400 dark:text-gray-500 uppercase tracking-wide">Code client</dt>
                    <dd class="flex items-center gap-1.5 mt-0.5">
                        <span class="font-mono text-sm font-semibold text-gray-700 dark:text-gray-300">{{ $codeClient }}</span>
                        <button type="button" title="Copier le code client" aria-label="Copier le code client"
                                x-data="{ copie: false }"
                                @click="navigator.clipboard?.writeText(@js($codeClient)).then(() => { copie = true; setTimeout(() => copie = false, 1500); window.maelyaAjax?.toast('Code client copié'); })"
                                class="w-5 h-5 rounded-md text-gray-400 hover:text-primary-600 hover:bg-gray-100 dark:hover:bg-slate-700 flex items-center justify-center transition">
                            <svg x-show="! copie" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                            <svg x-show="copie" x-cloak class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                        </button>
                    </dd>
                </div>
                @endif
                <div>
                    <dt class="text-[11px] text-gray-400 dark:text-gray-500 uppercase tracking-wide">Client depuis</dt>
                    <dd class="text-sm text-gray-700 dark:text-gray-300 mt-0.5">{{ $client->created_at->translatedFormat('d F Y') }}</dd>
                </div>
            </dl>
        </div>

        {{-- Fidélité : le solde et les 4 actions à plat (plus de menu caché dans l'en-tête) --}}
        @if($client->fidelite_token || $client->points_fidelite > 0)
        <div id="fiche-fidelite" class="card p-5">
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-2">Fidélité</h3>
            <p class="flex items-baseline gap-1.5">
                <span class="text-2xl font-bold tabular-nums {{ $client->points_fidelite > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400' }}">{{ number_format($client->points_fidelite, 0, ',', ' ') }}</span>
                <span class="text-xs text-gray-400 dark:text-gray-500">points</span>
            </p>
            @if($client->fidelite_token)
            @php $carteUrl = route('public.carte-fidelite', $client->fidelite_token); @endphp
            <div class="mt-3 grid grid-cols-2 gap-2">
                <a href="{{ $carteUrl }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-gray-50 text-gray-700 hover:bg-gray-100 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 transition">
                    Ouvrir la carte
                </a>
                <a href="{{ route('dashboard.clients.fidelite.pdf', $client) }}"
                   class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-gray-50 text-gray-700 hover:bg-gray-100 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 transition">
                    PDF
                </a>
                @if($whatsapp)
                <a href="https://wa.me/{{ $whatsapp }}?text={{ urlencode("Bonjour {$client->prenom}, voici votre carte de fidélité : {$carteUrl}") }}" target="_blank" rel="noopener"
                   title="Envoyer la carte par WhatsApp"
                   class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-green-50 text-green-700 hover:bg-green-100 dark:bg-green-500/10 dark:text-green-300 dark:hover:bg-green-500/20 transition">
                    Envoyer
                </a>
                @endif
                <form id="form-regen-{{ $client->id }}" method="POST"
                      action="{{ route('dashboard.clients.fidelite.regenerer', $client) }}" data-ajax class="contents">
                    @csrf
                    <button type="button"
                            onclick="window.dispatchEvent(new CustomEvent('confirm-action',{detail:{formId:'form-regen-{{ $client->id }}',title:'Régénérer la carte de fidélité',message:'Ce lien ne sera plus valide.',confirmLabel:'Régénérer',danger:true}}))"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-red-50 text-red-600 hover:bg-red-100 dark:bg-red-500/10 dark:text-red-300 dark:hover:bg-red-500/20 transition">
                        Régénérer
                    </button>
                </form>
            </div>
            @endif
        </div>
        @endif

        {{-- Modules métier : un seul bloc, même si les deux modules sont actifs --}}
        @if($pressingDepots->isNotEmpty() || $lavagePassages->isNotEmpty())
        <div class="card p-5">
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 mb-3">Modules métier</h3>
            <div class="space-y-4">
                @if($pressingDepots->isNotEmpty())
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-1.5">Pressing</p>
                    <div class="space-y-1">
                        @foreach($pressingDepots as $depot)
                        <a href="{{ route('dashboard.pressing.depots.show', $depot) }}"
                           class="flex items-center justify-between gap-2 p-2 -mx-2 rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-gray-800 dark:text-slate-200">#{{ $depot->numero }}</span>
                                <span class="block text-[11px] text-gray-400 dark:text-slate-500">{{ $depot->date_depot?->format('d/m/Y') }}</span>
                            </span>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-slate-300">
                                {{ $depot->statut_label }}
                            </span>
                        </a>
                        @endforeach
                    </div>
                </div>
                @endif
                @if($lavagePassages->isNotEmpty())
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-1.5">Lavages auto</p>
                    <div class="space-y-1">
                        @foreach($lavagePassages as $passage)
                        <a href="{{ route('dashboard.lavage.passages.show', $passage) }}"
                           class="flex items-center justify-between gap-2 p-2 -mx-2 rounded-lg hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-gray-800 dark:text-slate-200">{{ $passage->vehicule?->plaque_formatee ?? '#'.$passage->numero }}</span>
                                <span class="block text-[11px] text-gray-400 dark:text-slate-500">{{ $passage->date_passage?->format('d/m/Y') }}</span>
                            </span>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-slate-300">
                                {{ $passage->statut_label }}
                            </span>
                        </a>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
        </div>
        @endif
    </div>

    <div class="lg:col-span-3 card overflow-hidden">
        {{-- Barre d'onglets : 6 entrées groupées (plus de flèches de défilement) --}}
        <div x-ref="tabsScroll" role="tablist" aria-label="Sections de la fiche client"
             class="flex items-center gap-1 px-3 py-2 border-b border-gray-100 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800/50 overflow-x-auto scrollbar-hide scroll-smooth">
            @foreach($tabs as $t)
            @if(!isset($t['feature']) || auth()->user()->aFonctionnalite($t['feature']))
            <button type="button" role="tab"
                    :aria-selected="tab === '{{ $t['id'] }}' ? 'true' : 'false'"
                    @click="setTab('{{ $t['id'] }}')"
                    class="flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-semibold flex-shrink-0 whitespace-nowrap transition-all"
                    :class="tab === '{{ $t['id'] }}' ? 'onglet-actif bg-white dark:bg-slate-700 shadow-sm text-primary-700 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-200'">
                {{ $t['label'] }}
                <span class="text-[10px] font-bold tabular-nums px-1.5 rounded-full"
                      :class="tab === '{{ $t['id'] }}' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'bg-gray-100 text-gray-500 dark:bg-slate-700 dark:text-slate-400'">{{ $t['count'] }}</span>
            </button>
            @endif
            @endforeach
        </div>

        <div class="max-h-[60vh] overflow-y-auto">

            {{-- ═══ ACHATS : ventes de caisse + commandes en ligne ═══ --}}
            <div x-show="tab === 'achats'" x-transition>
                <div class="flex flex-wrap items-center gap-1 px-5 py-2.5 border-b border-gray-100 dark:border-slate-700">
                    <button type="button" @click="setSous('achats', 'ventes')"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="sous.achats === 'ventes' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        Ventes ({{ $ventes->total() }})
                    </button>
                    <button type="button" @click="setSous('achats', 'commandes')"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="sous.achats === 'commandes' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        Commandes en ligne ({{ $commandes->count() }})
                    </button>
                </div>

                <div x-show="sous.achats === 'ventes'">
                    <div class="px-5 py-2.5 bg-gray-50/50 dark:bg-slate-800/40 border-b border-gray-100 dark:border-slate-700 flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-slate-400">
                        <span><span class="font-semibold tabular-nums text-gray-700 dark:text-slate-200">{{ $ventes->total() }}</span> achat{{ $ventes->total() > 1 ? 's' : '' }}</span>
                        <span>·</span>
                        <span><span class="font-semibold tabular-nums text-gray-700 dark:text-slate-200">{{ number_format($totalDepense ?? 0, 0, ',', ' ') }} F</span> dépensés</span>
                        @if(($panierMoyen ?? 0) > 0)
                        <span>·</span>
                        <span>panier moyen <span class="font-semibold tabular-nums text-gray-700 dark:text-slate-200">{{ number_format($panierMoyen, 0, ',', ' ') }} F</span></span>
                        @endif
                    </div>
                    @forelse($ventes->take(10) as $v)
                    <a href="{{ route('dashboard.ventes.show', $v) }}" class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition border-b border-gray-50 dark:border-slate-700/50">
                        <div class="min-w-0">
                            <p class="font-semibold text-sm tabular-nums text-gray-900 dark:text-white">{{ number_format($v->total, 0, ',', ' ') }} FCFA</p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $v->created_at->format('d/m/Y H:i') }} · {{ $v->items->first()?->nom_snapshot ?? '—' }}@if($v->items->count() > 1) +{{ $v->items->count() - 1 }} art.@endif</p>
                        </div>
                        @php
                            [$modeLibelle, $modeClasses] = match ($v->mode_paiement) {
                                'mobile_money' => ['Mobile', 'bg-purple-100 text-purple-700 dark:bg-purple-500/20 dark:text-purple-300'],
                                'credit' => ['Crédit', 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'],
                                default => ['Cash', 'bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-slate-300'],
                            };
                        @endphp
                        <span class="badge text-[10px] ml-3 {{ $modeClasses }}">{{ $modeLibelle }}</span>
                    </a>
                    @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-sm text-gray-400">Aucun achat enregistré.</p>
                        <a href="{{ route('dashboard.caisse') }}?client={{ $client->id }}" class="inline-block mt-2 text-xs font-semibold text-primary-600 dark:text-primary-400 hover:underline">Encaisser une première vente →</a>
                    </div>
                    @endforelse
                    @if($ventes->total() > 10)
                    <div class="px-5 py-3">
                        <a href="{{ route('dashboard.ventes.index', ['client_id' => $client->id]) }}" class="text-xs font-semibold text-primary-600 dark:text-primary-400 hover:underline">
                            Voir tous les achats ({{ $ventes->total() }}) →
                        </a>
                    </div>
                    @endif
                </div>

                <div x-show="sous.achats === 'commandes'">
                    @forelse($commandes as $cmd)
                    <a href="{{ route('dashboard.boutique.commandes.show', $cmd) }}" class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition border-b border-gray-50 dark:border-slate-700/50">
                        <div class="min-w-0">
                            <p class="font-semibold text-sm text-gray-900 dark:text-white">{{ $cmd->numero }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $cmd->created_at->format('d/m/Y') }} · {{ $cmd->items->count() }} art.</p>
                        </div>
                        <div class="text-right ml-3 flex-shrink-0">
                            <p class="font-bold text-sm tabular-nums text-gray-900 dark:text-white">{{ number_format($cmd->total, 0, ',', ' ') }} F</p>
                            <span class="badge text-[10px] {{ match($cmd->statut) {'livree' => 'badge-success', 'nouvelle' => 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-300', 'annulee', 'refusee' => 'badge-danger', default => 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'} }}">{{ ucfirst(str_replace('_', ' ', $cmd->statut)) }}</span>
                        </div>
                    </a>
                    @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-sm text-gray-400">Aucune commande en ligne.</p>
                        <a href="{{ route('dashboard.boutique.commandes.index') }}" class="inline-block mt-2 text-xs font-semibold text-primary-600 dark:text-primary-400 hover:underline">Voir les commandes de la boutique →</a>
                    </div>
                    @endforelse
                </div>
            </div>

            {{-- ═══ RDV ═══ --}}
            @if(auth()->user()?->aFonctionnalite('rdv'))
            <div x-show="tab === 'rdv'" x-transition>
                @if($rdvAVenir->isNotEmpty())
                <div class="px-5 py-2 text-[10px] font-bold uppercase tracking-wider text-primary-600 dark:text-primary-400 bg-primary-50/50 dark:bg-primary-900/20">À venir ({{ $rdvAVenir->count() }})</div>
                @foreach($rdvAVenir as $r)
                <a href="{{ route('dashboard.rdv.show', $r) }}" class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition border-b border-gray-50 dark:border-slate-700/50">
                    <div class="min-w-0">
                        <p class="font-semibold text-sm text-gray-900 dark:text-white">{{ $r->debut_le->translatedFormat('d F Y') }} à {{ $r->debut_le->format('H\hi') }}</p>
                        <p class="text-xs text-gray-400 truncate">{{ $r->label_prestations }}</p>
                    </div>
                    @php $b = $r->statut_badge; @endphp
                    <span class="badge text-[10px] ml-2 {{ match($b['color']) {'amber' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300', 'blue' => 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-300', default => 'bg-gray-100 text-gray-600 dark:bg-slate-600 dark:text-slate-300'} }}">{{ $b['label'] }}</span>
                </a>
                @endforeach
                @endif
                @if($rdvPasses->isNotEmpty())
                <div class="px-5 py-2 text-[10px] font-bold uppercase tracking-wider text-gray-400 dark:text-slate-500 bg-gray-50/50 dark:bg-slate-800/50">Passés ({{ $rdvPasses->count() }})</div>
                @foreach($rdvPasses as $r)
                <a href="{{ route('dashboard.rdv.show', $r) }}" class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition border-b border-gray-50 dark:border-slate-700/50 opacity-70">
                    <div class="min-w-0">
                        <p class="font-medium text-sm text-gray-700 dark:text-slate-300">{{ $r->debut_le->translatedFormat('d F Y') }} à {{ $r->debut_le->format('H\hi') }}</p>
                        <p class="text-xs text-gray-400 truncate">{{ $r->label_prestations }}</p>
                    </div>
                    @php $b = $r->statut_badge; @endphp
                    <span class="badge text-[10px] ml-2 {{ match($b['color']) {'emerald' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300', 'red' => 'bg-red-100 text-red-700 dark:bg-red-500/20 dark:text-red-300', default => 'bg-gray-100 text-gray-600 dark:bg-slate-600 dark:text-slate-300'} }}">{{ $b['label'] }}</span>
                </a>
                @endforeach
                @endif
                @if($rdvAVenir->isEmpty() && $rdvPasses->isEmpty())
                <div class="px-5 py-10 text-center">
                    <p class="text-sm text-gray-400">Aucun rendez-vous.</p>
                    <a href="{{ route('dashboard.rdv.create') }}?client_id={{ $client->id }}" class="inline-block mt-2 text-xs font-semibold text-primary-600 dark:text-primary-400 hover:underline">Créer un rendez-vous →</a>
                </div>
                @endif
                <div class="px-5 py-3 bg-gray-50/30 dark:bg-slate-800/30">
                    <a href="{{ route('dashboard.rdv.create') }}?client_id={{ $client->id }}" class="text-xs text-primary-600 hover:underline font-medium">+ Créer un RDV</a>
                </div>
            </div>
            @endif

            {{-- ═══ DOCUMENTS : devis + factures ═══ --}}
            <div x-show="tab === 'documents'" x-transition>
                <div class="flex flex-wrap items-center gap-1 px-5 py-2.5 border-b border-gray-100 dark:border-slate-700">
                    <button type="button" @click="setSous('documents', 'devis')"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="sous.documents === 'devis' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        Devis ({{ $devis->count() }})
                    </button>
                    <button type="button" @click="setSous('documents', 'factures')"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="sous.documents === 'factures' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        Factures ({{ $factures->count() }})
                    </button>
                </div>

                <div x-show="sous.documents === 'devis'">
                    @forelse($devis as $d)
                    <a href="{{ route('dashboard.devis.show', ['devis' => $d->id]) }}" class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition border-b border-gray-50 dark:border-slate-700/50">
                        <div class="min-w-0">
                            <p class="font-semibold text-sm text-gray-900 dark:text-white">{{ $d->numero }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $d->date_creation->format('d/m/Y') }} · Exp. {{ $d->date_expiration->format('d/m/Y') }}</p>
                        </div>
                        <div class="text-right ml-3 flex-shrink-0">
                            <p class="font-bold text-sm tabular-nums text-gray-900 dark:text-white">{{ number_format($d->total_ttc, 0, ',', ' ') }} F</p>
                            <span class="badge text-[10px] {{ match($d->statut) {'brouillon' => 'bg-gray-100 text-gray-600 dark:bg-slate-600 dark:text-slate-300', 'envoye' => 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-300', 'accepte' => 'badge-success', 'refuse' => 'badge-danger', default => 'bg-gray-100 text-gray-600 dark:bg-slate-600 dark:text-slate-300'} }}">{{ ucfirst($d->statut) }}</span>
                        </div>
                    </a>
                    @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-sm text-gray-400">Aucun devis.</p>
                    </div>
                    @endforelse
                </div>

                <div x-show="sous.documents === 'factures'">
                    @forelse($factures as $f)
                    <a href="{{ route('dashboard.factures.show', ['facture' => $f->id]) }}" class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition border-b border-gray-50 dark:border-slate-700/50">
                        <div class="min-w-0">
                            <p class="font-semibold text-sm text-gray-900 dark:text-white">{{ $f->numero }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $f->date_emission->format('d/m/Y') }} · Éch. {{ $f->date_echeance->format('d/m/Y') }}</p>
                        </div>
                        <div class="text-right ml-3 flex-shrink-0">
                            <p class="font-bold text-sm tabular-nums {{ $f->estPayee ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-900 dark:text-white' }}">{{ number_format($f->total_ttc, 0, ',', ' ') }} F</p>
                            <span class="badge text-[10px] {{ match($f->statut) {'payee' => 'badge-success', 'en_attente' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300', 'annulee' => 'badge-danger', default => 'bg-gray-100 text-gray-600 dark:bg-slate-600 dark:text-slate-300'} }}">{{ $f->estPayee ? 'Payée' : ucfirst(str_replace('_', ' ', $f->statut)) }}</span>
                        </div>
                    </a>
                    @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-sm text-gray-400">Aucune facture.</p>
                    </div>
                    @endforelse
                </div>
            </div>

            {{-- ═══ FINANCES : crédits + remises & avoirs ═══ --}}
            <div x-show="tab === 'finances'" x-transition>
                <div class="flex flex-wrap items-center gap-1 px-5 py-2.5 border-b border-gray-100 dark:border-slate-700">
                    @if($avecCredits)
                    <button type="button" @click="setSous('finances', 'credits')"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="sous.finances === 'credits' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        Crédits ({{ $credits->count() }})
                    </button>
                    @endif
                    <button type="button" @click="setSous('finances', 'remises')"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="sous.finances === 'remises' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        Remises & avoirs ({{ $codesReduction->count() + $avoirs->count() }})
                    </button>
                </div>

                @if($avecCredits)
                <div x-show="sous.finances === 'credits'">
                    @forelse($credits as $c)
                    <a href="{{ route('dashboard.credits.show', $c) }}" class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition border-b border-gray-50 dark:border-slate-700/50">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-sm text-gray-900 dark:text-white truncate">{{ $c->vente->items->pluck('nom_snapshot')->implode(', ') ?: 'Crédit #'.substr($c->id, 0, 8) }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $c->date_debut->format('d/m/Y') }} · {{ $c->nb_echeances }} éch.</p>
                        </div>
                        <div class="text-right ml-3 flex-shrink-0">
                            <p class="font-bold text-sm tabular-nums {{ $c->reste_a_payer > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ number_format($c->reste_a_payer, 0, ',', ' ') }} F</p>
                            <span class="badge text-[10px] {{ $c->statut === 'solde' ? 'badge-success' : ($c->statut === 'retard' ? 'badge-danger' : 'badge-info') }}">{{ $c->statut === 'solde' ? 'Soldé' : ($c->statut === 'retard' ? 'Retard' : 'En cours') }}</span>
                        </div>
                    </a>
                    @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-sm text-gray-400">Aucun crédit.</p>
                        <a href="{{ route('dashboard.credits.create') }}" class="inline-block mt-2 text-xs font-semibold text-primary-600 dark:text-primary-400 hover:underline">Créer un crédit →</a>
                    </div>
                    @endforelse
                </div>
                @endif

                <div x-show="sous.finances === 'remises'">
                    @php $codesActifs = $codesReduction->filter(fn ($c) => $c->statut() === 'actif'); @endphp
                    @if($codesReduction->count() > 0)
                    <div class="px-5 py-2 text-[10px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 bg-emerald-50/50 dark:bg-emerald-900/20">Codes ({{ $codesActifs->count() }} actif{{ $codesActifs->count() > 1 ? 's' : '' }} / {{ $codesReduction->count() }})</div>
                    @foreach($codesReduction->sortByDesc(fn ($c) => $c->statut() === 'actif') as $code)
                    <div class="px-5 py-3 flex items-center justify-between border-b border-gray-50 dark:border-slate-700/50">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold text-xs text-gray-900 dark:text-white">{{ $code->code }}</span>
                                @php $cs = $code->statut(); @endphp
                                <span class="badge text-[9px] {{ match($cs) {'actif' => 'badge-success', 'epuise' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300', 'expire' => 'badge-danger', default => 'bg-gray-100 text-gray-600 dark:bg-slate-600 dark:text-slate-300'} }}">{{ $cs }}</span>
                            </div>
                            <p class="text-xs text-gray-500 mt-0.5">{{ $code->type === 'pourcentage' ? $code->valeur.'%' : number_format($code->valeur, 0, ',', ' ').' F' }}</p>
                        </div>
                        <span class="font-bold text-sm tabular-nums {{ $cs === 'actif' ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400' }}">{{ $code->type === 'pourcentage' ? '-'.$code->valeur.'%' : '-'.number_format($code->valeur, 0, ',', ' ') }}</span>
                    </div>
                    @endforeach
                    @else
                    <div class="px-5 py-6 text-center"><p class="text-sm text-gray-400">Aucun code de réduction.</p></div>
                    @endif

                    @if($avoirs->count() > 0)
                    <div class="px-5 py-2 text-[10px] font-bold uppercase tracking-wider text-blue-600 dark:text-blue-400 bg-blue-50/50 dark:bg-blue-900/20">Avoirs ({{ $avoirs->count() }})</div>
                    @foreach($avoirs as $avoir)
                    <div class="px-5 py-3 flex items-center justify-between border-b border-gray-50 dark:border-slate-700/50">
                        <div class="min-w-0 flex-1">
                            <span class="font-mono font-bold text-xs text-gray-900 dark:text-white">{{ $avoir->codeReduction?->code ?? 'Avoir #'.substr($avoir->id, 0, 6) }}</span>
                            <p class="text-xs text-gray-500 mt-0.5">{{ number_format($avoir->montant, 0, ',', ' ') }} F @if($avoir->motif)· {{ $avoir->motif }}@endif</p>
                        </div>
                        <span class="font-bold text-sm tabular-nums text-blue-600 dark:text-blue-400">{{ number_format($avoir->montant, 0, ',', ' ') }} F</span>
                    </div>
                    @endforeach
                    @else
                    <div class="px-5 py-6 text-center"><p class="text-sm text-gray-400">Aucun avoir.</p></div>
                    @endif
                </div>
            </div>

            {{-- ═══ ACTIVITÉ : tout l'historique, filtrable par nature ═══ --}}
            <div x-show="tab === 'activite'" x-transition>
                @if($timeline->count())
                <div class="flex flex-wrap items-center gap-1 px-5 py-2.5 border-b border-gray-100 dark:border-slate-700">
                    <button type="button" @click="filtreActivite = 'tous'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="filtreActivite === 'tous' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        Tous ({{ $timeline->count() }})
                    </button>
                    @foreach($libellesTimeline as $type => $libelle)
                    @if(($typesTimeline[$type] ?? 0) > 0)
                    <button type="button" @click="filtreActivite = '{{ $type }}'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition"
                            :class="filtreActivite === '{{ $type }}' ? 'bg-primary-100 text-primary-700 dark:bg-primary-500/20 dark:text-primary-300' : 'text-gray-500 dark:text-slate-400 hover:bg-gray-100 dark:hover:bg-slate-700'">
                        {{ $libelle }} ({{ $typesTimeline[$type] }})
                    </button>
                    @endif
                    @endforeach
                </div>
                <div class="p-5">
                    <div class="relative ml-3 border-l-2 border-gray-100 dark:border-slate-700 space-y-5">
                        @foreach($timeline->take(20) as $e)
                        <div class="ml-6 relative" x-show="filtreActivite === 'tous' || filtreActivite === '{{ $e['type'] }}'">
                            <span class="absolute -left-[30px] flex items-center justify-center w-7 h-7 bg-white dark:bg-slate-800 rounded-full ring-2 ring-gray-200 dark:ring-slate-700 text-sm">{{ $e['icon'] }}</span>
                            <div>
                                <a href="{{ $e['url'] }}" class="font-medium text-sm text-gray-800 dark:text-slate-200 hover:text-primary-600 dark:hover:text-primary-400 transition">{{ $e['titre'] }}</a>
                                <p class="text-xs text-gray-400 dark:text-slate-500 truncate mt-0.5">{{ $e['sous'] }}</p>
                                <time class="text-[11px] text-gray-400 dark:text-slate-500">{{ $e['date']?->format('d/m/Y H:i') }}</time>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                @else
                <p class="py-12 text-center text-gray-400 text-sm">Aucune activité récente</p>
                @endif
            </div>

            {{-- ═══ PHOTOS ═══ --}}
            <div x-show="tab === 'photos'" x-transition x-data="{photos:@js($client->photos->map(fn($p)=>['id'=>$p->id,'url'=>$p->url,'legende'=>$p->legende??'','isPdf'=>$p->isPdf()])->values()->all()),current:0,open:false,deletePhoto:null,openAt(i){if(this.photos[i].isPdf){window.open(this.photos[i].url,'_blank')}else{this.current=i;this.open=true}},prev(){do{this.current=(this.current-1+this.photos.length)%this.photos.length}while(this.photos[this.current].isPdf)},next(){do{this.current=(this.current+1)%this.photos.length}while(this.photos[this.current].isPdf)}}" @keydown.escape.window="open=false;deletePhoto=null" class="p-5">
                <div class="flex items-center justify-between mb-4"><p class="text-xs text-gray-500">{{ \App\Helpers\TexteHelper::pluriel($client->photos->count(), 'fichier', 'fichiers') }}</p><button type="button" @click="$dispatch('open-photos-modal')" class="btn-primary text-xs">+ Ajouter</button></div>
                @if($client->photos->count()>0)<div class="grid grid-cols-3 sm:grid-cols-5 gap-3">@foreach($client->photos as $i=>$photo)<div class="flex flex-col gap-1"><div class="relative group cursor-pointer">@if($photo->isPdf())<a href="{{ $photo->url }}" target="_blank" class="block"><div class="w-full aspect-square bg-gradient-to-br from-red-50 to-red-100 dark:from-red-900/20 dark:to-red-800/20 rounded-lg hover:opacity-80 transition flex flex-col items-center justify-center border-2 border-red-200 dark:border-red-700"><span class="text-2xl">📄</span><span class="text-[10px] font-bold text-red-600 dark:text-red-400 mt-1">PDF</span></div></a>@else<div @click="openAt({{ $i }})"><img src="{{ $photo->url }}" alt="{{ $photo->legende }}" class="w-full aspect-square object-cover rounded-lg hover:opacity-80 transition"></div>@endif<button type="button" @click.stop="deletePhoto={id:'{{ $photo->id }}',url:'{{ route('dashboard.clients.photos.destroy',[$client,$photo]) }}?onglet=photos'}" class="absolute top-1 right-1 lg:opacity-0 lg:group-hover:opacity-100 transition w-6 h-6 bg-red-600/90 hover:bg-red-700 text-white rounded-full flex items-center justify-center text-xs shadow-lg" title="Supprimer">✕</button></div>@if($photo->legende)<p class="text-[10px] text-gray-500 dark:text-slate-400 truncate leading-tight">{{ $photo->legende }}</p>@endif</div>@endforeach</div>
                <div x-show="open" x-cloak class="fixed inset-0 z-[80] bg-black/95 flex items-center justify-center" @click="open=false"><div class="relative w-full max-w-3xl mx-4 flex flex-col items-center" @click.stop><button @click="open=false" class="absolute -top-10 right-0 text-white/70 hover:text-white text-3xl">&times;</button><img :src="photos[current].url" class="max-h-[70vh] w-auto max-w-full object-contain rounded-xl"><p class="text-white/80 text-sm mt-4" x-show="photos[current].legende" x-text="photos[current].legende"></p><p class="text-gray-500 text-xs mt-1" x-text="(current+1)+' / '+photos.filter(p=>!p.isPdf).length"></p><button x-show="photos.filter(p=>!p.isPdf).length>1" @click.stop="prev()" class="absolute left-0 top-1/3 -translate-x-14 w-10 h-10 rounded-full bg-white/15 hover:bg-white/30 text-white flex items-center justify-center"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg></button><button x-show="photos.filter(p=>!p.isPdf).length>1" @click.stop="next()" class="absolute right-0 top-1/3 translate-x-14 w-10 h-10 rounded-full bg-white/15 hover:bg-white/30 text-white flex items-center justify-center"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg></button></div></div>
                {{-- Modal confirmation suppression --}}
                <div x-show="deletePhoto" x-cloak class="fixed inset-0 z-[90] flex items-center justify-center bg-black/50" @click.self="deletePhoto=null">
                    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-xl max-w-sm w-full mx-4 p-6" @click.stop>
                        <div class="text-center">
                            <span class="text-4xl mb-3 block">🗑️</span>
                            <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-1">Supprimer ce fichier ?</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">Cette action est irréversible.</p>
                            <div class="flex gap-3 justify-center">
                                <button @click="deletePhoto=null" class="px-5 py-2.5 rounded-xl bg-gray-100 dark:bg-slate-700 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600 transition">Annuler</button>
                                <form method="POST" data-ajax :action="deletePhoto?.url">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-red-600 text-sm font-semibold text-white hover:bg-red-700 transition">Supprimer</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                @else<p class="py-12 text-center text-gray-400 text-sm">Aucun fichier</p>@endif
            </div>
        </div>
    </div>
</div>

    {{-- Modal Photos --}}
    <div x-data="{show:false}" @open-photos-modal.window="show=true" x-show="show" x-cloak class="modal-backdrop" @keydown.escape.window="show=false" @click.self="show=false">
        <div class="modal max-w-md" x-transition @click.stop>
            <div class="modal-header"><h3 class="modal-title">Ajouter des fichiers</h3><button @click="show=false" class="modal-close">✕</button></div>
            <form method="POST" data-ajax action="{{ route('dashboard.clients.photos.store', $client) }}?onglet={{ $currentTab }}" enctype="multipart/form-data" class="modal-body space-y-4">
                @csrf
                <div>
                    <label class="form-label">Fichiers (JPG, PNG, PDF)</label>
                    <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="form-input" required>
                    <p class="text-[11px] text-gray-400 mt-1">Max 10 Mo par fichier</p>
                </div>
                <div>
                    <label class="form-label">Type *</label>
                    <select name="type" required class="form-input">
                        <option value="autre">Autre</option>
                        <option value="cni">CNI</option>
                        <option value="passeport">Passeport</option>
                        <option value="permis_conduire">Permis de conduire</option>
                        <option value="avant">Avant</option>
                        <option value="apres">Après</option>
                        <option value="avant_apres">Avant/Après</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Légende</label>
                    <input type="text" name="legende" maxlength="255" class="form-input" placeholder="Description du fichier…">
                </div>
                <div>
                    <label class="form-label">Date de prise</label>
                    <input type="date" name="date_prise" class="form-input">
                </div>
                <div class="flex gap-3 pt-2">
                    <button type="submit" class="btn-primary flex-1">📤 Téléverser</button>
                    <button type="button" @click="show=false" class="btn-outline">Annuler</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Édition --}}
    <div x-data="{show:false,tc:'{{ old('type_client',$client->type_client??'personne_physique') }}'}" @open-edit-show.window="show=true" x-init="{{ $errors->any()?'show=true':'' }}" x-show="show" x-cloak class="modal-backdrop" @keydown.escape.window="show=false" @click.self="show=false">
        <div class="modal max-w-lg" x-transition @click.stop>
            <div class="modal-header">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: linear-gradient(135deg, rgba(147,51,234,0.1), rgba(236,72,153,0.1));">
                        <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                    </div>
                    <h3 class="modal-title">Modifier le client</h3>
                </div>
                <button @click="show=false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                @if($errors->any())<div class="mb-4 p-3 bg-red-50 dark:bg-red-900/30 rounded-xl text-sm text-red-600 dark:text-red-400">@foreach($errors->all() as $e)<p>• {{ $e }}</p>@endforeach</div>@endif
                <form method="POST" action="{{ route('dashboard.clients.update',$client) }}" class="space-y-4">@csrf @method('PUT')
                    <div class="form-group mb-0">
                        <label class="form-label">Type de client *</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition"
                                   :class="tc === 'personne_physique' ? 'border-primary-500 bg-primary-50 dark:border-primary-500 dark:bg-primary-500/10' : 'border-gray-200 dark:border-slate-600 hover:border-gray-300 dark:hover:border-slate-500'">
                                <input type="radio" name="type_client" value="personne_physique" class="text-primary-600" x-model="tc">
                                <span class="text-sm font-medium dark:text-gray-200">👤 Personne physique</span>
                            </label>
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition"
                                   :class="tc === 'entreprise' ? 'border-primary-500 bg-primary-50 dark:border-primary-500 dark:bg-primary-500/10' : 'border-gray-200 dark:border-slate-600 hover:border-gray-300 dark:hover:border-slate-500'">
                                <input type="radio" name="type_client" value="entreprise" class="text-primary-600" x-model="tc">
                                <span class="text-sm font-medium dark:text-gray-200">🏢 Entreprise</span>
                            </label>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <template x-if="tc === 'personne_physique'">
                            <div class="col-span-2 space-y-3">
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="form-group mb-0"><label class="form-label">Prénom *</label><input type="text" name="prenom" maxlength="50" class="form-input" value="{{ old('prenom',$client->prenom) }}"></div>
                                    <div class="form-group mb-0"><label class="form-label">Nom *</label><input type="text" name="nom" maxlength="50" class="form-input" value="{{ old('nom',$client->nom) }}"></div>
                                </div>
                                <div class="form-group mb-0">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" name="est_patient" value="1" class="rounded text-primary-600" {{ old('est_patient',$client->est_patient) ? 'checked' : '' }}>
                                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Ce client est un patient</span>
                                    </label>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Affichera "Patient" sur les factures</p>
                                </div>
                                @php $dn = old('date_naissance',$client->date_naissance); $dnMois = $dn ? substr($dn,0,2) : ''; $dnJour = $dn ? substr($dn,3,2) : ''; @endphp
                                <div class="form-group mb-0">
                                    <label class="form-label">Anniversaire (jour et mois)</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <select name="date_naissance_mois" class="form-input">
                                            <option value="">Mois</option>
                                            @foreach(['01'=>'Janvier','02'=>'Février','03'=>'Mars','04'=>'Avril','05'=>'Mai','06'=>'Juin','07'=>'Juillet','08'=>'Août','09'=>'Septembre','10'=>'Octobre','11'=>'Novembre','12'=>'Décembre'] as $n=>$m)
                                            <option value="{{ $n }}" {{ $dnMois===$n?'selected':'' }}>{{ $m }}</option>
                                            @endforeach
                                        </select>
                                        <select name="date_naissance_jour" class="form-input">
                                            <option value="">Jour</option>
                                            @for($d=1;$d<=31;$d++)@php $ds=str_pad($d,2,'0',STR_PAD_LEFT) @endphp
                                            <option value="{{ $ds }}" {{ $dnJour===$ds?'selected':'' }}>{{ $d }}</option>
                                            @endfor
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <template x-if="tc === 'entreprise'">
                            <div class="col-span-2 space-y-3">
                                <div class="form-group mb-0"><label class="form-label">Raison sociale *</label><input type="text" name="raison_sociale" maxlength="255" class="form-input" value="{{ old('raison_sociale',$client->raison_sociale) }}"></div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="form-group mb-0"><label class="form-label">N° Registre Commerce</label><input type="text" name="numero_registre_commerce" maxlength="100" class="form-input" value="{{ old('numero_registre_commerce',$client->numero_registre_commerce) }}"></div>
                                    <div class="form-group mb-0"><label class="form-label">Contact (Prénom Nom)</label><input type="text" name="prenom" maxlength="100" class="form-input" value="{{ old('prenom',$client->prenom) }}"></div>
                                </div>
                                <div class="form-group mb-0"><label class="form-label">Adresse entreprise</label><textarea name="adresse_entreprise" rows="2" maxlength="500" class="form-input resize-none">{{ old('adresse_entreprise',$client->adresse_entreprise) }}</textarea></div>
                            </div>
                        </template>
                        <div class="form-group mb-0"><label class="form-label">Téléphone *</label><input type="text" name="telephone" required maxlength="30" class="form-input" value="{{ old('telephone',$client->telephone) }}"></div>
                        <div class="form-group mb-0"><label class="form-label">Email</label><input type="email" name="email" maxlength="255" class="form-input" value="{{ old('email',$client->email) }}"></div>
                        <div class="col-span-2 form-group mb-0"><label class="form-label">Notes</label><textarea name="notes" rows="3" class="form-input resize-none">{{ old('notes',$client->notes) }}</textarea></div>
                        <template x-if="tc === 'personne_physique'">
                            <div class="col-span-2" x-data="{ showExtra: false }">
                                <button type="button" @click="showExtra = !showExtra" class="flex items-center gap-2 text-xs font-medium text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 transition-colors">
                                    <svg class="w-3.5 h-3.5 transition-transform" :class="showExtra ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    Informations supplémentaires
                                </button>
                                <div x-show="showExtra" x-collapse class="mt-3 space-y-3">
                                    <div class="form-group mb-0"><label class="form-label">Adresse</label><input type="text" name="adresse" maxlength="255" class="form-input" value="{{ old('adresse',$client->adresse) }}"></div>
                                    <div class="form-group mb-0"><label class="form-label">Pièce d'identité</label><input type="text" name="piece_identite" maxlength="100" class="form-input" value="{{ old('piece_identite',$client->piece_identite) }}"></div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="flex gap-3 pt-1"><button type="button" @click="show=false" class="btn btn-outline flex-1 justify-center">Annuler</button><button type="submit" class="btn-primary flex-1 justify-center">Enregistrer</button></div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal Impression --}}
    <div x-data="{show:false,sections:['achats','rdv'],generate(){const u=new URL('{{ route('dashboard.clients.fiche-pdf', $client) }}');this.sections.forEach(s=>u.searchParams.append('sections[]',s));window.open(u.toString(),'_blank');this.show=false}}" @open-print-modal.window="show=true" x-show="show" x-cloak class="modal-backdrop" @keydown.escape.window="show=false" @click.self="show=false">
        <div class="modal max-w-sm" x-transition @click.stop>
            <div class="modal-header"><h3 class="modal-title">🖨️ Imprimer la fiche</h3><button @click="show=false" class="modal-close">✕</button></div>
            <div class="modal-body space-y-4">
                <p class="text-sm text-gray-500 dark:text-gray-400">Sélectionnez les sections à inclure :</p>
                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 dark:border-slate-700 hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer transition">
                    <input type="checkbox" name="sections[]" value="achats" x-model="sections" class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">🛍️ Achats</span>
                </label>
                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 dark:border-slate-700 hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer transition">
                    <input type="checkbox" name="sections[]" value="rdv" x-model="sections" class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">📅 Rendez-vous</span>
                </label>
                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 dark:border-slate-700 hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer transition">
                    <input type="checkbox" name="sections[]" value="credits" x-model="sections" class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">🕐 Crédits</span>
                </label>
                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 dark:border-slate-700 hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer transition">
                    <input type="checkbox" name="sections[]" value="factures" x-model="sections" class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">🧾 Factures</span>
                </label>
                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 dark:border-slate-700 hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer transition">
                    <input type="checkbox" name="sections[]" value="commandes" x-model="sections" class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">📦 Commandes en ligne</span>
                </label>
                <p class="text-xs text-gray-400">Les informations générales (identité, contacts, statistiques) sont toujours incluses.</p>
                <div class="flex gap-3 pt-2">
                    <button type="button" @click="generate()" class="btn-primary flex-1">📄 Générer le PDF</button>
                    <button type="button" @click="show=false" class="btn-outline">Annuler</button>
                </div>
            </div>
        </div>
    </div>
