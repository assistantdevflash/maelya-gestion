<x-landing-layout :title="$title ?? null" :meta-description="$metaDescription ?? null" :noindex="$noindex ?? false">

{{-- ═══ EN-TÊTE ═══ --}}
<section class="relative overflow-hidden bg-white dark:bg-slate-950">
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute -top-24 right-[-10%] h-[380px] w-[380px] rounded-full bg-primary-100/60 blur-3xl dark:bg-primary-500/10"></div>
    </div>

    <div class="lp-container relative pb-14 pt-16 text-center sm:pb-16 sm:pt-24">
        <div class="lp-fade-up mx-auto max-w-2xl">
            <span class="lp-eyebrow">Légal</span>
            <h1 class="lp-h1 mt-5">Mentions légales</h1>
            <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">Dernière mise à jour : {{ now()->format('d/m/Y') }}</p>
        </div>
    </div>
</section>

{{-- ═══ CONTENU ═══ --}}
<section class="lp-section border-t border-slate-200/70 dark:border-slate-800/70">
    <div class="lp-container">
        <div class="mx-auto max-w-3xl space-y-4">
            @foreach([
                ['bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-300', 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4', '1. Éditeur du site', '
                    <p>Le site <strong>maelyagestion.com</strong> est édité par la société <strong>Maëlya Tech SARL</strong>,
                    enregistrée en Côte d\'Ivoire, dont le siège social est situé à Abidjan.</p>
                    <p class="mt-2">Contact : <strong>contact@maelyagestion.com</strong></p>
                '],
                ['bg-secondary-50 text-secondary-600 dark:bg-secondary-500/10 dark:text-secondary-300', 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01', '2. Hébergement', '
                    <p>Le site est hébergé sur des serveurs sécurisés. Les données sont conservées en Afrique et/ou en Europe
                    selon les exigences de sécurité et de performance.</p>
                '],
                ['bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300', 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z', '3. Protection des données personnelles', '
                    <p>Maëlya Gestion collecte des données personnelles nécessaires au fonctionnement du service (nom, email, téléphone,
                    données de gestion d\'établissement). Ces données ne sont <strong>jamais revendues à des tiers</strong>.</p>
                    <p class="mt-2">Conformément à la législation applicable, vous disposez d\'un droit d\'accès, de rectification et de suppression
                    de vos données. Pour exercer ce droit, contactez-nous à <strong>contact@maelyagestion.com</strong>.</p>
                '],
                ['bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300', 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z', '4. Cookies', '
                    <p>Ce site utilise des cookies techniques indispensables au bon fonctionnement du service (session, sécurité).
                    <strong>Aucun cookie de tracking ou publicitaire</strong> n\'est utilisé sans votre consentement.</p>
                '],
                ['bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-300', 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z', '5. Propriété intellectuelle', '
                    <p>L\'ensemble des contenus du site (textes, logos, images, code) est la <strong>propriété exclusive de Maëlya Tech SARL</strong>.
                    Toute reproduction sans autorisation préalable est interdite.</p>
                '],
                ['bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-300', 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z', '6. Limitation de responsabilité', '
                    <p>Maëlya Gestion ne peut être tenu responsable des dommages résultant d\'une utilisation de ce site ou d\'une
                    indisponibilité temporaire du service. Nous nous efforçons d\'assurer une <strong>disponibilité maximale</strong>.</p>
                '],
            ] as [$tint, $icon, $title, $content])
            <div class="lp-card flex items-start gap-4 p-5 sm:p-6">
                <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl {{ $tint }}">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="{{ $icon }}"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $title }}</h2>
                    <div class="lp-muted mt-2 space-y-2">{!! $content !!}</div>
                </div>
            </div>
            @endforeach
        </div>

        <p class="mt-12 text-center">
            <a href="{{ route('contact') }}" class="lp-link inline-flex items-center gap-2">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                Une question sur ces mentions ? Contactez-nous
            </a>
        </p>
    </div>
</section>

</x-landing-layout>
