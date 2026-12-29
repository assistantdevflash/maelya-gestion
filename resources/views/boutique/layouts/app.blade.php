@php
    $ogUrl = $ogUrl ?? url()->current();
    $ogTitle = $ogTitle ?? ($institut->nom . ' - Boutique en ligne');
    $ogDescription = $ogDescription ?? 'Découvrez nos produits et commandez en ligne avec livraison à domicile';
    $ogImageBoutique = $ogImage ?? \App\Helpers\SeoHelper::imagePourInstitut($institut);
    $canonical = $canonical ?? $ogUrl;
    $robots = $robots ?? 'index, follow';
    $description = $description ?? $ogDescription;

    $paiementEnLigne = $paiementEnLigne ?? false;
    $zonesLivraison = is_array($institut->boutique_zones_livraison ?? null) ? $institut->boutique_zones_livraison : [];
    $aZonesLivraison = $aZonesLivraison ?? ($zonesLivraison !== []);
    $seuilLivraisonGratuite = (float) ($institut->boutique_seuil_livraison_gratuite ?? 0);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>@yield('title', $ogTitle)</title>

    <meta name="description" content="{{ $description }}">

    {{-- SEO : URL de référence et indexation. Les pages de recherche et de tri
         sont en noindex pour éviter le contenu dupliqué. --}}
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="robots" content="{{ $robots }}">

    {{-- Open Graph / Facebook --}}
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:url" content="{{ $ogUrl }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    <meta property="og:image" content="{{ $ogImageBoutique }}">
    @if(\App\Helpers\SeoHelper::estImageDefaut($ogImageBoutique))
    <meta property="og:image:width" content="{{ \App\Helpers\SeoHelper::LARGEUR_DEFAUT }}">
    <meta property="og:image:height" content="{{ \App\Helpers\SeoHelper::HAUTEUR_DEFAUT }}">
    @endif
    <meta property="og:site_name" content="{{ $institut->nom }}">
    <meta property="og:locale" content="fr_FR">

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:url" content="{{ $ogUrl }}">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $ogDescription }}">
    <meta name="twitter:image" content="{{ $ogImageBoutique }}">

    <meta property="og:image:alt" content="{{ $institut->nom }}">
    <meta name="theme-color" content="#6366f1">

    @include('partials.favicons')

    {{-- Alpine est bundlé LOCALEMENT (plus de dépendance à un CDN externe) --}}
    @vite(['resources/css/app.css', 'resources/js/public.js'])

    {{-- Couleurs de l'établissement --}}
    @include('boutique.partials.couleurs', ['institut' => $institut])

    {{-- Configuration du panier (lue par resources/js/boutique.js) --}}
    <script>
        window.boutiqueConfig = {
            institutId: @json((string) $institut->id),
            slug: @json($institut->slug),
            fraisLivraison: @json((float) ($institut->boutique_frais_livraison ?? 0)),
            aZonesLivraison: @json((bool) $aZonesLivraison),
            seuilLivraisonGratuite: @json($seuilLivraisonGratuite),
        };
    </script>

    @stack('styles')

    {{-- Meta Pixel --}}
    @if($institut->facebook_pixel_id)
    <script>
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', '{{ $institut->facebook_pixel_id }}');
    @if($institut->facebook_test_code)
    fbq('init', '{{ $institut->facebook_pixel_id }}', { external_id: 'test-{{ $institut->facebook_test_code }}' });
    @endif
    fbq('track', 'PageView');
    fetch('{{ route('fb.event.log', $institut->slug) }}',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({event:'PageView'})}).catch(()=>{});
    </script>
    <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id={{ $institut->facebook_pixel_id }}&ev=PageView&noscript=1"/></noscript>
    @endif

    @stack('head')
</head>
{{-- `x-data` sur <body> : Alpine 3.15 n'initialise que les arbres enracinés
     sur un élément `x-data`. Sans cela, l'en-tête et le tiroir du panier
     (partagés par toutes les pages) restaient inertes. --}}
<body class="@yield('body_class', 'antialiased boutique-soft dark:bg-slate-900 min-h-screen')" x-data="{}">
    @include('boutique.partials.header')

    @hasSection('sans_confiance')
    @else
        @include('boutique.partials.confiance')
    @endif

    @yield('content')

    @include('boutique.partials.footer')

    @hasSection('sans_panier')
    @else
        @include('boutique.partials.panier')
    @endif

    @stack('scripts')
    @include('partials.confirm-modal')
</body>
</html>
