{{-- Fiche de menu publique (QR code de la carte, §3.12 de
     docs/MODULE-METIER-RESTAURANT.md). Page autonome, mobile d'abord, sans
     compte : sections de la carte et plats actifs, prix de la carte. --}}
@php
    $menuUrl = route('public.menu', $institut->slug);
    $ogImage = \App\Helpers\SeoHelper::imagePourInstitut($institut);
    $menuDescription = 'Découvrez la carte de ' . $institut->nom
        . ($institut->ville ? ' à ' . $institut->ville : '')
        . ' : plats, descriptions et prix.';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $institut->nom }} — La carte</title>
    <meta name="description" content="{{ $menuDescription }}">
    <link rel="canonical" href="{{ $menuUrl }}">
    <meta name="robots" content="index, follow">

    {{-- Open Graph / partage --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $institut->nom }}">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:url" content="{{ $menuUrl }}">
    <meta property="og:title" content="{{ $institut->nom }} — La carte">
    <meta property="og:description" content="{{ $menuDescription }}">
    <meta property="og:image" content="{{ $ogImage }}">
    @if(\App\Helpers\SeoHelper::estImageDefaut($ogImage))
    <meta property="og:image:width" content="{{ \App\Helpers\SeoHelper::LARGEUR_DEFAUT }}">
    <meta property="og:image:height" content="{{ \App\Helpers\SeoHelper::HAUTEUR_DEFAUT }}">
    @endif
    <meta property="og:image:alt" content="{{ $institut->nom }}">

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $institut->nom }} — La carte">
    <meta name="twitter:description" content="{{ $menuDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $institut->nom }}">

    @include('partials.favicons')
    @vite('resources/css/app.css')

    {{-- Couleurs de l'établissement --}}
    @include('boutique.partials.couleurs', ['institut' => $institut])

    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
            .menu-impression { box-shadow: none !important; }
        }
    </style>
</head>
<body class="antialiased bg-gray-50 text-gray-900 min-h-screen">

<header class="boutique-header text-white">
    <div class="max-w-3xl mx-auto px-4 py-6 flex items-center gap-4">
        @if($institut->aUnLogo())
            <img src="{{ $institut->logo_url }}" alt="Logo {{ $institut->nom }}"
                 width="56" height="56"
                 class="w-14 h-14 rounded-2xl object-cover bg-white/20 flex-shrink-0">
        @else
            <div class="w-14 h-14 rounded-2xl bg-white/20 flex items-center justify-center font-black text-2xl flex-shrink-0" aria-hidden="true">
                {{ mb_strtoupper(mb_substr($institut->nom, 0, 1)) }}
            </div>
        @endif
        <div class="min-w-0 flex-1">
            <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-white/75">La carte</p>
            <h1 class="text-xl sm:text-2xl font-bold leading-tight break-words">{{ $institut->nom }}</h1>
            @if($institut->ville)
                <p class="text-sm text-white/80">{{ $institut->ville }}</p>
            @endif
        </div>
        @if($institut->telephone)
            <a href="tel:{{ $institut->telephone }}"
               class="no-print inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold text-white bg-white/15 hover:bg-white/25 transition flex-shrink-0"
               aria-label="Appeler {{ $institut->nom }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                </svg>
                <span class="hidden sm:inline">Appeler</span>
            </a>
        @endif
    </div>
</header>

<main class="max-w-3xl mx-auto px-4 py-6 space-y-6 {{ $commanderEnLigne ? 'pb-28' : 'pb-12' }}">
    @if($sections->isEmpty())
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-14 text-center">
            <p class="text-base font-semibold text-gray-700">La carte est en cours de préparation.</p>
            <p class="text-sm text-gray-500 mt-1">Revenez dans quelques instants.</p>
        </div>
    @else
        <nav class="no-print flex flex-wrap gap-2" aria-label="Sections de la carte">
            @foreach($sections as $section)
                <a href="#section-{{ $section->id }}"
                   class="px-3 py-1.5 rounded-full text-xs font-semibold border border-gray-200 bg-white text-gray-700 hover:border-gray-300 transition">
                    {{ $section->nom }}
                </a>
            @endforeach
        </nav>

        @foreach($sections as $section)
            <section id="section-{{ $section->id }}" class="space-y-3" aria-labelledby="titre-section-{{ $section->id }}">
                <h2 id="titre-section-{{ $section->id }}"
                    class="text-sm font-bold uppercase tracking-wider text-gray-500">
                    {{ $section->nom }}
                </h2>

                <div class="menu-impression divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white overflow-hidden">
                    @foreach($section->prestations as $plat)
                        <article class="flex items-start gap-4 px-4 py-4">
                            @if($plat->photo)
                                <img src="{{ \App\Services\ImageVariants::url($plat->photo, 'thumb') }}"
                                     @if($srcset = \App\Services\ImageVariants::srcset($plat->photo)) srcset="{{ $srcset }}" @endif
                                     sizes="64px"
                                     width="64" height="64"
                                     alt="{{ $plat->nom }}"
                                     class="w-16 h-16 rounded-xl object-cover flex-shrink-0 bg-gray-100"
                                     loading="lazy" decoding="async">
                            @endif
                            <div class="min-w-0 flex-1">
                                <h3 class="font-semibold text-gray-900 leading-snug">{{ $plat->nom }}</h3>
                                @if($plat->description)
                                    <p class="text-sm text-gray-500 mt-0.5">{{ $plat->description }}</p>
                                @endif
                                @if($plat->duree)
                                    <p class="text-xs text-gray-400 mt-1">{{ $plat->duree }} min de préparation</p>
                                @endif
                            </div>
                            <p class="font-bold text-gray-900 whitespace-nowrap flex-shrink-0">
                                {{ number_format($plat->prix, 0, ',', ' ') }} <span class="text-xs font-medium text-gray-500">F</span>
                            </p>
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif
</main>

@if($commanderEnLigne)
    <div class="no-print fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 backdrop-blur px-4 py-3"
         style="padding-bottom:calc(0.75rem + env(safe-area-inset-bottom,0px));">
        <div class="max-w-3xl mx-auto">
            <a href="{{ route('shop.index', $institut->slug) }}"
               class="boutique-btn flex items-center justify-center gap-2 w-full py-3 rounded-xl font-semibold text-sm shadow-lg transition hover:opacity-90">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                </svg>
                Commander en ligne
            </a>
        </div>
    </div>
@endif

</body>
</html>
