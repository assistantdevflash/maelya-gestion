<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#9333ea">
    <title>{{ isset($title) ? $title . ' — ' : '' }}Maëlya Gestion</title>
    <meta name="description" content="{{ $metaDescription ?? 'Caisse, clients, rendez-vous, stocks et finances dans une seule application. Sans engagement, sans complexité. Découvrez pourquoi +500 établissements font confiance à Maëlya Gestion.' }}">
    @if(!empty($noindex))
    <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="canonical" href="{{ url()->current() }}">
    @include('partials.favicons')
    <link rel="manifest" href="/manifest.json">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Maëlya Gestion">

    {{-- Open Graph --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Maëlya Gestion">
    <meta property="og:locale" content="fr_CI">
    <meta property="og:title" content="{{ isset($title) ? $title . ' — Maëlya Gestion' : 'Maëlya Gestion' }}">
    <meta property="og:description" content="{{ $metaDescription ?? 'Caisse, clients, rendez-vous, stocks et finances dans une seule application. Sans engagement, sans complexité. Découvrez pourquoi +500 établissements font confiance à Maëlya Gestion.' }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ \App\Helpers\SeoHelper::imageDefaut() }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Maëlya Gestion — La solution de gestion des indépendants et PME de service">

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ isset($title) ? $title . ' — Maëlya Gestion' : 'Maëlya Gestion' }}">
    <meta name="twitter:description" content="{{ $metaDescription ?? 'Caisse, clients, rendez-vous, stocks et finances dans une seule application. Sans engagement, sans complexité. Découvrez pourquoi +500 établissements font confiance à Maëlya Gestion.' }}">
    <meta name="twitter:image" content="{{ \App\Helpers\SeoHelper::imageDefaut() }}">
    <meta name="twitter:image:alt" content="Maëlya Gestion — La solution de gestion des indépendants et PME de service">
    {{-- Anti-flash : appliquer le thème avant le rendu --}}
    <script>
        (function() {
            try {
                var t = localStorage.getItem('maelya-theme');
                var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (t === 'dark' || (t !== 'light' && prefersDark)) {
                    document.documentElement.classList.add('dark');
                }
            } catch(e) {}
        })();
    </script>
    {{-- Alpine bundlé localement (plus de dépendance CDN) --}}
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/public.js'])
    <style>
        [x-cloak] { display: none !important; }
        @keyframes lpFadeUp { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: translateY(0); } }
        .lp-fade-up { animation: lpFadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) both; }
        .lp-fade-up-delay { animation: lpFadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) 0.12s both; }
        @media (prefers-reduced-motion: reduce) {
            .lp-fade-up, .lp-fade-up-delay { animation: none; }
        }
    </style>

    {{-- JSON-LD : Organization --}}
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "Maëlya Gestion",
        "url": "{{ url('/') }}",
        "logo": "{{ asset('favicon-192x192.png') }}",
        "description": "Logiciel de gestion tout-en-un pour etablissements de service en Cote d'Ivoire.",
        "address": {
            "@@type": "PostalAddress",
            "addressLocality": "Abidjan",
            "addressCountry": "CI"
        },
        "contactPoint": {
            "@@type": "ContactPoint",
            "email": "contact@@maelyagestion.com",
            "contactType": "customer service",
            "availableLanguage": "French"
        }
    }
    </script>

    @stack('jsonld')
