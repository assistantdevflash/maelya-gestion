<x-landing-layout :title="$title ?? null" :meta-description="$metaDescription ?? null">

{{-- ═══ EN-TÊTE ═══ --}}
<section class="relative overflow-hidden bg-white dark:bg-slate-950">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute -top-24 right-[-10%] h-[400px] w-[400px] rounded-full bg-primary-100/70 blur-3xl dark:bg-primary-500/10"></div>
        <div class="absolute bottom-[-30%] left-[-10%] h-[320px] w-[320px] rounded-full bg-secondary-100/50 blur-3xl dark:bg-secondary-500/10"></div>
    </div>

    <div class="lp-container relative pb-16 pt-16 text-center sm:pb-20 sm:pt-24">
        <div class="lp-fade-up mx-auto max-w-2xl">
            <span class="lp-eyebrow">Notre histoire</span>
            <h1 class="lp-h1 mt-5">
                À propos de <span class="text-primary-600 dark:text-primary-400">Maëlya Gestion</span>
            </h1>
            <p class="lp-lead mt-5">
                La solution de gestion conçue en Côte d'Ivoire, pensée pour les entrepreneurs et établissements de service africains.
            </p>
        </div>
    </div>
</section>

{{-- ═══ NOTRE MISSION ═══ --}}
<section class="lp-section border-t border-slate-200/70 dark:border-slate-800/70">
    <div class="lp-container">
        <div class="grid items-center gap-12 md:grid-cols-2 lg:gap-16">
            <div>
                <span class="lp-eyebrow">Notre mission</span>
                <h2 class="lp-h2 mt-4 leading-snug">Donner aux professionnels le temps de se concentrer sur l'essentiel</h2>
                <div class="lp-muted mt-5 space-y-4 text-base">
                    <p>
                        <strong class="text-slate-900 dark:text-white">Maëlya Gestion</strong> est né d'un constat simple : les entrepreneurs et gérants d'établissements de service passent trop de temps sur leurs tâches administratives — cahiers, stocks, finances — au détriment de leur cœur de métier.
                    </p>
                    <p>
                        Nous avons créé une application simple, rapide et pensée pour le contexte local. Paiements Mobile Money, interface 100% en français, conçue pour fonctionner même avec une connexion internet modeste. Quel que soit votre secteur — beauté, mode, pressing, commerce, services — Maëlya Gestion s'adapte.
                    </p>
                    <p>
                        Notre promesse : <strong class="text-primary-700 dark:text-primary-300">vous donner plus de temps pour vous concentrer sur votre activité</strong>.
                    </p>
                </div>
            </div>

            <div class="relative">
                <div class="lp-card rounded-3xl bg-slate-50/80 p-8 text-center sm:p-10 dark:bg-slate-900/70">
                    <div class="mx-auto mb-6 flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300">
                        <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                    </div>
                    <blockquote class="text-base italic leading-relaxed text-slate-700 dark:text-slate-300">
                        « Nous croyons que chaque professionnel mérite des outils adaptés, peu importe la taille de son établissement. »
                    </blockquote>
                    <p class="mt-5 text-sm font-semibold text-primary-600 dark:text-primary-400">— L'équipe Maëlya Gestion</p>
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
                ['100%', 'En français'],
                ['FCFA', 'Monnaie locale'],
                ['24/7', 'Disponibilité'],
            ] as [$stat, $label])
                <div>
                    <p class="font-display text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl dark:text-white">{{ $stat }}</p>
                    <p class="mt-1 text-sm font-medium text-slate-500 dark:text-slate-400">{{ $label }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ NOS VALEURS ═══ --}}
<section class="lp-section">
    <div class="lp-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="lp-eyebrow">Nos valeurs</span>
            <h2 class="lp-h2 mt-4">Ce qui nous guide au quotidien</h2>
        </div>

        <div class="grid gap-5 sm:grid-cols-3 lg:gap-6">
            @foreach([
                ['bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300', 'M13 10V3L4 14h7v7l9-11h-7z', 'Simplicité', 'Chaque fonctionnalité est pensée pour être utilisée en quelques secondes, même sans formation.'],
                ['bg-secondary-50 text-secondary-600 dark:bg-secondary-500/10 dark:text-secondary-300', 'M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'Local d\'abord', 'Conçu pour la réalité ivoirienne : Mobile Money, FCFA, interface en français.'],
                ['bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300', 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z', 'Sécurité', 'Vos données sont chiffrées, hébergées en sécurité et jamais partagées à des tiers.'],
            ] as [$tint, $icon, $title, $desc])
            <div class="lp-card lp-card-hover text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl {{ $tint }}">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="{{ $icon }}"/></svg>
                </div>
                <h3 class="mt-4 text-base font-bold text-slate-900 dark:text-white">{{ $title }}</h3>
                <p class="lp-muted mt-2">{{ $desc }}</p>
            </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ═══ CTA ═══ --}}
<section class="pb-20 pt-2 sm:pb-28">
    <div class="lp-container">
        <div class="lp-cta-panel">
            <div class="pointer-events-none absolute -top-24 right-[-10%] h-72 w-72 rounded-full bg-primary-200/40 blur-3xl dark:bg-primary-500/10" aria-hidden="true"></div>

            <div class="relative">
                <h2 class="lp-h2">Envie d'en savoir plus ?</h2>
                <p class="lp-lead mx-auto mt-4 max-w-xl">Testez gratuitement pendant 14 jours, sans engagement.</p>
                <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="{{ route('inscription') }}" class="lp-btn-primary px-6 py-3.5 text-base">
                        Créer mon compte
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                    </a>
                    <a href="{{ route('contact') }}" class="lp-btn-secondary px-6 py-3.5 text-base">Nous contacter</a>
                </div>
            </div>
        </div>
    </div>
</section>

</x-landing-layout>
