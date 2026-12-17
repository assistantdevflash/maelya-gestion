<x-landing-layout :title="$title ?? null" :meta-description="$metaDescription ?? null">

@push('jsonld')
{{-- Liste des secteurs publiés : aide les moteurs à relier l'application
     aux recherches par métier. Elle suit la table des types d'établissement. --}}
@if(($types ?? collect())->isNotEmpty())
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'name' => 'Secteurs couverts par Maëlya Gestion',
    'itemListElement' => $types->values()->map(fn ($type, $index) => [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'name' => $type->libelle,
        'url' => route('secteur', $type->slug),
    ])->all(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
</script>
@endif
@endpush

{{-- ═══ HERO ═══ --}}
<section class="relative overflow-hidden bg-white dark:bg-slate-950">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute -top-24 right-[-10%] h-[420px] w-[420px] rounded-full bg-primary-100/70 blur-3xl dark:bg-primary-500/10"></div>
        <div class="absolute bottom-[-25%] left-[-10%] h-[380px] w-[380px] rounded-full bg-secondary-100/60 blur-3xl dark:bg-secondary-500/10"></div>
        <div class="absolute inset-0 opacity-40 dark:opacity-20" style="background-image: radial-gradient(rgb(148 163 184 / 0.45) 1px, transparent 1px); background-size: 28px 28px;"></div>
    </div>

    <div class="lp-container relative pb-16 pt-14 sm:pb-24 sm:pt-20 lg:pt-24">
        <div class="grid items-center gap-12 lg:grid-cols-2 lg:gap-16">
            <div class="lp-fade-up mx-auto max-w-xl text-center lg:mx-0 lg:max-w-none lg:text-left">
                <span class="lp-eyebrow">
                    <span class="h-1.5 w-1.5 rounded-full bg-primary-500" aria-hidden="true"></span>
                    Essai gratuit 14 jours
                </span>

                <h1 class="lp-h1 mt-5 leading-[1.08] xl:text-6xl">
                    La gestion de votre établissement,
                    <span class="text-primary-600 dark:text-primary-400">enfin simple.</span>
                </h1>

                <p class="lp-lead mt-6">
                    Caisse, rendez-vous, clients, stocks et finances — la solution de gestion qui centralise toute votre activité, quel que soit votre secteur.
                </p>

                <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row lg:justify-start">
                    <a href="{{ route('inscription') }}" class="lp-btn-primary px-6 py-3.5 text-base">
                        Essayer gratuitement
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                    <a href="#fonctionnalites" class="lp-btn-secondary px-6 py-3.5 text-base">
                        Découvrir
                    </a>
                </div>

                <ul class="mt-9 flex flex-wrap items-center justify-center gap-x-6 gap-y-2.5 text-sm text-slate-500 lg:justify-start dark:text-slate-400">
                    @foreach(['14 jours d\'essai gratuit', '100% en français', 'Mobile-first'] as $badge)
                    <li class="flex items-center gap-2">
                        <svg class="h-4 w-4 text-emerald-500" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                        {{ $badge }}
                    </li>
                    @endforeach
                </ul>
            </div>

            {{-- Aperçu de l'application --}}
            <div class="lp-fade-up-delay relative hidden justify-center lg:flex">
                <div class="relative">
                    <div class="relative mx-auto w-[280px]">
                        <div class="rounded-[2.6rem] bg-slate-900 p-2.5 shadow-2xl shadow-slate-900/25 ring-1 ring-slate-900/10">
                            <div class="overflow-hidden rounded-[2.15rem] bg-white">
                                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                                    <span class="font-display text-sm font-bold text-slate-900">Maëlya Gestion</span>
                                    <div class="flex h-7 w-7 items-center justify-center rounded-full bg-primary-50 text-primary-600">
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                                    </div>
                                </div>
                                <div class="space-y-2.5 bg-slate-50 p-3">
                                    <p class="px-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Aujourd'hui</p>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div class="rounded-2xl border border-slate-100 bg-white p-3 shadow-sm">
                                            <p class="text-[10px] font-medium text-slate-400">CA du jour</p>
                                            <p class="mt-0.5 text-lg font-extrabold text-primary-600">285 000</p>
                                            <p class="text-[10px] text-slate-400">FCFA</p>
                                        </div>
                                        <div class="rounded-2xl border border-slate-100 bg-white p-3 shadow-sm">
                                            <p class="text-[10px] font-medium text-slate-400">Ventes</p>
                                            <p class="mt-0.5 text-lg font-extrabold text-slate-900">12</p>
                                            <p class="text-[10px] font-medium text-emerald-600">+3 aujourd'hui</p>
                                        </div>
                                    </div>
                                    <div class="rounded-2xl border border-slate-100 bg-white p-3 shadow-sm">
                                        <p class="mb-2 text-[10px] font-semibold text-slate-500">CA — 7 jours</p>
                                        <div class="flex h-12 items-end gap-1.5">
                                            @foreach([35, 55, 40, 75, 50, 85, 65] as $h)
                                                <div class="flex-1 rounded-md {{ $h > 60 ? 'bg-primary-500' : 'bg-primary-100' }}" style="height: {{ $h }}%;"></div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                                <div class="flex justify-around border-t border-slate-100 bg-white px-4 py-2.5">
                                    @foreach([['Accueil', true], ['Caisse', false], ['Clients', false], ['Stock', false]] as [$nav, $active])
                                        <div class="flex flex-col items-center gap-0.5 {{ $active ? 'text-primary-600' : 'text-slate-300' }}">
                                            <div class="flex h-5 w-5 items-center justify-center rounded {{ $active ? 'bg-primary-50' : 'bg-slate-100' }}">
                                                <div class="h-2.5 w-2.5 rounded-sm bg-current"></div>
                                            </div>
                                            <span class="text-[9px] font-medium">{{ $nav }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="absolute left-[calc(100%-24px)] top-24 hidden items-center gap-2.5 rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-[11px] shadow-lg shadow-slate-900/5 xl:flex dark:border-slate-700 dark:bg-slate-900">
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        </span>
                        <span>
                            <span class="block font-semibold text-slate-900 dark:text-white">Vente validée !</span>
                            <span class="block font-normal text-slate-400">12 500 FCFA</span>
                        </span>
                    </div>
                    <div class="absolute bottom-24 right-[calc(100%-24px)] hidden items-center gap-2.5 rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-[11px] shadow-lg shadow-slate-900/5 xl:flex dark:border-slate-700 dark:bg-slate-900">
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        </span>
                        <span>
                            <span class="block font-semibold text-slate-900 dark:text-white">+3 clients</span>
                            <span class="block font-normal text-slate-400">aujourd'hui</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- ═══ CHIFFRES ═══ --}}
<section class="border-y border-slate-200/70 bg-slate-50/70 dark:border-slate-800/70 dark:bg-slate-900/40">
    <div class="lp-container py-10 sm:py-12">
        <div class="grid grid-cols-2 gap-6 text-center sm:grid-cols-4 sm:gap-8">
            @foreach([
                ['500+', 'Établissements'],
                ['98%', 'Satisfaction'],
                ['2M+', 'FCFA gérés / mois'],
                ['24/7', 'Accès permanent'],
            ] as [$stat, $label])
                <div>
                    <p class="font-display text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl dark:text-white">{{ $stat }}</p>
                    <p class="mt-1 text-sm font-medium text-slate-500 dark:text-slate-400">{{ $label }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ POUR QUI ═══ --}}
<section id="secteurs" class="lp-section">
    <div class="lp-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="lp-eyebrow">Pour qui ?</span>
            <h2 class="lp-h2 mt-4">Conçu pour les indépendants et PME de service</h2>
            <p class="lp-lead mt-4">
                @if(($types ?? collect())->isNotEmpty())
                    {{ \App\Helpers\TexteHelper::pluriel($types->count(), 'métier', 'métiers') }} déjà pris en charge. Choisissez le vôtre pour voir ce que l'application change au quotidien.
                @else
                    Quel que soit votre secteur d'activité, Maëlya Gestion s'adapte à votre métier.
                @endif
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach(($types ?? collect()) as $type)
                <a href="{{ route('secteur', $type->slug) }}"
                   class="lp-card lp-card-hover group flex items-start gap-3.5 p-4 sm:p-5">
                    <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-slate-50 text-2xl dark:bg-slate-800" aria-hidden="true">{{ $type->emoji }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-bold text-slate-900 dark:text-white">{{ $type->libelle }}</span>
                        <span class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-primary-600 dark:text-primary-400">
                            Voir la solution
                            <svg class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                        </span>
                    </span>
                </a>
            @endforeach
        </div>

        <p class="mt-10 text-center text-sm text-slate-500 dark:text-slate-400">
            Votre activité ne figure pas ici ? <a href="{{ route('contact') }}" class="lp-link">Contactez-nous</a>
        </p>
    </div>
</section>

{{-- ═══ FONCTIONNALITÉS ═══ --}}
<section id="fonctionnalites" class="lp-section lp-section-alt">
    <div class="lp-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="lp-eyebrow">Fonctionnalités</span>
            <h2 class="lp-h2 mt-4">Tout ce dont votre établissement a besoin</h2>
            <p class="lp-lead mt-4">Plus besoin de cahiers ou de tableurs. Gérez tout depuis votre téléphone.</p>
        </div>

        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach([
                ['bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300', 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z', 'Caisse rapide', 'Enregistrez une vente en moins de 30 secondes. Cash ou Mobile Money, avec ticket imprimable.'],
                ['bg-secondary-50 text-secondary-600 dark:bg-secondary-500/10 dark:text-secondary-300', 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z', 'Gestion clients', 'Base clients complète avec historique des visites, préférences et statistiques d\'achat.'],
                ['bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300', 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4', 'Stock & Alertes', 'Suivez vos produits en temps réel. Alertes automatiques quand vous manquez de stock.'],
                ['bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300', 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z', 'Rapports financiers', 'Visualisez vos revenus, dépenses et bénéfices par jour, semaine ou mois.'],
                ['bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-300', 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z', 'Multi-employés', 'Ajoutez vos employés avec des accès limités. Chaque membre se connecte avec ses identifiants.'],
                ['bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-300', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', 'Agenda & Rendez-vous', 'Gérez vos rendez-vous en ligne avec confirmations et rappels automatiques envoyés à vos clients.'],
                ['bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-300', 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z', 'Accessible partout', 'Interface mobile-first. Gérez votre établissement depuis n\'importe où, à tout moment.'],
            ] as [$tint, $icon, $title, $desc])
                <div class="lp-card lp-card-hover">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl {{ $tint }}">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="{{ $icon }}"/></svg>
                    </div>
                    <h3 class="mt-4 text-base font-bold text-slate-900 dark:text-white">{{ $title }}</h3>
                    <p class="lp-muted mt-2">{{ $desc }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ COMMENT ÇA MARCHE ═══ --}}
<section class="lp-section">
    <div class="lp-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="lp-eyebrow">En 3 étapes</span>
            <h2 class="lp-h2 mt-4">Démarrez en moins de 2 minutes</h2>
        </div>

        <div class="grid gap-10 sm:grid-cols-3">
            @foreach([
                ['1', 'Créez votre compte', 'Inscrivez-vous gratuitement avec votre nom, email et les infos de votre établissement.'],
                ['2', 'Configurez votre établissement', 'Ajoutez vos prestations, vos rendez-vous, vos produits et invitez votre équipe.'],
                ['3', 'Gérez au quotidien', 'Encaissez, suivez vos clients, consultez vos rapports. Tout est fluide.'],
            ] as [$num, $title, $desc])
                <div class="text-center">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-primary-100 bg-primary-50 font-display text-sm font-bold text-primary-700 dark:border-primary-400/20 dark:bg-primary-500/10 dark:text-primary-300">{{ $num }}</span>
                    <h3 class="mt-4 text-base font-bold text-slate-900 dark:text-white">{{ $title }}</h3>
                    <p class="lp-muted mx-auto mt-2 max-w-xs">{{ $desc }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ TARIFS ═══ --}}
<section id="tarifs" class="lp-section lp-section-alt">
    <div class="lp-container">
        <div class="mx-auto mb-14 max-w-2xl text-center">
            <span class="lp-eyebrow">Tarification transparente</span>
            <h2 class="lp-h2 mt-4">Des plans adaptés à votre activité</h2>
            <p class="lp-lead mt-4">Commencez gratuitement, évoluez à votre rythme.</p>
        </div>

        @if($plans->count() > 0)
        <div class="mx-auto grid max-w-5xl grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4 lg:gap-6">
            @foreach($plans as $plan)
            <div class="relative flex">
                <div class="lp-card flex w-full flex-col p-5 sm:p-6 {{ $plan->mis_en_avant ? 'border-primary-300 ring-2 ring-primary-500/80 dark:border-primary-400/40 dark:ring-primary-400/60' : '' }}">
                    @if($plan->mis_en_avant)
                    <span class="absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-primary-600 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-white shadow-sm">Recommandé</span>
                    @endif

                    <div class="flex-1">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ $plan->nom }}</h3>
                        @if($plan->description)
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $plan->description }}</p>
                        @endif

                        <div class="mt-5">
                            @php $offrePlan = $plan->meilleureOffre(); @endphp
                            @if($offrePlan)
                            <div class="mb-2">
                                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                                    {{ $offrePlan->badge_texte }}
                                </span>
                            </div>
                            <div>
                                <span class="font-display text-3xl font-extrabold whitespace-nowrap text-slate-900 dark:text-white">{{ number_format($plan->prixEffectif(), 0, ',', "\u{00A0}") }}</span>
                                <span class="mt-1 block text-sm font-medium text-slate-400">FCFA / mois</span>
                            </div>
                            <p class="mt-1 text-sm text-slate-400 dark:text-slate-500">
                                au lieu de <span class="line-through">{{ number_format($plan->prix, 0, ',', ' ') }} FCFA</span>
                                · <span class="font-medium text-orange-500">jusqu'au {{ $offrePlan->date_fin->format('d/m/Y') }}</span>
                            </p>
                            @else
                            <span class="font-display text-3xl font-extrabold whitespace-nowrap text-slate-900 dark:text-white">{{ number_format($plan->prix, 0, ',', "\u{00A0}") }}</span>
                            <span class="mt-1 block text-sm font-medium text-slate-400">FCFA / mois</span>
                            @endif
                        </div>

                        <ul class="mt-6 space-y-2.5 text-sm text-slate-600 dark:text-slate-300">
                            @php
                                if ($plan->slug === 'basic') {
                                    $features = [
                                        $plan->max_instituts === null ? 'Établissements illimités' : \App\Helpers\TexteHelper::pluriel($plan->max_instituts, 'établissement', 'établissements'),
                                        $plan->max_employes === null ? 'Employés illimités' : \App\Helpers\TexteHelper::pluriel($plan->max_employes, 'employé', 'employés'),
                                        'Caisse simple',
                                        'Catalogue prestations',
                                        'Historique des ventes',
                                    ];
                                } else {
                                    $features = [
                                        $plan->max_instituts === null ? 'Établissements illimités' : \App\Helpers\TexteHelper::pluriel($plan->max_instituts, 'établissement', 'établissements'),
                                        $plan->max_employes === null ? 'Employés illimités' : \App\Helpers\TexteHelper::pluriel($plan->max_employes, 'employé', 'employés'),
                                        'Caisse illimitée', 'Agenda & Rendez-vous', 'Gestion stock & clients', 'Rapports financiers',
                                    ];
                                    if ($plan->slug === 'premium-plus' || $plan->slug === 'ultra') $features[] = 'Support prioritaire';
                                    if ($plan->slug === 'premium-plus' || $plan->slug === 'ultra') $features[] = 'Vente à crédit & échéanciers';
                                    if ($plan->slug === 'premium-plus' || $plan->slug === 'ultra') $features[] = 'Edition et suivi des devis et factures';
                                }
                            @endphp
                            @foreach($features as $feature)
                            <li class="flex items-start gap-2.5">
                                <span class="mt-0.5 flex h-4 w-4 flex-shrink-0 items-center justify-center rounded-full bg-primary-50 text-primary-600 dark:bg-primary-500/15 dark:text-primary-300">
                                    <svg class="h-2.5 w-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3.5" d="M5 13l4 4L19 7"/></svg>
                                </span>
                                {{ $feature }}
                            </li>
                            @endforeach
                        </ul>
                    </div>

                    <a href="{{ route('inscription') }}"
                       class="mt-7 inline-flex w-full items-center justify-center gap-2 rounded-xl px-4 py-3 text-sm font-semibold transition {{ $plan->mis_en_avant ? 'bg-primary-600 text-white shadow-sm hover:bg-primary-700' : 'border border-slate-200 bg-white text-slate-800 hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:bg-slate-800' }}">
                        Choisir ce plan
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                </div>
            </div>
            @endforeach
        </div>
        @else
        <div class="py-12 text-center">
            <p class="lp-lead mb-5">Les plans tarifaires seront bientôt disponibles.</p>
            <a href="{{ route('contact') }}" class="lp-btn-primary">Nous contacter</a>
        </div>
        @endif
    </div>
</section>

{{-- ═══ TÉMOIGNAGES ═══ --}}
<section class="lp-section">
    <div class="lp-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="lp-eyebrow">Témoignages</span>
            <h2 class="lp-h2 mt-4">Ce que disent nos utilisateurs</h2>
        </div>
        <div class="grid gap-5 md:grid-cols-3 lg:gap-6">
            @foreach([
                ['Aicha Koné', 'Institut Beauté Prestige', 'Abidjan', 'Depuis que j\'utilise Maëlya Gestion, je sais exactement combien je gagne chaque jour. Mon comptable est content !'],
                ['Fatou Traoré', 'Onglerie Dorée', 'Bouaké', 'La caisse est tellement rapide. Mes clients sont impressionnés par les tickets que j\'imprime. Très pro !'],
                ['Marie-Claire Bah', 'Spa Zen', 'Yopougon', 'J\'ai enfin arrêté les cahiers. Je gère mes 3 employés depuis mon téléphone. C\'est magique !'],
            ] as [$name, $institut, $ville, $quote])
                <figure class="lp-card flex flex-col">
                    <div class="flex items-center gap-0.5 text-amber-400" aria-label="5 étoiles">
                        @for($i = 0; $i < 5; $i++)
                        <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                        @endfor
                    </div>
                    <blockquote class="mt-4 flex-1 text-sm italic leading-relaxed text-slate-600 dark:text-slate-300">
                        « {{ $quote }} »
                    </blockquote>
                    <figcaption class="mt-5 flex items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-primary-50 text-sm font-bold text-primary-700 dark:bg-primary-500/15 dark:text-primary-300">{{ strtoupper(substr($name, 0, 1)) }}</span>
                        <span>
                            <span class="block text-sm font-bold text-slate-900 dark:text-white">{{ $name }}</span>
                            <span class="block text-xs text-slate-400">{{ $institut }} · {{ $ville }}</span>
                        </span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ CTA FINAL ═══ --}}
<section class="pb-20 pt-2 sm:pb-28">
    <div class="lp-container">
        <div class="lp-cta-panel">
            <div class="pointer-events-none absolute -top-24 right-[-10%] h-72 w-72 rounded-full bg-primary-200/40 blur-3xl dark:bg-primary-500/10" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-24 left-[-10%] h-72 w-72 rounded-full bg-secondary-200/40 blur-3xl dark:bg-secondary-500/10" aria-hidden="true"></div>

            <div class="relative">
                <h2 class="lp-h2">Prêt(e) à transformer la gestion de votre établissement ?</h2>
                <p class="lp-lead mx-auto mt-4 max-w-xl">
                    Rejoignez plus de 500 professionnels qui font confiance à Maëlya Gestion. Essai gratuit de 14 jours, sans engagement.
                </p>
                <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="{{ route('inscription') }}" class="lp-btn-primary px-6 py-3.5 text-base">
                        Créer mon compte gratuitement
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                    <a href="{{ route('contact') }}" class="lp-btn-secondary px-6 py-3.5 text-base">Nous contacter</a>
                </div>
            </div>
        </div>
    </div>
</section>

</x-landing-layout>
