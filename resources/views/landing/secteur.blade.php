<x-landing-layout :title="$title" :meta-description="$metaDescription">

@push('jsonld')
<script type="application/ld+json">
{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
</script>
@endpush

@php
    $points = $contenu['points'] ?? [];
    $emoji = $contenu['emoji'] ?? '🏢';

    $fonctionnalites = [
        ['Caisse rapide', 'Encaissez une prestation en moins de 30 secondes. Espèces, Mobile Money, carte ou paiement mixte, avec ticket remis au client.'],
        ['Clients et historique', 'Chaque client garde son historique : visites, achats, crédits en cours et préférences.'],
        ['Rendez-vous', 'Un agenda partagé entre employés, avec confirmation et rappel automatique envoyé au client.'],
        ['Stock et alertes', 'Suivez vos produits et vos consommables, avec une alerte avant la rupture.'],
        ['Finances', 'Chiffre d\'affaires, dépenses, marge et résultat du mois, calculés sans tableur.'],
        ['Équipe', 'Chaque employé se connecte avec ses propres identifiants et un accès limité à son rôle.'],
    ];

    $questions = [];

    if (filled($contenu['question'] ?? null) && filled($contenu['reponse'] ?? null)) {
        $questions[] = [$contenu['question'], $contenu['reponse']];
    }

    foreach ($questionsCommunes as [$question, $reponse]) {
        $questions[] = [$question, $reponse];
    }
@endphp

{{-- ═══ HERO ═══ --}}
<section class="relative overflow-hidden bg-white dark:bg-slate-950">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute -top-24 right-[-10%] h-[400px] w-[400px] rounded-full bg-primary-100/70 blur-3xl dark:bg-primary-500/10"></div>
        <div class="absolute bottom-[-30%] left-[-10%] h-[340px] w-[340px] rounded-full bg-secondary-100/60 blur-3xl dark:bg-secondary-500/10"></div>
    </div>

    <div class="lp-container relative pb-16 pt-10 sm:pb-24 sm:pt-14">
        <nav aria-label="Fil d'Ariane" class="mb-8 text-sm text-slate-500 dark:text-slate-400">
            <a href="{{ route('home') }}" class="transition-colors hover:text-slate-900 dark:hover:text-white">Accueil</a>
            <span class="mx-2 text-slate-300 dark:text-slate-600" aria-hidden="true">/</span>
            <span class="font-medium text-slate-700 dark:text-slate-300">{{ $type->libelle }}</span>
        </nav>

        <div class="lp-fade-up max-w-3xl">
            <span class="lp-eyebrow">
                <span class="text-sm leading-none" aria-hidden="true">{{ $emoji }}</span>
                {{ $type->libelle }}
            </span>

            <h1 class="lp-h1 mt-5 leading-[1.1]">
                {{ $titre }}
            </h1>

            <p class="lp-lead mt-6 max-w-2xl">
                {{ $contenu['intro'] ?? '' }}
            </p>

            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('inscription') }}" class="lp-btn-primary px-6 py-3.5 text-base">
                    Essayer gratuitement
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                </a>
                <a href="{{ route('contact') }}" class="lp-btn-secondary px-6 py-3.5 text-base">
                    Poser une question
                </a>
            </div>

            <ul class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-2.5 text-sm text-slate-500 dark:text-slate-400">
                @foreach(['14 jours d\'essai gratuit', 'Sans engagement', '100% en français'] as $badge)
                <li class="flex items-center gap-2">
                    <svg class="h-4 w-4 text-emerald-500" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                    {{ $badge }}
                </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>

{{-- ═══ CE QUE ÇA CHANGE ═══ --}}
<section class="lp-section border-t border-slate-200/70 dark:border-slate-800/70">
    <div class="lp-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="lp-eyebrow">Concrètement</span>
            <h2 class="lp-h2 mt-4">Ce que Maëlya Gestion change au quotidien</h2>
        </div>

        <ul class="mx-auto grid max-w-4xl gap-4 sm:grid-cols-2">
            @foreach($points as $point)
            <li class="lp-card flex items-start gap-3 p-5">
                <span class="mt-0.5 flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                </span>
                <span class="lp-muted">{{ $point }}</span>
            </li>
            @endforeach
        </ul>
    </div>
</section>

{{-- ═══ FONCTIONNALITÉS ═══ --}}
<section class="lp-section lp-section-alt">
    <div class="lp-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="lp-eyebrow">Fonctionnalités</span>
            <h2 class="lp-h2 mt-4">Tout est déjà inclus, dès le premier jour</h2>
            <p class="lp-lead mt-4">
                Pas d'option à cocher, pas de module à installer : les fonctions essentielles sont disponibles dès l'inscription.
            </p>
        </div>

        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($fonctionnalites as [$titreFonction, $texteFonction])
            <div class="lp-card lp-card-hover">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ $titreFonction }}</h3>
                <p class="lp-muted mt-2">{{ $texteFonction }}</p>
            </div>
            @endforeach
        </div>

        <p class="mt-10 text-center">
            <a href="{{ route('inscription') }}" class="lp-link inline-flex items-center gap-1.5">
                Créer mon compte gratuitement
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
            </a>
        </p>
    </div>
</section>

{{-- ═══ AUTRES SECTEURS ═══ --}}
@if($autres->isNotEmpty())
<section class="lp-section">
    <div class="lp-container">
        <div class="mx-auto mb-10 max-w-2xl text-center">
            <span class="lp-eyebrow">Aussi disponible</span>
            <h2 class="lp-h2 mt-4">Maëlya Gestion s'adapte aussi à</h2>
        </div>

        <div class="flex flex-wrap justify-center gap-2.5">
            @foreach($autres as $autre)
            <a href="{{ route('secteur', $autre->slug) }}"
               class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:border-primary-200 hover:text-primary-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-primary-400/30 dark:hover:text-primary-300">
                <span aria-hidden="true">{{ $autre->emoji }}</span>
                {{ $autre->libelle }}
            </a>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- ═══ QUESTIONS FRÉQUENTES ═══ --}}
<section class="lp-section lp-section-alt">
    <div class="lp-container">
        <div class="mx-auto mb-10 max-w-2xl text-center">
            <span class="lp-eyebrow">Questions fréquentes</span>
            <h2 class="lp-h2 mt-4">Vos questions sur Maëlya Gestion</h2>
        </div>

        <div class="mx-auto max-w-3xl space-y-3">
            @foreach($questions as $index => [$question, $reponse])
            <details class="group lp-card overflow-hidden p-0" @if($index === 0) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4">
                    <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ $question }}</span>
                    <svg class="h-4 w-4 flex-shrink-0 text-slate-400 transition-transform duration-200 group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </summary>
                <div class="px-5 pb-5 text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                    {{ $reponse }}
                </div>
            </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ CTA FINAL ═══ --}}
<section class="pb-20 pt-16 sm:pb-28 sm:pt-24">
    <div class="lp-container">
        <div class="lp-cta-panel">
            <div class="pointer-events-none absolute -top-24 right-[-10%] h-72 w-72 rounded-full bg-primary-200/40 blur-3xl dark:bg-primary-500/10" aria-hidden="true"></div>

            <div class="relative">
                <h2 class="lp-h2">Prêt(e) à reprendre la main sur votre gestion ?</h2>
                <p class="lp-lead mx-auto mt-4 max-w-xl">
                    Essai gratuit de 14 jours, sans engagement. Vous gardez vos données si vous décidez de rester.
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