</head>
<body class="landing min-h-screen bg-white text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">

    {{-- ═══ NAVBAR ═══ --}}
    <header
        x-data="{
            mobileMenu: false,
            themeMenu: false,
            theme: localStorage.getItem('maelya-theme') || 'system',
            get isDark() {
                if (this.theme === 'dark') return true;
                if (this.theme === 'light') return false;
                return window.matchMedia('(prefers-color-scheme: dark)').matches;
            },
            setTheme(t) {
                this.theme = t;
                localStorage.setItem('maelya-theme', t);
                if (t === 'dark') {
                    document.documentElement.classList.add('dark');
                } else if (t === 'light') {
                    document.documentElement.classList.remove('dark');
                } else {
                    document.documentElement.classList.toggle('dark', window.matchMedia('(prefers-color-scheme: dark)').matches);
                    if (!this._mqListener) {
                        this._mqListener = (e) => {
                            if (localStorage.getItem('maelya-theme') !== 'system') return;
                            document.documentElement.classList.toggle('dark', e.matches);
                            this.theme = 'system';
                        };
                        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', this._mqListener);
                    }
                }
                if (t !== 'system' && this._mqListener) {
                    window.matchMedia('(prefers-color-scheme: dark)').removeEventListener('change', this._mqListener);
                    this._mqListener = null;
                }
                this.themeMenu = false;
            }
        }"
        class="sticky top-0 z-50 border-b border-slate-200/80 bg-white/85 backdrop-blur-md dark:border-slate-800/80 dark:bg-slate-950/85">
        <div class="lp-container">
            <div class="flex h-16 items-center justify-between gap-4">
                {{-- Logo --}}
                <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                    <img src="{{ asset('images/logo.png') }}" alt="Maëlya Gestion" class="h-9 w-9 rounded-xl">
                    <span class="font-display text-lg font-bold tracking-tight text-slate-900 dark:text-white">Maëlya <span class="text-primary-600 dark:text-primary-400">Gestion</span></span>
                </a>

                {{-- Nav desktop --}}
                <nav class="hidden items-center gap-1 md:flex" aria-label="Navigation principale">
                    @foreach([
                        ['Accueil', 'home'],
                        ['À propos', 'about'],
                        ['FAQ', 'faq'],
                        ['Contact', 'contact'],
                    ] as [$label, $routeName])
                    <a href="{{ route($routeName) }}"
                       class="rounded-lg px-3.5 py-2 text-sm font-medium transition-colors
                              {{ request()->routeIs($routeName)
                                    ? 'bg-slate-100 text-slate-900 dark:bg-white/10 dark:text-white'
                                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        {{ $label }}
                    </a>
                    @endforeach
                </nav>

                {{-- Actions --}}
                <div class="hidden items-center gap-2 md:flex">
                    {{-- Sélecteur de thème --}}
                    <div class="relative">
                        <button @click="themeMenu = !themeMenu" @click.outside="themeMenu = false"
                                class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-white"
                                title="Changer le thème" aria-label="Changer le thème">
                            <svg x-show="isDark" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707M17.657 17.657l-.707-.707M6.343 6.343l-.707-.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                            <svg x-show="!isDark" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                        </button>
                        <div x-show="themeMenu" x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                             class="absolute right-0 top-full z-10 mt-2 w-40 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg dark:border-slate-700 dark:bg-slate-900">
                            @foreach([['system','Système','M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],['light','Clair','M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707M17.657 17.657l-.707-.707M6.343 6.343l-.707-.707M16 12a4 4 0 11-8 0 4 4 0 018 0z'],['dark','Sombre','M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z']] as [$val,$lbl,$ico])
                            <button @click="setTheme('{{ $val }}')" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm transition-colors"
                                    :class="theme === '{{ $val }}' ? 'bg-primary-50 text-primary-700 font-semibold dark:bg-primary-500/10 dark:text-primary-300' : 'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-white/5'">
                                <svg class="h-4 w-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="{{ $ico }}"/></svg>
                                {{ $lbl }}
                                <svg x-show="theme === '{{ $val }}'" class="ml-auto h-3.5 w-3.5 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            @endforeach
                        </div>
                    </div>

                    @auth
                        <a href="{{ auth()->user()->role === 'super_admin' ? route('admin.dashboard') : route('dashboard.index') }}"
                           class="inline-flex items-center gap-1.5 rounded-xl bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-700">
                            Mon espace
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-lg px-3.5 py-2 text-sm font-medium text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/5 dark:hover:text-white">Connexion</a>
                        <a href="{{ route('inscription') }}" class="inline-flex items-center gap-1.5 rounded-xl bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-700">
                            Essayer gratuitement
                        </a>
                    @endauth
                </div>

                {{-- Burger --}}
                <button @click="mobileMenu = !mobileMenu"
                        class="flex h-10 w-10 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-slate-100 md:hidden dark:text-slate-300 dark:hover:bg-white/10"
                        aria-label="Ouvrir le menu">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path x-show="!mobileMenu" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        <path x-show="mobileMenu" x-cloak stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            {{-- Menu mobile --}}
            <div x-show="mobileMenu" x-cloak
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 -translate-y-2"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0 -translate-y-2"
                 class="border-t border-slate-200/80 pb-4 pt-3 md:hidden dark:border-slate-800/80">
                <nav class="space-y-1" aria-label="Navigation mobile">
                    @foreach([
                        ['Accueil', 'home'], ['À propos', 'about'], ['FAQ', 'faq'], ['Contact', 'contact']
                    ] as [$label, $routeName])
                    <a href="{{ route($routeName) }}"
                       class="block rounded-lg px-3 py-2.5 text-sm font-medium transition-colors
                              {{ request()->routeIs($routeName)
                                    ? 'bg-slate-100 text-slate-900 dark:bg-white/10 dark:text-white'
                                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/5 dark:hover:text-white' }}">
                        {{ $label }}
                    </a>
                    @endforeach
                </nav>
                <div class="mt-3 flex flex-col gap-2 border-t border-slate-200/80 pt-3 dark:border-slate-800/80">
                    @auth
                        <a href="{{ auth()->user()->role === 'super_admin' ? route('admin.dashboard') : route('dashboard.index') }}" class="inline-flex w-full items-center justify-center rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white">Mon espace</a>
                    @else
                        <a href="{{ route('login') }}" class="inline-flex w-full items-center justify-center rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-200">Connexion</a>
                        <a href="{{ route('inscription') }}" class="inline-flex w-full items-center justify-center rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white">Essayer gratuitement</a>
                    @endauth
                </div>
            </div>
        </div>
    </header>

    {{-- Main --}}
    <main>
        {{ $slot }}
    </main>

    {{-- Toast offre promotionnelle (sticky bottom-right) --}}
    <x-offre-toast />

    {{-- ═══ FOOTER ═══ --}}
    <footer class="border-t border-slate-200/80 bg-slate-50/70 dark:border-slate-800/80 dark:bg-slate-950/80" role="contentinfo">
        <div class="lp-container py-14">
            <div class="grid gap-10 md:grid-cols-12">
                {{-- Branding --}}
                <div class="md:col-span-5">
                    <div class="mb-4 flex items-center gap-2.5">
                        <img src="{{ asset('images/logo.png') }}" alt="Maëlya Gestion" class="h-9 w-9 rounded-xl">
                        <span class="font-display text-lg font-bold tracking-tight text-slate-900 dark:text-white">Maëlya <span class="text-primary-600 dark:text-primary-400">Gestion</span></span>
                    </div>
                    <p class="lp-muted max-w-sm">
                        La solution de gestion tout-en-un pour les indépendants et PME de service en Côte d'Ivoire et en Afrique de l'Ouest.
                    </p>
                </div>

                {{-- Navigation --}}
                <div class="md:col-span-3">
                    <h3 class="mb-4 text-xs font-semibold uppercase tracking-[0.14em] text-slate-900 dark:text-white">Navigation</h3>
                    <ul class="space-y-2.5 text-sm text-slate-600 dark:text-slate-400">
                        <li><a href="{{ route('about') }}" class="transition-colors hover:text-primary-600 dark:hover:text-primary-400">À propos</a></li>
                        <li><a href="{{ route('faq') }}" class="transition-colors hover:text-primary-600 dark:hover:text-primary-400">FAQ</a></li>
                        <li><a href="{{ route('contact') }}" class="transition-colors hover:text-primary-600 dark:hover:text-primary-400">Contact</a></li>
                        <li><a href="{{ route('mentions') }}" class="transition-colors hover:text-primary-600 dark:hover:text-primary-400">Mentions légales</a></li>
                    </ul>
                </div>

                {{-- Compte --}}
                <div class="md:col-span-4">
                    <h3 class="mb-4 text-xs font-semibold uppercase tracking-[0.14em] text-slate-900 dark:text-white">Commencer</h3>
                    <ul class="space-y-2.5 text-sm text-slate-600 dark:text-slate-400">
                        <li><a href="{{ route('inscription') }}" class="transition-colors hover:text-primary-600 dark:hover:text-primary-400">Créer un compte</a></li>
                        <li><a href="{{ route('login') }}" class="transition-colors hover:text-primary-600 dark:hover:text-primary-400">Se connecter</a></li>
                    </ul>
                    <a href="{{ route('inscription') }}" class="lp-btn-primary mt-5 w-full sm:w-auto">
                        Essayer gratuitement
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                </div>
            </div>

            {{-- Secteurs : liens internes vers les pages « métier ».
                 La liste suit les types d'établissement actifs de
                 l'administration, sans liste figée dans le code. --}}
            @php
                $secteursPiedDePage = $types ?? \App\Models\EtablissementType::pourSeo();
            @endphp
            @if($secteursPiedDePage->isNotEmpty())
            <div class="mt-12 border-t border-slate-200/80 pt-8 dark:border-slate-800/80">
                <h3 class="mb-3 text-xs font-semibold uppercase tracking-[0.14em] text-slate-900 dark:text-white">Secteurs d'activité</h3>
                <ul class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    @foreach($secteursPiedDePage as $secteurPiedDePage)
                    <li>
                        <a href="{{ route('secteur', $secteurPiedDePage->slug) }}" class="text-slate-600 transition-colors hover:text-primary-600 dark:text-slate-400 dark:hover:text-primary-400">
                            {{ $secteurPiedDePage->libelle }}
                        </a>
                    </li>
                    @endforeach
                </ul>
            </div>
            @endif

            <div class="mt-10 flex flex-col gap-2 border-t border-slate-200/80 pt-6 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800/80 dark:text-slate-500">
                <p>© {{ date('Y') }} Maëlya Gestion. Tous droits réservés.</p>
                <p>Conçu en Côte d'Ivoire · <a href="mailto:contact@maelyagestion.com" class="hover:text-primary-600 dark:hover:text-primary-400">contact@maelyagestion.com</a></p>
            </div>
        </div>
    </footer>

{{-- ═══ Bouton flottant d'installation PWA ═══ --}}
<div id="pwa-install-banner"
     style="display:none; position:fixed; bottom:1.5rem; right:1.5rem; z-index:9999;">
    <button id="pwa-install-btn"
            style="display:flex; align-items:center; gap:0.625rem; padding:0.75rem 1.25rem;
                   background:#9333ea;
                   color:#fff; font-family:inherit; font-size:0.875rem; font-weight:600;
                   border:none; border-radius:9999px; cursor:pointer;
                   box-shadow:0 6px 20px rgba(147,51,234,0.28); transition:transform .15s,box-shadow .15s;"
            onmouseover="this.style.transform='scale(1.04)';this.style.boxShadow='0 8px 24px rgba(147,51,234,0.35)'"
            onmouseout="this.style.transform='';this.style.boxShadow='0 6px 20px rgba(147,51,234,0.28)'">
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
                style="width:100%; padding:.6rem; background:#9333ea;
                       color:#fff; border:none; border-radius:.5rem; font-weight:600;
                       font-size:.875rem; cursor:pointer;">Fermer</button>
    </div>
</div>

{{-- PWA Service Worker + détection de mise à jour --}}
@include('partials.pwa-update')

<script>
    (function () {
        // Déjà en mode standalone = déjà ouvert comme app → rien à faire
        if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) return;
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

        // Masquer si l'app vient d'être installée (ne pas verrouiller longtemps)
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
                // iOS / autres : afficher les instructions manuelles
                modal.style.display = 'flex';
            }
        });

        dismiss.addEventListener('click', function () {
            banner.style.display = 'none';
            // Masquer 7 jours seulement si l'utilisateur clique explicitement ✕
            localStorage.setItem('pwa-install-dismissed', Date.now() + 7 * 24 * 3600 * 1000);
        });
    })();
</script>
</body>
</html>
