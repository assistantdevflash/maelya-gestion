<!DOCTYPE html>
<html lang="fr" class="min-h-screen">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title . ' — ' : '' }}Maëlya Gestion</title>

    {{-- Performance: DNS prefetch & Preconnect --}}
    {{-- Polices : chargement NON bloquant (media=print puis bascule en all).
         L'ancien `@import` dans app.css bloquait le premier rendu de la page
         tant que fonts.googleapis.com n'avait pas répondu. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap"
          media="print" onload="this.media='all'">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap">
    </noscript>

    {{-- PWA --}}
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#9333ea">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Maëlya Gestion">

    @include('partials.favicons')

    {{-- Theme anti-flash (critical inline script - minified) --}}
    <script>(function(){try{var t=localStorage.getItem('maelya-theme'),d=matchMedia('(prefers-color-scheme: dark)').matches;(t==='dark'||(t!=='light'&&d))&&document.documentElement.classList.add('dark')}catch(e){}})();</script>

    {{-- Vite assets with preload --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Livewire styles --}}
    @livewireStyles

    {{ $styles ?? '' }}
    @stack('head')

    @php $__institut = auth()->user()?->institut; @endphp
    @if($__institut)
    <style>
        :root {
            --couleur-primaire: {{ $__institut->couleur_primaire }};
            --couleur-secondaire: {{ $__institut->couleur_secondaire }};
            --couleur-accent: {{ $__institut->couleur_accent }};
        }
    </style>
    @endif
</head>
<body class="dashboard min-h-screen font-sans bg-purple-50/50 dark:bg-slate-900">

<div class="flex min-h-screen" x-data='{
    sidebarOpen: false,
    themeMenu: false,
    theme: localStorage.getItem("maelya-theme") || "system",
    get isDark() { return this.theme === "dark" || (this.theme === "system" && matchMedia("(prefers-color-scheme: dark)").matches) },
    setTheme(t) {
        this.theme = t;
        localStorage.setItem("maelya-theme", t);
        if (t === "dark") document.documentElement.classList.add("dark");
        else if (t === "light") document.documentElement.classList.remove("dark");
        else document.documentElement.classList.toggle("dark", matchMedia("(prefers-color-scheme: dark)").matches);
        this.themeMenu = false;
    }
}'>
    {{-- Overlay mobile --}}
    <div x-show="sidebarOpen"
         x-transition:enter="transition-opacity ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="sidebarOpen = false"
         class="fixed inset-0 z-40 bg-gray-900/60 backdrop-blur-sm lg:hidden"
         style="display:none">
    </div>

    {{-- ═══ SIDEBAR ═══ --}}
    <aside class="fixed inset-y-0 left-0 z-50 w-[260px] flex flex-col lg:translate-x-0 transition-transform duration-300 ease-out"
           :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'">
        <div class="flex flex-col flex-1 min-h-0 bg-white dark:bg-slate-900 border-r border-gray-100 dark:border-slate-700/60">

            {{-- Logo / Sélecteur d'institut (style TopResto) --}}
            @php
                $__sidebarUser = auth()->user();
                $__sidebarInstituts = $__sidebarUser->isAdmin()
                    ? $__sidebarUser->mesInstituts()->where('en_sommeil', false)->orderBy('nom')->get()
                    : collect();
                // Inclure l'institut principal s'il n'est pas dans mesInstituts()
                if ($__sidebarUser->isAdmin() && $__sidebarUser->institut && !$__sidebarInstituts->contains('id', $__sidebarUser->institut_id)) {
                    $__sidebarInstituts = $__sidebarInstituts->prepend($__sidebarUser->institut);
                }
                $__sidebarCurrentId = session('current_institut_id', $__sidebarUser->institut_id);
                $__sidebarIsMulti   = $__sidebarInstituts->count() > 1;
                $__sidebarCanSwitch = $__sidebarUser->isAdmin();
                $__sidebarCurrentInst = $__sidebarInstituts->firstWhere('id', $__sidebarCurrentId) ?? $__sidebarUser->institut;
                $__sidebarNbInstituts = $__sidebarInstituts->count();
            @endphp
            <div class="relative flex-shrink-0" x-data="{ institutMenu: false }">

                {{-- Header cliquable --}}
                @if($__sidebarCanSwitch)
                <button @click="institutMenu = !institutMenu" @click.away="institutMenu = false"
                        class="flex items-center gap-3 w-full px-4 h-16 border-b border-gray-100/80 dark:border-slate-700/60 hover:bg-gray-50/60 dark:hover:bg-slate-800/40 transition-colors text-left">
                    @if($__sidebarCurrentInst?->logo)
                    <img src="{{ $__sidebarCurrentInst->logo_url }}" alt="{{ $__sidebarCurrentInst->nom }}" class="w-9 h-9 rounded-xl object-cover flex-shrink-0">
                    @else
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shadow-glow-sm flex-shrink-0 text-white text-sm font-bold"
                         style="background: linear-gradient(135deg, #9333ea, #ec4899);">
                        {{ strtoupper(substr($__sidebarCurrentInst?->nom ?? 'M', 0, 1)) }}
                    </div>
                    @endif
                    <div class="flex-1 min-w-0">
                        <p class="font-display font-bold text-gray-900 dark:text-white text-sm leading-tight tracking-tight truncate">{{ $__sidebarCurrentInst?->nom ?? 'Mon Établissement' }}</p>
                        @if($__sidebarCurrentInst?->ville)
                        <p class="text-[11px] text-gray-400 truncate">{{ $__sidebarCurrentInst->ville }}</p>
                        @else
                        <p class="text-[11px] text-gray-400">Maëlya Gestion</p>
                        @endif
                    </div>
                    <svg class="w-4 h-4 text-gray-400 flex-shrink-0 transition-transform duration-200" :class="institutMenu ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>
                @else
                <div class="flex items-center gap-3 px-5 h-16 border-b border-gray-100/80 dark:border-slate-700/60">
                    @if($__sidebarUser->institut?->logo)
                    <img src="{{ $__sidebarUser->institut->logo_url }}" alt="{{ $__sidebarUser->institut->nom }}" class="w-9 h-9 rounded-xl object-cover flex-shrink-0">
                    @else
                    <img src="{{ asset('images/logo.png') }}" alt="Maëlya Gestion"
                         class="w-9 h-9 rounded-xl flex-shrink-0 bg-white p-0.5 shadow-glow-sm">
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="font-display font-bold text-gray-900 dark:text-white text-sm leading-none tracking-tight">Maëlya Gestion</p>
                        <p class="text-[11px] text-gray-400 mt-0.5 truncate max-w-[140px]">{{ $__sidebarUser->institut?->nom }}</p>
                    </div>
                </div>
                @endif

                {{-- Dropdown --}}
                <div x-show="institutMenu" x-cloak
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 -translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100 translate-y-0"
                     x-transition:leave-end="opacity-0 -translate-y-1"
                     class="absolute left-0 right-0 top-full z-50 bg-white dark:bg-slate-900 border-x border-b border-gray-100 dark:border-slate-700 shadow-xl rounded-b-2xl overflow-hidden">

                    {{-- Header du dropdown --}}
                    <div class="px-4 pt-3 pb-1.5">
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-[0.1em]">Vos établissements ({{ $__sidebarNbInstituts }})</p>
                    </div>

                    {{-- Liste des instituts --}}
                    @foreach($__sidebarInstituts as $__inst)
                    @if($__inst->id !== $__sidebarCurrentId)
                    <form method="POST" action="{{ route('dashboard.mes-instituts.switch', $__inst) }}">
                        @csrf
                        <button type="submit"
                                class="flex items-center gap-2.5 w-full px-4 py-2.5 text-left hover:bg-gray-50 dark:hover:bg-slate-800 transition-colors">
                            @if($__inst->logo)
                            <img src="{{ $__inst->logo_url }}" alt="{{ $__inst->nom }}" class="w-7 h-7 rounded-lg object-cover flex-shrink-0">
                            @else
                            <div class="w-7 h-7 rounded-lg flex items-center justify-center text-white text-[10px] font-bold flex-shrink-0"
                                 style="background: linear-gradient(135deg, #9333ea, #ec4899);">
                                {{ strtoupper(substr($__inst->nom, 0, 1)) }}
                            </div>
                            @endif
                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-semibold text-gray-800 dark:text-white truncate">{{ $__inst->nom }}</p>
                                @if($__inst->ville)<p class="text-[10px] text-gray-400 truncate">{{ $__inst->ville }}</p>@endif
                            </div>
                            <svg class="w-3.5 h-3.5 text-gray-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                            </svg>
                        </button>
                    </form>
                    @else
                    <div class="flex items-center gap-2.5 w-full px-4 py-2.5 bg-primary-50 dark:bg-primary-900/20">
                        @if($__inst->logo)
                        <img src="{{ $__inst->logo_url }}" alt="{{ $__inst->nom }}" class="w-7 h-7 rounded-lg object-cover flex-shrink-0">
                        @else
                        <div class="w-7 h-7 rounded-lg flex items-center justify-center text-white text-[10px] font-bold flex-shrink-0"
                             style="background: linear-gradient(135deg, #9333ea, #ec4899);">
                            {{ strtoupper(substr($__inst->nom, 0, 1)) }}
                        </div>
                        @endif
                        <div class="flex-1 min-w-0">
                            <p class="text-xs font-semibold text-primary-700 dark:text-primary-300 truncate">{{ $__inst->nom }}</p>
                            @if($__inst->ville)<p class="text-[10px] text-primary-400 truncate">{{ $__inst->ville }}</p>@endif
                        </div>
                        <svg class="w-3.5 h-3.5 text-primary-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    @endif
                    @endforeach

                    {{-- Actions --}}
                    <div class="border-t border-gray-100 dark:border-slate-700 mt-1">
                        <a href="{{ route('dashboard.mes-instituts.index') }}"
                           @click="institutMenu = false"
                           class="flex items-center gap-2.5 px-4 py-2.5 text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-slate-800 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            {{ $__sidebarNbInstituts > 1 ? 'Gérer mes établissements' : 'Gérer mon établissement' }}
                        </a>
                        @if($__sidebarUser->aPlanEntreprise())
                        <a href="{{ route('dashboard.mes-instituts.index') }}"
                           @click="institutMenu = false"
                           x-data @click="$dispatch('open-create-modal')"
                           class="flex items-center gap-2.5 px-4 py-2.5 pb-3 text-xs font-semibold transition-colors"
                           style="color: #9333ea;">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                            </svg>
                            Ajouter un établissement
                        </a>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Navigation --}}
            <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">

                @php
                    // Helpers feature-gating sidebar (disponible pour tous les roles)
                    $featureHas = fn($f) => auth()->user()->aFonctionnalite($f);
                    $featureHref = fn($f, $route) => $featureHas($f) ? $route : route('abonnement.upgrade', ['feature' => $f]);
                @endphp

                {{-- ── VUE D'ENSEMBLE ──────────────────────────────────────── --}}
                @if(auth()->user()->isAdmin() || auth()->user()->isGerant())

                <p class="px-3 mt-6 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-[0.1em]">Vue d'ensemble</p>

                <a href="{{ route('dashboard.index') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.index') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/>
                        <rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
                    </svg>
                    Tableau de bord
                </a>
                @endif

                {{-- ── MON INSTITUT (admin + gerant) ─────────────────────────────────── --}}
                @if(auth()->user()->isAdmin() || auth()->user()->isGerant())
                <p class="px-3 mt-14 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-[0.1em]">Mon établissement</p>

                @if(auth()->user()->isAdmin())
                <a href="{{ route('dashboard.mes-instituts.index') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.mes-instituts.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                    {{ isset($__sidebarNbInstituts) && $__sidebarNbInstituts > 1 ? 'Mes établissements' : 'Paramètres' }}
                </a>
                @endif

                <a href="{{ route('dashboard.prestations.index') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.prestations.*') || request()->routeIs('dashboard.categories-prestations.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                    </svg>
                    Prestations
                </a>
                @endif

                {{-- ── CLIENTS & RDV (tous les rôles) ───────────────────────── --}}
                @php
                    $rdvEchusBadge = 0;
                    if ($featureHas('rdv')) {
                        $__iid = session('current_institut_id', auth()->user()->institut_id);
                        $rdvEchusBadge = \Illuminate\Support\Facades\Cache::remember(
                            'sidebar_rdv_echus_' . $__iid,
                            now()->addMinute(),
                            fn () => \App\Models\RendezVous::where('institut_id', $__iid)
                                ->where('statut', 'en_attente')
                                ->where('debut_le', '<', now())
                                ->count()
                        );
                    }
                @endphp
                <p class="px-3 mt-14 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-[0.1em]">Clients &amp; RDV</p>

                <a href="{{ $featureHref('clients', route('dashboard.clients.index')) }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.clients.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    Clients
                    @if(!$featureHas('clients'))
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24" title="Fonctionnalité Premium"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    @elseif(!empty($sidebarNbAnniversaires) && $sidebarNbAnniversaires > 0)
                    <span class="ml-auto inline-flex items-center justify-center w-5 h-5 rounded-full bg-pink-500 text-white text-[10px] font-bold leading-none">
                        {{ $sidebarNbAnniversaires }}
                    </span>
                    @endif
                </a>

                <a href="{{ $featureHref('rdv', route('dashboard.rdv.index')) }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.rdv.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="4" width="18" height="18" rx="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    Rendez-vous
                    @if(!$featureHas('rdv'))
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    @elseif(!empty($rdvEchusBadge) && $rdvEchusBadge > 0)
                    <span class="ml-auto inline-flex items-center justify-center w-5 h-5 rounded-full bg-red-500 text-white text-[10px] font-bold leading-none">{{ $rdvEchusBadge }}</span>
                    @endif
                </a>

                {{-- ── COMMERCE ─────────────────────────────────────────────── --}}
                <p class="px-3 mt-14 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-[0.1em]">Commerce</p>

                <a href="{{ route('dashboard.caisse') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.caisse') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="1" y="4" width="22" height="16" rx="2" ry="2"/>
                        <line x1="1" y1="10" x2="23" y2="10"/>
                    </svg>
                    Caisse
                </a>

                <a href="{{ route('dashboard.ventes.index') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.ventes.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    Historique
                </a>

                @if(auth()->user()->aFonctionnalite('credits'))
                <a href="{{ route('dashboard.credits.index') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.credits.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                    </svg>
                    Crédits clients
                </a>
                @else
                <a href="{{ route('abonnement.upgrade', ['feature' => 'credits']) }}" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                    </svg>
                    <span class="flex-1 text-left">Crédits clients</span>
                    <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                </a>
                @endif

                @if(auth()->user()->isAdmin())
                <a href="{{ $featureHref('codes_reduction', route('dashboard.codes-reduction.index')) }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.codes-reduction.*') || request()->routeIs('dashboard.avoirs.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                    </svg>
                    Remises &amp; Avoirs
                    @if(!$featureHas('codes_reduction'))
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    @endif
                </a>

                @php
                    $fideliteBadge = 0;
                    $__iidFid = session('current_institut_id', auth()->user()->institut_id);
                    $fideliteProgramme = \App\Models\ProgrammeFidelite::where('institut_id', $__iidFid)->first();
                    if ($fideliteProgramme && $fideliteProgramme->actif) {
                        $fideliteBadge = \Illuminate\Support\Facades\Cache::remember(
                            'sidebar_fidelite_' . $__iidFid . '_' . $fideliteProgramme->seuil_recompense,
                            now()->addMinute(),
                            fn () => \App\Models\Client::where('institut_id', $__iidFid)
                                ->where('actif', true)
                                ->where('points_fidelite', '>=', $fideliteProgramme->seuil_recompense)
                                ->count()
                        );
                    }
                @endphp
                <a href="{{ $featureHref('fidelite', route('dashboard.fidelite.index')) }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.fidelite.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/>
                    </svg>
                    Fidélité
                    @if(!$featureHas('fidelite'))
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    @elseif($fideliteBadge > 0)
                    <span class="ml-auto inline-flex items-center justify-center w-5 h-5 text-[10px] font-bold text-white bg-emerald-500 rounded-full">{{ $fideliteBadge }}</span>
                    @endif
                </a>

                @if(auth()->user()->isAdmin())
                <a href="{{ $featureHref('finances', route('dashboard.finances.index')) }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.finances.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                    </svg>
                    Point financier
                    @if(!$featureHas('finances'))
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    @endif
                </a>
                @endif
                @endif

                {{-- ── MODULE MÉTIER (dépend du type d'établissement) ───────── --}}
                @php
                    $__moduleMetier = auth()->user()->institutActif?->moduleMetier();
                    $__moduleConfig = $__moduleMetier ? config('modules-metier.' . $__moduleMetier) : null;
                    $__moduleBadge = 0;
                    if (is_array($__moduleConfig) && ($__moduleConfig['actif'] ?? false) && $__moduleMetier === 'pressing') {
                        $__iidPressing = session('current_institut_id', auth()->user()->institut_id);
                        $__moduleBadge = \Illuminate\Support\Facades\Cache::remember(
                            'sidebar_pressing_retraits_' . $__iidPressing,
                            now()->addMinute(),
                            fn () => \Illuminate\Support\Facades\Schema::hasTable('pressing_depots')
                                ? \App\Models\PressingDepot::query()
                                    ->where('institut_id', $__iidPressing)
                                    ->whereIn('statut', ['depose', 'en_traitement', 'pret', 'partiellement_retire'])
                                    ->whereDate('date_retrait_prevue', '<=', now()->toDateString())
                                    ->count()
                                : 0
                        );
                    }
                    $__moduleBadgeCuisine = 0;
                    $__moduleBadgeCommandes = 0;
                    if (is_array($__moduleConfig) && ($__moduleConfig['actif'] ?? false) && $__moduleMetier === 'restaurant') {
                        $__iidRestaurant = session('current_institut_id', auth()->user()->institut_id);
                        $__moduleBadgeCuisine = \Illuminate\Support\Facades\Cache::remember(
                            'sidebar_restaurant_cuisine_' . $__iidRestaurant,
                            now()->addMinute(),
                            fn () => \Illuminate\Support\Facades\Schema::hasTable('restaurant_commande_lignes')
                                ? \App\Models\RestaurantCommandeLigne::query()
                                    ->where('statut', 'en_preparation')
                                    ->whereHas('commande', fn ($q) => $q->whereIn('statut', ['en_cours', 'servie']))
                                    ->count()
                                : 0
                        );
                        $__moduleBadgeCommandes = app(\App\Services\RestaurantEnLigneService::class)
                            ->nombreAValider($__iidRestaurant);
                    }
                    $__moduleBadgeLavage = 0;
                    if (is_array($__moduleConfig) && ($__moduleConfig['actif'] ?? false) && $__moduleMetier === 'lavage_auto') {
                        $__iidLavage = session('current_institut_id', auth()->user()->institut_id);
                        $__moduleBadgeLavage = \Illuminate\Support\Facades\Cache::remember(
                            'sidebar_lavage_file_' . $__iidLavage,
                            now()->addMinute(),
                            fn () => \Illuminate\Support\Facades\Schema::hasTable('lavage_passages')
                                ? \App\Models\LavagePassage::query()
                                    ->where('institut_id', $__iidLavage)
                                    ->whereIn('statut', ['en_attente', 'en_cours'])
                                    ->whereDate('date_passage', now()->toDateString())
                                    ->count()
                                : 0
                        );
                    }
                @endphp
                @if(is_array($__moduleConfig) && ($__moduleConfig['actif'] ?? false))
                    <div class="module-metier-block mx-2 mt-10 rounded-2xl border border-primary-200 bg-gradient-to-b from-primary-50 via-white to-transparent p-2.5 shadow-sm dark:border-primary-500/25 dark:from-primary-500/[0.12] dark:via-primary-500/[0.05] dark:to-transparent dark:shadow-lg dark:shadow-primary-950/20"
                         data-module="{{ $__moduleMetier }}">
                        <div class="flex items-center gap-2 px-2 pb-2.5 pt-1">
                            <span class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-xl bg-primary-100 text-sm text-primary-700 dark:bg-primary-500/20 dark:text-primary-300">
                                {{ $__moduleConfig['emoji'] ?? '📦' }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-[10px] font-bold uppercase tracking-[0.12em] text-primary-700 dark:text-primary-300">
                                    {{ $__moduleConfig['libelle'] }}
                                </p>
                                <p class="text-[9px] font-medium uppercase tracking-[0.08em] text-gray-500">Module métier</p>
                            </div>
                        </div>

                        <div class="space-y-1">
                            @foreach($__moduleConfig['menu'] ?? [] as $__item)
                                @if(Route::has($__item['route'] ?? '') && in_array(auth()->user()->role, $__item['roles'] ?? ['admin', 'gerant', 'employe'], true))
                                <a href="{{ route($__item['route']) }}"
                                   class="sidebar-link {{ request()->routeIs($__item['match'] ?? $__item['route']) ? 'active' : '' }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $__item['icon'] ?? 'M12 6v6m0 0v6m0-6h6m-6 0H6' }}"/>
                                    </svg>
                                    <span class="flex-1">{{ $__item['label'] }}</span>
                                    @if(($__item['route'] ?? '') === 'dashboard.pressing.retraits' && $__moduleBadge > 0)
                                    <span class="ml-auto inline-flex items-center justify-center w-5 h-5 text-[10px] font-bold text-white bg-amber-500 rounded-full">{{ $__moduleBadge }}</span>
                                    @endif
                                    @if(($__item['route'] ?? '') === 'dashboard.lavage.file' && $__moduleBadgeLavage > 0)
                                    <span class="ml-auto inline-flex items-center justify-center w-5 h-5 text-[10px] font-bold text-white bg-amber-500 rounded-full">{{ $__moduleBadgeLavage }}</span>
                                    @endif
                                    @if(($__item['route'] ?? '') === 'dashboard.restaurant.cuisine' && $__moduleBadgeCuisine > 0)
                                    <span class="ml-auto inline-flex items-center justify-center w-5 h-5 text-[10px] font-bold text-white bg-amber-500 rounded-full">{{ $__moduleBadgeCuisine }}</span>
                                    @endif
                                    @if(($__item['route'] ?? '') === 'dashboard.restaurant.commandes.index')
                                    <span data-sidebar-badge-commandes
                                          class="ml-auto inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1 text-[10px] font-bold text-white bg-rose-500 rounded-full{{ $__moduleBadgeCommandes > 0 ? '' : ' hidden' }}">{{ $__moduleBadgeCommandes > 99 ? '99+' : $__moduleBadgeCommandes }}</span>
                                    @endif
                                </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Depenses (employes) --}}
                @if(!auth()->user()->isAdmin())
                <a href="{{ $featureHref('finances', route('dashboard.depenses.index')) }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.depenses.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                    </svg>
                    Depenses
                    @if(!$featureHas('finances'))
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    @endif
                </a>
                @endif

                {{-- Boutique en ligne --}}
                @php
                    $boutiqueOpen = request()->routeIs('dashboard.boutique.*');
                    $__iidCmd = session('current_institut_id', auth()->user()->institut_id);
                    $nouvellesCommandes = \Illuminate\Support\Facades\Cache::remember(
                        'sidebar_commandes_nouvelles_' . $__iidCmd,
                        now()->addMinute(),
                        fn () => \App\Models\Commande::where('institut_id', $__iidCmd)
                            ->where('statut', 'nouvelle')
                            ->count()
                    );
                    // Avis en attente de modération (badge du menu).
                    $avisEnAttente = \Illuminate\Support\Facades\Cache::remember(
                        'sidebar_avis_attente_' . $__iidCmd,
                        now()->addMinute(),
                        fn () => \App\Models\AvisProduit::withoutGlobalScopes()
                            ->where('institut_id', $__iidCmd)
                            ->where('statut', 'en_attente')
                            ->count()
                    );
                @endphp
                <div x-data="{ open: {{ $boutiqueOpen ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="sidebar-link w-full {{ $boutiqueOpen ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        <span class="flex-1 text-left">Boutique en ligne</span>
                        @if($nouvellesCommandes > 0)
                        <span class="inline-flex items-center justify-center w-5 h-5 text-[10px] font-bold text-white bg-pink-500 rounded-full">{{ $nouvellesCommandes }}</span>
                        @endif
                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="open ? 'rotate-180' : ''"
                             fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="open" x-collapse class="pl-8 mt-1 space-y-1">
                        @if(auth()->user()->isAdmin())
                        <a href="{{ route('dashboard.boutique.config.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.boutique.config.index') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                            </svg>
                            <span class="flex-1">Configuration</span>
                        </a>
                        <a href="{{ route('dashboard.boutique.config.marketing') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.boutique.config.marketing') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
                            <span class="flex-1">Marketing</span>
                        </a>
                        @endif
                        <a href="{{ route('dashboard.boutique.commandes.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.boutique.commandes.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M9 2h6l4 4v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"/><polyline points="9 12 11 14 15 10"/>
                            </svg>
                            <span class="flex-1">Commandes</span>
                            @if($nouvellesCommandes > 0)
                            <span class="inline-flex items-center justify-center w-4 h-4 text-[9px] font-bold text-white bg-pink-500 rounded-full">{{ $nouvellesCommandes }}</span>
                            @endif
                        </a>
                        <a href="{{ route('dashboard.boutique.dashboard') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.boutique.dashboard') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M3 13h8V3H3zM13 21h8V11h-8zM3 21h8v-6H3zM13 3v6h8V3z"/>
                            </svg>
                            <span class="flex-1">Tableau de bord boutique</span>
                        </a>
                        <a href="{{ route('dashboard.boutique.avis.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.boutique.avis.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/>
                            </svg>
                            <span class="flex-1">Avis produits</span>
                            @if(($avisEnAttente ?? 0) > 0)
                            <span class="inline-flex items-center justify-center w-4 h-4 text-[9px] font-bold text-white bg-amber-500 rounded-full">{{ $avisEnAttente }}</span>
                            @endif
                        </a>
                    </div>
                </div>

                {{-- Devis & Factures --}}
                @if(auth()->user()->aFonctionnalite('devis_factures'))
                @php $devisFacturesOpen = request()->routeIs('dashboard.devis.*') || request()->routeIs('dashboard.factures.*'); @endphp
                <div x-data="{ open: {{ $devisFacturesOpen ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="sidebar-link w-full {{ $devisFacturesOpen ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
                        </svg>
                        <span class="flex-1 text-left">Devis &amp; Factures</span>
                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="open ? 'rotate-180' : ''"
                             fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <div x-show="open" x-collapse class="pl-8 mt-1 space-y-1">
                        <a href="{{ route('dashboard.devis.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.devis.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 5h6"/><line x1="12" y1="11" x2="12" y2="17"/><line x1="9" y1="14" x2="15" y2="14"/>
                            </svg>
                            <span class="flex-1">Devis</span>
                        </a>
                        <a href="{{ route('dashboard.factures.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.factures.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>
                            </svg>
                            <span class="flex-1">Factures</span>
                        </a>
                    </div>
                </div>
                @else
                <a href="{{ route('abonnement.upgrade', ['feature' => 'devis_factures']) }}" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                    <span class="flex-1 text-left">Devis &amp; Factures</span>
                    <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                </a>
                @endif

                @php $__iidStock = session('current_institut_id', auth()->user()->institut_id); $alertesStock = \Illuminate\Support\Facades\Cache::remember('sidebar_stock_alertes_' . $__iidStock, now()->addMinute(), fn () => \App\Models\Produit::where('institut_id', $__iidStock)->where('actif', true)->whereColumn('stock', '<=', 'seuil_alerte')->count()); @endphp
                @php $stockOpen = request()->routeIs('dashboard.stock.*') || request()->routeIs('dashboard.produits.*') || request()->routeIs('dashboard.categories-produits.*') || request()->routeIs('dashboard.fournisseurs.*') || request()->routeIs('dashboard.bons-commande.*') || request()->routeIs('dashboard.inventaires.*'); @endphp

                @if(!$featureHas('stock') && !$featureHas('produits'))
                    {{-- Bloc verrouillé : redirige directement vers la page d'upgrade --}}
                    <a href="{{ route('abonnement.upgrade', ['feature' => 'stock']) }}" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                            <polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>
                        </svg>
                        <span class="flex-1 text-left">Gestion stocks</span>
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    </a>
                @else
                <div x-data="{ open: {{ $stockOpen ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="sidebar-link w-full {{ $stockOpen ? 'active' : '' }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                            <polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>
                        </svg>
                        <span class="flex-1 text-left">Gestion stocks</span>
                        @if($alertesStock > 0)
                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-red-500 text-white text-[10px] font-bold">{{ $alertesStock }}</span>
                        @endif
                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="open ? 'rotate-180' : ''"
                             fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <div x-show="open" x-collapse class="pl-8 mt-1 space-y-1">
                        @if(auth()->user()->isAdmin() || auth()->user()->isGerant())
                        <a href="{{ route('dashboard.produits.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.produits.*') || request()->routeIs('dashboard.categories-produits.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                            <span class="flex-1">Produits</span>
                        </a>
                        @endif
                        <a href="{{ route('dashboard.stock.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.stock.index') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-4 0v2M8 7V5a2 2 0 0 0-4 0v2"/>
                            </svg>
                            <span class="flex-1">Stock</span>
                            @if($alertesStock > 0)
                                <span class="flex items-center justify-center w-4 h-4 rounded-full bg-red-500 text-white text-[9px] font-bold">{{ $alertesStock }}</span>
                            @endif
                        </a>
                        <a href="{{ route('dashboard.stock.mouvements') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.stock.mouvements') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                            </svg>
                            <span class="flex-1">Mouvements</span>
                        </a>
                        @if(auth()->user()->isAdmin())
                        <a href="{{ route('dashboard.fournisseurs.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.fournisseurs.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                            </svg>
                            <span class="flex-1">Fournisseurs</span>
                        </a>
                        @endif
                        <a href="{{ route('dashboard.bons-commande.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.bons-commande.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M9 2h6l4 4v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"/><polyline points="9 12 11 14 15 10"/>
                            </svg>
                            <span class="flex-1">Bons de commande</span>
                        </a>
                        <a href="{{ route('dashboard.inventaires.index') }}"
                           class="sidebar-link text-sm {{ request()->routeIs('dashboard.inventaires.*') ? 'active' : '' }}">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                            </svg>
                            <span class="flex-1">Inventaires</span>
                        </a>
                    </div>
                </div>
                @endif

                {{-- ── COMPTE ───────────────────────────────────────────────── --}}
                @if(auth()->user()->isAdmin())
                <p class="px-3 mt-14 mb-2 text-[10px] font-bold text-gray-400 uppercase tracking-[0.1em]">Compte</p>


                @if(auth()->user()->aPlanEntreprise())
                <a href="{{ route('dashboard.comparatif.index') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.comparatif.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M3 3v18h18M7 14l4-4 4 4 6-6"/>
                    </svg>
                    Comparatif établissements
                </a>
                @endif

                @if(!auth()->user()->isGerant())
                <a href="{{ route('abonnement.plans') }}"
                   class="sidebar-link {{ request()->routeIs('abonnement.plans') || request()->routeIs('abonnement.expire') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="1" y="4" width="22" height="16" rx="2" ry="2"/>
                        <line x1="1" y1="10" x2="23" y2="10"/>
                    </svg>
                    Abonnement
                </a>

                <a href="{{ route('abonnement.historique') }}"
                   class="sidebar-link {{ request()->routeIs('abonnement.historique') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                    </svg>
                    Mes transactions
                </a>
                @endif

                <a href="{{ $featureHref('equipe', route('dashboard.employes.index')) }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.employes.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                    Mon équipe
                    @if(!$featureHas('equipe'))
                        <svg class="ml-auto w-3.5 h-3.5 text-amber-400" fill="currentColor" viewBox="0 0 24 24"><path d="M12 1a5 5 0 00-5 5v4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-9a2 2 0 00-2-2h-2V6a5 5 0 00-5-5zm-3 9V6a3 3 0 016 0v4H9z"/></svg>
                    @endif
                </a>

                <a href="{{ route('dashboard.parrainage.index') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.parrainage.*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"/>
                    </svg>
                    Parrainage
                </a>

                <a href="{{ route('dashboard.faq') }}"
                   class="sidebar-link {{ request()->routeIs('dashboard.faq*') ? 'active' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="10"/>
                        <path d="M9 9a3 3 0 015.12 2.1c0 2-3 3-3 3"/>
                        <path d="M12 17h.01"/>
                    </svg>
                    Aide & FAQ
                </a>
                @endif
            </nav>

            {{-- Bas de sidebar --}}
            <div class="border-t border-gray-100 dark:border-slate-700/60 p-3 flex-shrink-0 space-y-2">
                @php
                    $__user = auth()->user();
                    // Si l'utilisateur n'est PAS le propriétaire de l'institut,
                    // utiliser l'abonnement du propriétaire
                    $__institut = \App\Models\Institut::find($__user->currentInstitutId());
                    if ($__institut && $__institut->proprietaire_id !== $__user->id) {
                        $__owner = \App\Models\User::find($__institut->proprietaire_id);
                        $abonnement = $__owner?->abonnementActif;
                    } else {
                        $abonnement = $__user->abonnementActif;
                    }
                @endphp
                @if($abonnement && $abonnement->plan?->duree_type === 'essai')
                @php
                    $essaiJours = $abonnement->joursRestants();
                    if ($essaiJours <= 0)      $essaiLabel = "Expire aujourd'hui";
                    elseif ($essaiJours === 1) $essaiLabel = 'Expire demain';
                    else                      $essaiLabel = $essaiJours . ' jours restants';
                    $essaiPct = max(0, min(100, round(($essaiJours / 14) * 100)));
                @endphp
                    <a href="{{ route('abonnement.plans') }}" class="block p-3 rounded-xl ring-1 transition-all hover:shadow-sm" style="background: linear-gradient(135deg, rgba(147,51,234,0.06), rgba(236,72,153,0.06)); border-color: rgba(147,51,234,0.2);">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-xs font-bold" style="background: linear-gradient(135deg, #9333ea, #ec4899); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Essai gratuit</span>
                            <span class="text-xs font-bold px-1.5 py-0.5 rounded-full text-white" style="background: linear-gradient(135deg, {{ $essaiJours <= 1 ? '#f59e0b, #ef4444' : '#9333ea, #ec4899' }});">{{ $essaiLabel }}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <div class="flex-1 h-1.5 bg-gray-200 rounded-full overflow-hidden">
                                <div class="h-full rounded-full transition-all" style="width: {{ $essaiPct }}%; background: linear-gradient(90deg, #9333ea, #ec4899);"></div>
                            </div>
                        </div>
                        <p class="text-[11px] text-gray-500 mt-1.5">S'abonner pour continuer &rarr;</p>
                    </a>
                @elseif($abonnement && $abonnement->joursRestants() <= 8)
                @php
                    $sidebarJours = $abonnement->joursRestants();
                    if ($sidebarJours <= 0)      $sidebarLabel = "Expire aujourd'hui";
                    elseif ($sidebarJours === 1) $sidebarLabel = 'Expire demain';
                    else                        $sidebarLabel = 'Expire dans ' . $sidebarJours . 'j';
                @endphp
                    <a href="{{ route('abonnement.plans') }}" class="flex items-center gap-2.5 p-2.5 bg-gradient-to-r from-amber-50 to-orange-50 rounded-xl text-xs text-amber-700 font-semibold hover:from-amber-100 hover:to-orange-100 transition-all ring-1 ring-amber-200/50">
                        <div class="w-7 h-7 rounded-lg bg-amber-100 flex items-center justify-center flex-shrink-0">
                            <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                            </svg>
                        </div>
                        <span>{{ $sidebarLabel }}</span>
                    </a>
                @endif

                <div class="flex items-center gap-3 px-2 py-2 rounded-xl hover:bg-gray-50 dark:hover:bg-slate-800 transition-colors">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center text-white font-bold text-xs flex-shrink-0 shadow-sm"
                         style="background: linear-gradient(135deg, #9333ea, #ec4899);">
                        {{ strtoupper(substr(auth()->user()->prenom ?? 'U', 0, 1)) }}{{ strtoupper(substr(auth()->user()->nom_famille ?? '', 0, 1)) }}
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-gray-900 dark:text-white truncate">{{ auth()->user()->prenom }}</p>
                        <div class="flex items-center gap-1.5 mt-0.5">
                            <p class="text-[11px] text-gray-400 capitalize">{{ auth()->user()->role }}</p>
                            @if(auth()->user()->isAdmin() && auth()->user()->abonnementActif && auth()->user()->aPlanEntreprise())
                            <span class="text-[9px] font-bold px-1.5 py-px rounded-full text-white leading-tight"
                                  style="background: linear-gradient(135deg, #9333ea, #ec4899);">Premium+</span>
                            @endif
                        </div>
                    </div>
                    <a href="{{ route('dashboard.profil.edit') }}" class="p-1.5 text-gray-400 hover:text-primary-600 rounded-lg hover:bg-white dark:hover:bg-slate-700 transition-all" title="Profil">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                    </a>
                    {{-- Bouton thème --}}
                    <div class="relative">
                        <button @click="themeMenu = !themeMenu" @click.outside="themeMenu = false"
                                class="p-1.5 text-gray-400 hover:text-primary-600 dark:hover:text-primary-400 rounded-lg hover:bg-gray-50 dark:hover:bg-slate-700 transition-all" title="Thème">
                            <svg x-show="isDark" style="width:1rem;height:1rem" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707M17.657 17.657l-.707-.707M6.343 6.343l-.707-.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                            <svg x-show="!isDark" style="width:1rem;height:1rem" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                        </button>
                        <div x-show="themeMenu" x-cloak
                             x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                             class="absolute bottom-full mb-1 right-0 w-36 bg-white dark:bg-slate-800 rounded-xl shadow-xl border border-gray-100 dark:border-white/10 p-1 z-50">
                            @foreach([['system','Système'],['light','Clair'],['dark','Sombre']] as [$val,$lbl])
                            <button @click="setTheme('{{ $val }}')" class="w-full text-left flex items-center gap-2 px-3 py-1.5 text-xs rounded-lg transition-colors"
                                    :class="theme === '{{ $val }}' ? 'bg-primary-50 dark:bg-primary-950 text-primary-700 dark:text-primary-300 font-semibold' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-white/5'">
                                {{ $lbl }}
                                <svg x-show="theme === '{{ $val }}'" class="w-3 h-3 ml-auto text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            @endforeach
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="p-1.5 text-gray-400 hover:text-red-500 rounded-lg hover:bg-red-50 dark:hover:bg-red-900/20 transition-all" title="Déconnexion">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </aside>

    {{-- ═══ CONTENU PRINCIPAL ═══ --}}
    <div class="flex-1 flex flex-col min-w-0 lg:pl-[260px] bg-gray-50 dark:bg-slate-950 pb-16 lg:pb-0">

        {{-- Topbar mobile --}}
        <header class="lg:hidden bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl border-b border-gray-100 dark:border-slate-700/60 px-4 h-14 flex items-center justify-between sticky top-0 z-30">
            <button @click="sidebarOpen = true" class="p-2 rounded-xl text-gray-500 hover:bg-gray-100 transition-colors active:scale-95">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>
            <div class="flex-1 flex justify-center">
                <button @click="window.openGlobalSearch()"
                        class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-gray-100 dark:bg-slate-800 text-xs text-gray-400 w-full max-w-[200px]">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <span class="truncate">Rechercher...</span>
                </button>
            </div>
            <div class="flex items-center gap-1.5">
                <a href="{{ route('dashboard.caisse') }}" class="btn-primary btn-sm">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    Vente
                </a>
                <x-notif-bell />
            </div>
        </header>

        {{-- Topbar desktop --}}
        <header class="hidden lg:flex sticky top-0 z-30 bg-white/80 dark:bg-slate-900/80 backdrop-blur-xl border-b border-gray-200/60 dark:border-slate-700/60 px-4 sm:px-6 lg:px-8 h-16 items-center">
            <h1 class="text-base font-semibold text-gray-900 dark:text-white flex-shrink-0 w-48">@yield('page-title', 'Tableau de bord')</h1>
            <div class="flex-1 flex justify-center">
                <button @click="window.openGlobalSearch()"
                        class="flex items-center gap-2 px-4 py-1.5 rounded-lg border border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-800 text-sm text-gray-400 hover:border-gray-300 dark:hover:border-slate-500 hover:text-gray-600 dark:hover:text-slate-300 transition-all duration-200 w-full max-w-lg">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <span class="flex-1 text-left">Rechercher client, vente, dépôt, lavage, devis, facture...</span>
                    <kbd class="hidden md:inline-flex items-center px-1.5 py-0.5 rounded-md bg-white dark:bg-slate-700 border border-gray-200 dark:border-slate-600 text-[10px] font-mono text-gray-400 dark:text-slate-400">⌘K</kbd>
                </button>
            </div>
            <div class="flex items-center gap-3 flex-shrink-0 w-48 justify-end">
                <x-notif-bell />
            </div>
        </header>

        {{-- Bannière post-sursis (J+3, lecture seule) --}}
        @if(isset($enSursis) && $enSursis && ($sursisJours ?? 0) > 2)
        <div class="px-3 sm:px-6 lg:px-8 pt-4">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800/40 rounded-xl text-sm text-red-700 dark:text-red-300">
                <div class="flex items-start gap-3 flex-1">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5 text-red-500 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                    <div>
                        <p class="font-semibold">Mode lecture seule — Abonnement expiré</p>
                        <p class="text-red-600 dark:text-red-400 mt-0.5">
                            Votre abonnement a expiré il y a {{ \App\Helpers\TexteHelper::pluriel($sursisJours, 'jour', 'jours') }}.
                            Vous ne pouvez plus enregistrer de ventes, ajouter des clients ni modifier vos données.
                        </p>
                    </div>
                </div>
                <a href="{{ route('abonnement.plans') }}"
                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-sm font-semibold text-white flex-shrink-0"
                   style="background: linear-gradient(135deg, #9333ea, #ec4899);">
                    Renouveler maintenant
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                    </svg>
                </a>
            </div>
        </div>
        @endif

        {{-- Bannière nouvelles offres promotionnelles --}}
        <div class="px-3 sm:px-6 lg:px-8 pt-2">
            <x-offre-banner class="space-y-2" :cta-route="route('abonnement.plans')" cta-label="Voir les plans" />
        </div>

        {{-- Flash messages --}}
        <div class="px-6 lg:px-8 pt-4 space-y-2">
            @if(session('success'))
                <div class="alert-success animate-slide-down" x-data="{show: true}" x-show="show" x-init="setTimeout(() => show = false, 4000)"
                     x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-2">
                    <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="flex-1">{{ session('success') }}</span>
                    <button @click="show = false" class="text-emerald-600 hover:text-emerald-800 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            @endif
            @if(session('error'))
                <div class="alert-error animate-slide-down" x-data="{show: true}" x-show="show">
                    <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="flex-1">{{ session('error') }}</span>
                </div>
            @endif
            @if(session('warning'))
                <div class="bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/50 text-amber-800 dark:text-amber-300 rounded-xl px-4 py-3 flex items-start gap-3 text-sm animate-slide-down">
                    <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <span class="flex-1">{{ session('warning') }}</span>
                </div>
            @endif

            {{-- Bannière vérification email --}}
            @if(in_array(auth()->user()->role, ['admin', 'gerant']) && !auth()->user()->email_verified_at)
            @php $joursGrace = max(0, 3 - (int) floor(auth()->user()->created_at->floatDiffInDays(now()))); @endphp
            <div class="mb-4 bg-amber-50 dark:bg-amber-900/20 border-2 border-amber-400 dark:border-amber-700 rounded-2xl p-4 shadow-sm">
                <div class="flex items-start gap-3">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    <div class="flex-1 min-w-0">
                        <h3 class="font-bold text-sm text-amber-900 dark:text-amber-200 mb-1">
                            Vérifiez votre adresse email
                        </h3>
                        <p class="text-sm text-amber-700 dark:text-amber-300 mb-3">
                            @if($joursGrace > 0)
                                Il vous reste <strong>{{ \App\Helpers\TexteHelper::pluriel($joursGrace, 'jour', 'jours') }}</strong> pour valider votre adresse <strong>{{ auth()->user()->email }}</strong>. Passé ce délai, l'accès sera bloqué.
                            @else
                                Votre délai de 3 jours est dépassé. Veuillez vérifier votre email pour continuer.
                            @endif
                        </p>
                        <a href="{{ route('verification.email') }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-bold rounded-xl text-white shadow-md active:scale-95 transition-all"
                           style="background: linear-gradient(135deg, #d97706, #b45309);">
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            Vérifier maintenant →
                        </a>
                    </div>
                </div>
            </div>
            @endif

            {{-- Bannières administrateur --}}
            @php
                try {
                    $__annoncesNonLues = \App\Models\AnnonceAdmin::actives()
                        ->whereDoesntHave('lecteurs', function($q) {
                            $q->where('user_id', auth()->id());
                        })
                        ->latest()
                        ->get()
                        ->filter(fn($a) => $a->cibleUtilisateur(auth()->user()));
                } catch (\Exception $e) {
                    // Si la table n'existe pas encore (migration non exécutée), ignorer silencieusement
                    $__annoncesNonLues = collect();
                }
            @endphp
            @foreach($__annoncesNonLues as $__annonce)
                <div class="mb-4" x-data="{show: true}" x-show="show" x-transition>
                    <div class="{{ $__annonce->getStyleClasses() }} border rounded-2xl p-4 shadow-sm">
                        <div class="flex items-start gap-3">
                            <div class="flex-shrink-0 mt-0.5">
                                {!! $__annonce->getIconSvg() !!}
                            </div>
                            <div class="flex-1 min-w-0">
                                <h3 class="font-bold text-sm mb-1">{{ $__annonce->titre }}</h3>
                                <p class="text-sm whitespace-pre-wrap mb-3">{{ $__annonce->message }}</p>
                                <button type="button"
                                        @click="fetch('{{ route('dashboard.banniere.lue', $__annonce) }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } }).then(r => r.ok && (show = false))"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold rounded-xl border-2 border-current opacity-70 hover:opacity-100 transition-opacity active:scale-95">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    C'est compris !
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Page content --}}
        <main class="flex-1 px-3 sm:px-6 lg:px-8 pt-4 sm:pt-6 pb-8 sm:pb-12">
            <div class="max-w-7xl mx-auto w-full">
                {{ $slot }}
            </div>
        </main>
        {{-- Espaceur pour la barre de navigation mobile --}}
        <div class="lg:hidden h-16 flex-shrink-0" aria-hidden="true"></div>
    </div>

    {{-- ═══ BARRE DE NAVIGATION INFÉRIEURE MOBILE ═══ --}}
    @php
    // Dans un établissement doté d'un module métier actif, la barre mobile
    // reprend le menu du module (comme la sidebar) tout en gardant l'accès au
    // tableau de bord. Les autres établissements conservent la barre générique.
    $mobileNav = [
        ['route' => 'dashboard.index', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6', 'label' => 'Accueil'],
    ];

    $__mobileModule = auth()->user()->institutActif?->moduleMetier();
    $__mobileModuleConfig = $__mobileModule ? config('modules-metier.' . $__mobileModule) : null;

    if (is_array($__mobileModuleConfig) && ($__mobileModuleConfig['actif'] ?? false)) {
        foreach (array_slice($__mobileModuleConfig['menu'] ?? [], 0, 4) as $__item) {
            if (! Route::has($__item['route'] ?? '')) {
                continue;
            }
            if (! in_array(auth()->user()->role, $__item['roles'] ?? ['admin', 'gerant', 'employe'], true)) {
                continue;
            }
            $mobileNav[] = [
                'route' => $__item['route'],
                'match' => $__item['match'] ?? $__item['route'],
                'icon' => $__item['icon'] ?? 'M12 6v6m0 0v6m0-6h6m-6 0H6',
                'label' => $__item['label_mobile'] ?? $__item['label'] ?? '',
                'module' => true,
            ];
        }
    }

    if (count($mobileNav) === 1) {
        $mobileNav = array_merge($mobileNav, [
            ['route' => 'dashboard.clients.index',      'icon' => 'M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 3h6a4 4 0 014 4v2a4 4 0 01-4 4H9a4 4 0 01-4-4V7a4 4 0 014-4z', 'label' => 'Clients'],
            ['route' => 'dashboard.caisse',             'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z', 'label' => 'Caisse'],
            ['route' => 'dashboard.finances.index',     'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'label' => 'Finances'],
            ['route' => 'dashboard.mes-instituts.index','icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z', 'label' => 'Réglages'],
        ]);
    }
    @endphp
    <nav class="lg:hidden fixed bottom-0 left-0 right-0 z-40 bg-white dark:bg-slate-900 border-t border-gray-200 dark:border-slate-700 flex"
         style="padding-bottom:env(safe-area-inset-bottom,0px);">
        @foreach($mobileNav as $item)
        @php
            $__mobileMatch = $item['match'] ?? $item['route'];
            $__mobileActif = request()->routeIs($__mobileMatch) || request()->routeIs($__mobileMatch.'.*') || request()->routeIs($__mobileMatch.'*');
        @endphp
        <a href="{{ route($item['route']) }}"
           class="flex-1 flex flex-col items-center justify-center px-1 py-2 gap-0.5 min-w-0 transition-colors
                  {{ $__mobileActif ? 'text-purple-600 dark:text-purple-400' : 'text-gray-400 dark:text-slate-500 hover:text-gray-600 dark:hover:text-slate-300' }}"
           @if(!empty($item['module'])) data-module-nav @endif
           @if(!empty($item['module']) && $__mobileActif) aria-current="page" @endif
           style="-webkit-tap-highlight-color:transparent;touch-action:manipulation;">
            <svg class="w-[22px] h-[22px] flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                      stroke-width="{{ $__mobileActif ? '2.2' : '1.6' }}"
                      d="{{ $item['icon'] }}"/>
            </svg>
            <span class="max-w-full truncate text-center text-[10px] font-medium leading-none">{{ $item['label'] }}</span>
        </a>
        @endforeach
    </nav>

    {{-- ═══ MODAL RECHERCHE GLOBALE (Cmd+K) ═══ --}}
    <div id="global-search-overlay" class="fixed inset-0 z-50 flex items-start justify-center pt-[15vh] px-4 hidden" style="background: rgba(0,0,0,0.5);">
        <div id="global-search-modal" class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-xl max-h-[70vh] overflow-hidden flex flex-col"
             onclick="event.stopPropagation()">
            <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-100 dark:border-slate-700">
                <svg class="w-5 h-5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text" id="global-search-input"
                       placeholder="Rechercher client, vente, dépôt, lavage, devis, facture..."
                       class="flex-1 bg-transparent border-0 outline-none text-sm text-gray-900 dark:text-white placeholder-gray-400"
                       autocomplete="off">
                <div id="global-search-spinner" class="hidden spinner spinner-sm flex-shrink-0" aria-hidden="true"></div>
                <button id="global-search-close" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div id="global-search-results" class="overflow-y-auto flex-1">
                <div id="global-search-empty" class="py-12 text-center">
                    <div class="w-12 h-12 bg-gray-100 dark:bg-slate-700 rounded-2xl flex items-center justify-center mx-auto mb-3">
                        <svg class="w-6 h-6 text-gray-300 dark:text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <p class="text-sm text-gray-400">Tapez au moins 2 caractères pour rechercher</p>
                </div>
                <div id="global-search-noresults" class="py-12 text-center hidden">
                    <div class="w-12 h-12 bg-gray-100 dark:bg-slate-700 rounded-2xl flex items-center justify-center mx-auto mb-3">
                        <svg class="w-6 h-6 text-gray-300 dark:text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <p class="text-sm text-gray-400">Aucun résultat pour « <span id="global-search-noresults-q"></span> »</p>
                </div>
                <div id="global-search-groups" class="py-2 hidden"></div>
            </div>
            <div class="px-4 py-2.5 border-t border-gray-100 dark:border-slate-700 flex items-center gap-4 text-[10px] text-gray-400 dark:text-slate-500">
                <span><kbd class="px-1 py-0.5 rounded bg-gray-100 dark:bg-slate-700 font-mono">↑↓</kbd> Naviguer</span>
                <span><kbd class="px-1 py-0.5 rounded bg-gray-100 dark:bg-slate-700 font-mono">↵</kbd> Ouvrir</span>
                <span><kbd class="px-1 py-0.5 rounded bg-gray-100 dark:bg-slate-700 font-mono">Esc</kbd> Fermer</span>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var overlay = document.getElementById('global-search-overlay');
        var input = document.getElementById('global-search-input');
        var spinner = document.getElementById('global-search-spinner');
        var resultsContainer = document.getElementById('global-search-results');
        var emptyEl = document.getElementById('global-search-empty');
        var noResultsEl = document.getElementById('global-search-noresults');
        var noResultsQ = document.getElementById('global-search-noresults-q');
        var groupsEl = document.getElementById('global-search-groups');
        var closeBtn = document.getElementById('global-search-close');
        var searchRoute = '{{ route('dashboard.search') }}';
        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        var debounceTimer = null;
        var selectedIndex = -1;
        var currentResults = null;

        var icons = {
            clients: '<svg class="w-3.5 h-3.5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>',
            ventes: '<svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>',
            devis: '<svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
            facture: '<svg class="w-3.5 h-3.5 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>',
            commande: '<svg class="w-3.5 h-3.5 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>',
            rdvs: '<svg class="w-3.5 h-3.5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>',
            prestations: '<svg class="w-3.5 h-3.5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            pressings: '<svg class="w-3.5 h-3.5 text-pink-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 4l4 2-2 4-2-1v11H8V9L6 10 4 6l4-2 4 2 4-2z"/></svg>',
            lavages: '<svg class="w-3.5 h-3.5 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>',
            produits: '<svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>',
            codes: '<svg class="w-3.5 h-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>',
            restaurant: '<svg class="w-3.5 h-3.5 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9h18M4.5 9L6 4h12l1.5 5M6 9v10m12-10v10M4 19h4m8 0h4"/></svg>'
        };

        function open() {
            overlay.classList.remove('hidden');
            input.value = '';
            input.focus();
            emptyEl.classList.remove('hidden');
            noResultsEl.classList.add('hidden');
            groupsEl.classList.add('hidden');
            groupsEl.innerHTML = '';
            spinner.classList.add('hidden');
            currentResults = null;
            selectedIndex = -1;
            document.body.classList.add('overflow-hidden');
        }

        function close() {
            overlay.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        overlay.addEventListener('click', function(e) { if (e.target === overlay) close(); });
        closeBtn.addEventListener('click', close);
        document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && !overlay.classList.contains('hidden')) close(); });

        // Cmd+K / Ctrl+K
        document.addEventListener('keydown', function(e) {
            if ((e.metaKey || e.ctrlKey) && e.key === 'k') { e.preventDefault(); open(); }
        });

        // Boutons topbar
        window.openGlobalSearch = function() { open(); };

        input.addEventListener('input', function() {
            clearTimeout(debounceTimer);
            var q = input.value.trim();
            if (q.length < 2) {
                emptyEl.classList.remove('hidden');
                noResultsEl.classList.add('hidden');
                groupsEl.classList.add('hidden');
                groupsEl.innerHTML = '';
                spinner.classList.add('hidden');
                currentResults = null;
                return;
            }
            spinner.classList.remove('hidden');
            debounceTimer = setTimeout(function() {
                fetch(searchRoute + '?q=' + encodeURIComponent(q), {
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                })
                .then(function(r) { return r.ok ? r.json() : null; })
                .then(function(data) {
                    spinner.classList.add('hidden');
                    currentResults = data;
                    selectedIndex = -1;
                    if (!data || !data.groupes || data.groupes.length === 0) {
                        emptyEl.classList.add('hidden');
                        noResultsEl.classList.remove('hidden');
                        noResultsQ.textContent = data ? data.q : q;
                        groupsEl.classList.add('hidden');
                        groupsEl.innerHTML = '';
                        return;
                    }
                    emptyEl.classList.add('hidden');
                    noResultsEl.classList.add('hidden');
                    groupsEl.classList.remove('hidden');
                    renderResults(data);
                })
                .catch(function() {
                    spinner.classList.add('hidden');
                });
            }, 200);
        });

        input.addEventListener('keydown', function(e) {
            if (!currentResults || !currentResults.groupes) return;
            var flat = [];
            currentResults.groupes.forEach(function(g) {
                g.resultats.forEach(function(r, idx) { flat.push({ item: r, groupe: g, idx: idx }); });
            });
            if (e.key === 'ArrowDown') { e.preventDefault(); selectedIndex = Math.min(selectedIndex + 1, flat.length - 1); highlightSelected(flat); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); selectedIndex = Math.max(selectedIndex - 1, 0); highlightSelected(flat); }
            else if (e.key === 'Enter' && selectedIndex >= 0) {
                e.preventDefault();
                var sel = flat[selectedIndex];
                if (sel && sel.item.url) { close(); window.location = sel.item.url; }
            }
        });

        function highlightSelected(flat) {
            var links = groupsEl.querySelectorAll('a');
            links.forEach(function(a, i) { a.classList.toggle('bg-primary-50', i === selectedIndex); a.classList.toggle('dark:bg-primary-900/20', i === selectedIndex); });
        }

        function renderResults(data) {
            var html = '';
            data.groupes.forEach(function(groupe) {
                html += '<div class="mb-1">';
                html += '<div class="px-4 py-2 flex items-center gap-2">';
                html += (icons[groupe.cle] || '');
                html += '<span class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-slate-500">' + escapeHtml(groupe.titre) + '</span>';
                html += '</div>';
                groupe.resultats.forEach(function(item) {
                    html += '<a href="' + escapeHtml(item.url) + '" onclick="document.getElementById(\'global-search-overlay\').classList.add(\'hidden\'); document.body.classList.remove(\'overflow-hidden\');" class="flex items-center gap-3 px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition-colors cursor-pointer group">';
                    html += '<div><p class="text-sm font-medium text-gray-900 dark:text-white group-hover:text-primary-700 dark:group-hover:text-primary-400 truncate">' + escapeHtml(item.label) + '</p>';
                    html += '<p class="text-xs text-gray-400 dark:text-slate-500 truncate">' + escapeHtml(item.sous_label) + '</p></div>';
                    html += '<svg class="w-4 h-4 text-gray-300 dark:text-slate-600 ml-auto flex-shrink-0 opacity-0 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
                    html += '</a>';
                });
                html += '</div>';
            });
            groupsEl.innerHTML = html;
        }

        function escapeHtml(str) {
            var div = document.createElement('div');
            div.textContent = str || '';
            return div.innerHTML;
        }
    })();
    </script>
</div>

{{-- Livewire n'est utilisé que par l'écran Caisse. Ailleurs, on charge Alpine
     seul (~15 Ko) au lieu du bundle Livewire complet (~237 Ko). --}}
@if(request()->routeIs('dashboard.caisse', 'dashboard.caisse.*'))
    @livewireScripts
@endif
<script>
    window.csrfToken = '{{ csrf_token() }}';
</script>

{{-- Modal de confirmation global --}}
<div x-data="{
        show: false,
        title: 'Confirmer',
        message: 'Êtes-vous sûr ?',
        confirmLabel: 'Confirmer',
        confirmClass: '!bg-red-600 hover:!bg-red-700',
        danger: true,
        formId: null,
        processing: false,
        init() {
            const open = (e) => {
                this.title        = e.detail.title        || 'Confirmer';
                this.message      = e.detail.message      || 'Êtes-vous sûr ?';
                this.confirmLabel = e.detail.confirmLabel || 'Confirmer';
                this.confirmClass = e.detail.confirmClass || '!bg-red-600 hover:!bg-red-700';
                this.danger       = e.detail.danger !== false;
                this.formId       = e.detail.formId;
                this.processing   = false;
                this.show = true;
            };
            window.addEventListener('confirm-action', open);
            window.addEventListener('confirm-delete', (e) => {
                open({ detail: {
                    title:        e.detail.title   || 'Supprimer ?',
                    message:      e.detail.message || 'Cette action est irr\u00e9versible.',
                    confirmLabel: 'Supprimer',
                    confirmClass: '!bg-red-600 hover:!bg-red-700',
                    danger:       true,
                    formId:       e.detail.formId,
                }});
            });
        },
        proceed() {
            if (this.processing || ! this.formId) return;
            this.processing = true;

            const form = document.getElementById(this.formId);
            if (! form) {
                this.show = false;
                this.processing = false;
                return;
            }

            // `requestSubmit` déclenche l'événement `submit` : les formulaires
            // `data-ajax` (et tout gestionnaire de soumission) sont interceptés,
            // là où `form.submit()` passait directement au navigateur.
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }

            // Fermeture immédiate : sans navigation (AJAX), la modale resterait
            // ouverte avec son indicateur de traitement.
            this.show = false;
            this.processing = false;
        }
     }"
     x-show="show" x-cloak class="modal-backdrop z-[60]" @keydown.escape.window="show = false" @click.self="show = false">
    <div class="modal max-w-sm" x-transition @click.stop>
        <div class="p-6 text-center">
            <div class="w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-4"
                 :class="danger ? 'bg-red-100' : 'bg-amber-100'">
                <svg class="w-6 h-6" :class="danger ? 'text-red-500' : 'text-amber-500'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
            </div>
            <h3 class="text-lg font-display font-bold text-gray-900 dark:text-white mb-2" x-text="title"></h3>
            <p class="text-sm text-gray-500 dark:text-slate-400 mb-6" x-text="message"></p>
            <div class="flex gap-3">
                <button @click="show = false" :disabled="processing" class="btn btn-outline flex-1 justify-center">Annuler</button>
                <button @click="proceed()" class="btn-primary flex-1 justify-center" :class="confirmClass" :disabled="processing">
                    <span x-show="processing" class="spinner spinner-sm" aria-hidden="true"></span>
                    <span x-text="confirmLabel"></span>
                </button>
            </div>
        </div>
    </div>
</div>

{{ $scripts ?? '' }}

{{-- ═══ Bouton flottant d'installation PWA ═══ --}}
<div id="pwa-install-banner"
     style="display:none; position:fixed; bottom:1.5rem; right:1.5rem; z-index:9999;">
    <button id="pwa-install-btn"
            style="display:flex; align-items:center; gap:0.625rem; padding:0.75rem 1.25rem;
                   background:linear-gradient(135deg,#9333ea,#ec4899);
                   color:#fff; font-family:inherit; font-size:0.875rem; font-weight:600;
                   border:none; border-radius:9999px; cursor:pointer;
                   box-shadow:0 4px 24px rgba(147,51,234,0.45); transition:transform .15s,box-shadow .15s;"
            onmouseover="this.style.transform='scale(1.04)';this.style.boxShadow='0 6px 30px rgba(147,51,234,0.55)'"
            onmouseout="this.style.transform='';this.style.boxShadow='0 4px 24px rgba(147,51,234,0.45)'">
        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
        </svg>
        <span>Installer l'application</span>
    </button>
    <button id="pwa-dismiss-btn"
            title="Ignorer"
            style="position:absolute; top:-0.5rem; right:-0.5rem; width:1.5rem; height:1.5rem;
                   background:#fff; border:1px solid #e5e7eb; border-radius:9999px;
                   display:flex; align-items:center; justify-content:center;
                   cursor:pointer; box-shadow:0 1px 4px rgba(0,0,0,.1); color:#9ca3af; font-size:0.75rem;">
        ✕
    </button>
</div>

{{-- Modale instructions (iOS / Firefox) --}}
<div id="pwa-help-modal"
     style="display:none; position:fixed; inset:0; z-index:10000;
            background:rgba(0,0,0,.55); align-items:center; justify-content:center; padding:1rem;">
    <div style="background:#fff; border-radius:1rem; padding:1.5rem; max-width:320px; width:100%;
                box-shadow:0 20px 60px rgba(0,0,0,.3); font-family:inherit;">
        <p style="margin:0 0 .75rem; font-weight:700; font-size:1rem; color:#111;">Installer Maëlya Gestion</p>
        <p style="margin:0 0 .5rem; font-size:.875rem; color:#555;">
            <strong>Android Chrome :</strong> Menu ⋮ → <em>Ajouter à l'écran d'accueil</em>
        </p>
        <p style="margin:0 0 1rem; font-size:.875rem; color:#555;">
            <strong>iPhone Safari :</strong> Partager ↑ → <em>Sur l'écran d'accueil</em>
        </p>
        <button onclick="document.getElementById('pwa-help-modal').style.display='none'"
                style="width:100%; padding:.6rem; background:linear-gradient(135deg,#9333ea,#ec4899);
                       color:#fff; border:none; border-radius:.5rem; font-weight:600;
                       font-size:.875rem; cursor:pointer;">Fermer</button>
    </div>
</div>

{{-- Fonction d'impression directe des PDF --}}
<script>
    // Les navigateurs mobiles (Chrome Android, Safari iOS) n'impriment pas le
    // contenu d'une iframe : ils impriment la page courante, voire ignorent
    // l'appel. On détecte ces appareils pour passer par le partage natif du PDF.
    function impressionMobile() {
        const ua = navigator.userAgent || '';
        const mobile = /Android|iPhone|iPad|iPod|IEMobile|Opera Mini|Mobile/i.test(ua);
        // iPadOS 13+ se présente comme un Mac tactile
        const ipad = /Macintosh/.test(ua) && navigator.maxTouchPoints > 1;
        return mobile || ipad;
    }

    async function imprimerPdfMobile(url, nomFichier) {
        try {
            const reponse = await fetch(url, { credentials: 'same-origin' });
            if (!reponse.ok) throw new Error('PDF indisponible');

            const blob = await reponse.blob();
            const fichier = new File([blob], nomFichier || 'document.pdf', { type: 'application/pdf' });

            if (navigator.canShare && navigator.canShare({ files: [fichier] })) {
                await navigator.share({ files: [fichier], title: nomFichier || 'document.pdf' });
                return;
            }
        } catch (e) {
            // Partage annulé par l'utilisateur : rien à faire
            if (e && e.name === 'AbortError') return;
            console.warn('Partage du PDF impossible, ouverture directe :', e);
        }

        // Repli : le lecteur PDF du système propose lui-même l'impression
        const fenetre = window.open(url, '_blank');
        if (!fenetre) {
            // Onglet bloqué (popup blocker) : on affiche le PDF dans l'onglet courant
            window.location.href = url;
        }
    }

    function printPDF(url, buttonElement, nomFichier) {
        if (impressionMobile()) {
            return imprimerPdfMobile(url, nomFichier);
        }

        return new Promise((resolve, reject) => {
            // Créer une iframe cachée
            const iframe = document.createElement('iframe');
            iframe.style.position = 'fixed';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = 'none';
            iframe.style.top = '-9999px';

            let loaded = false;

            // Timeout de sécurité
            const timeoutId = setTimeout(() => {
                if (!loaded) {
                    reject(new Error('Timeout lors du chargement du PDF'));
                    try {
                        document.body.removeChild(iframe);
                    } catch (e) {}
                }
            }, 10000);

            // Quand le PDF est chargé, lancer l'impression
            iframe.onload = function() {
                loaded = true;
                clearTimeout(timeoutId);

                setTimeout(function() {
                    try {
                        iframe.contentWindow.focus();
                        iframe.contentWindow.print();
                        resolve();
                    } catch (e) {
                        console.error('Erreur lors de l\'impression:', e);
                        // Fallback : ouvrir dans un nouvel onglet
                        window.open(url, '_blank');
                        reject(e);
                    }

                    // Nettoyer l'iframe après l'impression (ou après 1 minute)
                    setTimeout(function() {
                        try {
                            document.body.removeChild(iframe);
                        } catch (e) {}
                    }, 60000);
                }, 150); // Laisse au moteur PDF le temps d'afficher la première page
            };

            iframe.onerror = function() {
                loaded = true;
                clearTimeout(timeoutId);
                reject(new Error('Erreur lors du chargement du PDF'));
                try {
                    document.body.removeChild(iframe);
                } catch (e) {}
            };

            // Ajouter l'iframe au DOM et charger le PDF
            document.body.appendChild(iframe);
            iframe.src = url;
        });
    }

    // Composant Alpine.js pour bouton d'impression avec état de chargement
    function printButton() {
        return {
            loading: false,
            async print(url, nomFichier) {
                if (this.loading) return;

                this.loading = true;
                try {
                    await printPDF(url, null, nomFichier);
                } catch (e) {
                    console.error('Erreur impression:', e);
                } finally {
                    // Réactiver le bouton après un court délai
                    setTimeout(() => {
                        this.loading = false;
                    }, 1000);
                }
            }
        }
    }
</script>

{{-- PWA Service Worker + détection de mise à jour --}}
@include('partials.pwa-update')

<script>
    (function () {
        // Déjà en mode standalone = déjà ouvert comme app → rien à faire
        if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) return;
        // La caisse occupe tout l'écran : la bannière flottante masquerait le
        // panier et le bouton de validation. On l'y désactive.
        if (document.querySelector('[data-caisse-pos]')) return;
        // Utilisateur a explicitement ignoré récemment
        var dismissed = localStorage.getItem('pwa-install-dismissed');
        if (dismissed && Date.now() < parseInt(dismissed)) return;

        var banner  = document.getElementById('pwa-install-banner');
        var btn     = document.getElementById('pwa-install-btn');
        var dismiss = document.getElementById('pwa-dismiss-btn');
        var modal   = document.getElementById('pwa-help-modal');
        var deferredPrompt = null;

        // Afficher immédiatement (pas besoin d'attendre beforeinstallprompt)
        // Reset forcé via ?reset-pwa=1
        if (new URLSearchParams(location.search).get('reset-pwa') === '1') {
            localStorage.removeItem('pwa-install-dismissed');
        }
        banner.style.display = 'block';

        // Chrome/Edge/Android : stocker le prompt natif
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferredPrompt = e;
        });

        // Masquer si l'app vient d'être installée (sans verrouiller longtemps)
        window.addEventListener('appinstalled', function () {
            banner.style.display = 'none';
        });

        btn.addEventListener('click', function () {
            if (deferredPrompt) {
                // Popup native Chrome/Edge
                deferredPrompt.prompt();
                deferredPrompt.userChoice.then(function (choice) {
                    if (choice.outcome === 'accepted') banner.style.display = 'none';
                    deferredPrompt = null;
                });
            } else {
                // iOS / autres : instructions manuelles
                modal.style.display = 'flex';
            }
        });

        dismiss.addEventListener('click', function () {
            banner.style.display = 'none';
            localStorage.setItem('pwa-install-dismissed', Date.now() + 7 * 24 * 3600 * 1000);
        });
    })();
</script>
@include('partials.push-init')
@include('partials.sound-commande')
{{-- Vœux de nouvel an (1er → 7 janvier) : masqué sur la caisse pour ne pas
     interrompre un encaissement. --}}
@unless(request()->routeIs('dashboard.caisse', 'dashboard.caisse.*'))
    <x-banniere-voeux-nouvel-an />
@endunless
@include('partials.confirm-modal')
@stack('scripts')

{{-- Alpine autonome : doit venir APRÈS @stack('scripts') pour que les
     composants enregistrés sur `alpine:init` existent avant le démarrage.
     Sur la caisse, Alpine est fourni par Livewire : ne pas charger les deux. --}}
@unless(request()->routeIs('dashboard.caisse', 'dashboard.caisse.*'))
    @vite('resources/js/alpine-app.js')
@endunless
</body>
</html>
