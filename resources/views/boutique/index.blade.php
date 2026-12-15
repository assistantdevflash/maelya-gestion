@php
    $ogUrl = route('shop.index', $institut->slug);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $institut->nom }} - Boutique en ligne</title>
    @include('partials.favicons')

    {{-- SEO : la page d'accueil de la boutique est indexable et n'avait aucune
         meta description (seul Open Graph en portait une). --}}
    <meta name="description" content="{{ $ogDescription ?? 'Découvrez nos produits et commandez en ligne avec livraison à domicile' }}">

    {{-- Open Graph & Social --}}
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $ogUrl }}">
    <meta property="og:title" content="{{ $ogTitle ?? $institut->nom . ' - Boutique en ligne' }}">
    <meta property="og:description" content="{{ $ogDescription ?? 'Découvrez nos produits et commandez en ligne avec livraison à domicile' }}">
    @php
        $ogImageBoutique = $ogImage ?? \App\Helpers\SeoHelper::imagePourInstitut($institut);
    @endphp
    <meta property="og:image" content="{{ $ogImageBoutique }}">
    @if(\App\Helpers\SeoHelper::estImageDefaut($ogImageBoutique))
    <meta property="og:image:width" content="{{ \App\Helpers\SeoHelper::LARGEUR_DEFAUT }}">
    <meta property="og:image:height" content="{{ \App\Helpers\SeoHelper::HAUTEUR_DEFAUT }}">
    @endif
    <meta property="og:locale" content="fr_FR">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $ogImageBoutique }}">

    {{-- SEO : URL de référence (catégorie/pagination conservées, recherche et
         tri neutralisés) et indexation conditionnelle. --}}
    <link rel="canonical" href="{{ $canonical ?? $ogUrl }}">
    <meta name="robots" content="{{ $robots ?? 'index, follow' }}">

    {{-- Alpine est bundlé LOCALEMENT (plus de dépendance à unpkg/CDN) --}}
    @vite(['resources/css/app.css', 'resources/js/public.js'])

    {{-- Couleurs de l'établissement --}}
    @include('boutique.partials.couleurs', ['institut' => $institut])

    {{-- Meta Pixel --}}
    @if($institut->facebook_pixel_id)
    <script>
    !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
    fbq('init','{{ $institut->facebook_pixel_id }}');
    @if($institut->facebook_test_code)fbq('init','{{ $institut->facebook_pixel_id }}',{external_id:'test-{{ $institut->facebook_test_code }}'});@endif
    fbq('track','PageView');
    fetch('{{ route('fb.event.log', $institut->slug) }}',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({event:'PageView'})}).catch(()=>{});
    @if($recherche !== '')@php $qPixel = json_encode($recherche, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); @endphp
    fbq('track','Search',{search_string:{!! $qPixel !!}});fetch('{{ route('fb.event.log', $institut->slug) }}',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({event:'Search',data:{search_string:{!! $qPixel !!}}})}).catch(()=>{});@endif
    </script>
    <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id={{ $institut->facebook_pixel_id }}&ev=PageView&noscript=1"/></noscript>
    @endif
</head>
<body class="boutique-soft dark:bg-slate-900 min-h-screen"
      x-data="boutique()"
      :class="panierOpen ? 'overflow-hidden' : ''">
    {{-- Toast notification — `x-cloak` évite qu'il clignote au chargement --}}
    <div x-show="toast.show" x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed top-4 right-4 z-[60] max-w-sm">
        <div class="bg-emerald-500 text-white px-6 py-3 rounded-xl shadow-lg flex items-center gap-3">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            <p class="font-medium" x-text="toast.message"></p>
        </div>
    </div>

    {{-- Header sticky --}}
    <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 sticky top-0 z-40 shadow-sm">
        <div class="container mx-auto px-4 sm:px-6 lg:px-8 py-3">
            <div class="flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    {{-- `aUnLogo()` évite l'image cassée quand le fichier a été
                         supprimé du disque mais que la colonne est restée. --}}
                    @if($institut->aUnLogo())
                        <img src="{{ $institut->logo_url }}" alt="{{ $institut->nom }}" class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl object-cover flex-shrink-0">
                    @endif
                    <div class="min-w-0">
                        <h1 class="text-base sm:text-lg font-bold text-gray-900 dark:text-white truncate">{{ $institut->nom }}</h1>
                        <p class="text-xs text-gray-500 dark:text-slate-400">Boutique en ligne</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    {{-- Partage WhatsApp — icône seule sur mobile, le libellé
                         n'apparaissait qu'à partir de `sm`. --}}
                    <a href="https://wa.me/?text={{ urlencode('Découvrez la boutique de ' . $institut->nom . ' : ' . $ogUrl) }}"
                       target="_blank" rel="noopener"
                       aria-label="Partager la boutique sur WhatsApp"
                       class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-gray-600 hover:text-emerald-600 border border-gray-200 rounded-xl hover:border-emerald-200 transition-colors">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                        <span class="hidden sm:inline">Partager</span>
                    </a>
                    {{-- Bouton panier --}}
                    <button type="button" @click="panierOpen = true"
                            aria-label="Ouvrir mon panier"
                            class="boutique-btn relative inline-flex items-center gap-2 px-4 py-2.5 rounded-xl font-semibold shadow-lg hover:shadow-xl transition-all hover:scale-105 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                        <span class="hidden sm:inline">Panier</span>
                        <span x-show="totalArticles > 0" x-text="totalArticles" x-cloak
                              class="absolute -top-2 -right-2 min-w-[1.5rem] h-6 px-1.5 bg-red-500 text-white text-xs font-bold rounded-full flex items-center justify-center border-2 border-white dark:border-slate-900 shadow-lg"></span>
                    </button>
                </div>
            </div>
        </div>
    </header>

    {{-- Contenu principal --}}
    <main class="container mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">

        {{-- Section filtres + tri (tout est traité côté serveur : le lien
             reste partageable et la page est indexable) --}}
        <div class="mb-8 space-y-4">
            <form method="GET" action="{{ route('shop.index', $institut->slug) }}" class="flex flex-col sm:flex-row gap-3">
                <div class="relative flex-1">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="search" name="q" value="{{ $recherche }}"
                           aria-label="Rechercher un produit"
                           placeholder="Rechercher un produit…"
                           class="boutique-ring w-full pl-11 pr-4 py-3 bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-xl text-gray-900 dark:text-white placeholder-gray-400 focus:ring-2 focus:border-transparent transition-shadow shadow-sm">
                </div>

                @if($categorieActive)
                <input type="hidden" name="categorie" value="{{ $categorieActive }}">
                @endif

                <select name="tri" onchange="this.form.submit()"
                        class="boutique-ring py-3 px-4 bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-xl text-gray-700 dark:text-white focus:ring-2 shadow-sm">
                    <option value="reco" {{ $tri === 'reco' ? 'selected' : '' }}>Tri : Recommandés</option>
                    <option value="nom" {{ $tri === 'nom' ? 'selected' : '' }}>Nom : A → Z</option>
                    <option value="prix_asc" {{ $tri === 'prix_asc' ? 'selected' : '' }}>Prix : croissant</option>
                    <option value="prix_desc" {{ $tri === 'prix_desc' ? 'selected' : '' }}>Prix : décroissant</option>
                </select>

                <button type="submit" class="boutique-btn px-5 py-3 rounded-xl font-semibold shadow-sm">Rechercher</button>
            </form>

            @if($categories->isNotEmpty())
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('shop.index', array_filter(['slug' => $institut->slug, 'q' => $recherche ?: null, 'tri' => $tri])) }}"
                   class="px-4 py-2 rounded-lg text-sm font-medium border border-gray-200 dark:border-slate-600 transition-all {{ ! $categorieActive ? 'boutique-btn' : 'bg-white dark:bg-slate-800 text-gray-700 dark:text-slate-300 hover:bg-gray-100' }}">
                    Tous
                </a>
                @foreach($categories as $cat)
                <a href="{{ route('shop.index', array_filter(['slug' => $institut->slug, 'categorie' => $cat->id, 'q' => $recherche ?: null, 'tri' => $tri])) }}"
                   class="px-4 py-2 rounded-lg text-sm font-medium border border-gray-200 dark:border-slate-600 transition-all {{ (string) $categorieActive === (string) $cat->id ? 'boutique-btn' : 'bg-white dark:bg-slate-800 text-gray-700 dark:text-slate-300 hover:bg-gray-100' }}">
                    {{ $cat->nom }}
                    <span class="text-xs opacity-70">({{ $compteurs[$cat->id] ?? 0 }})</span>
                </a>
                @endforeach
            </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-gray-500 dark:text-slate-400">
                    {{ \App\Helpers\TexteHelper::pluriel($produits->total(), 'produit', 'produits') }}
                    @if($recherche !== '')
                        pour « <span class="font-semibold text-gray-700 dark:text-slate-200">{{ $recherche }}</span> »
                    @endif
                </p>

                @if($recherche !== '' || $categorieActive)
                <a href="{{ route('shop.index', $institut->slug) }}" class="text-sm font-semibold text-gray-500 hover:text-gray-700 underline">
                    Réinitialiser les filtres
                </a>
                @endif
            </div>
        </div>

        {{-- Carte du restaurant (§3.11) : plats publiés, groupés par section.
             Rendue côté serveur pour rester lisible sans JavaScript ; Alpine ne
             sert qu'au panier. --}}
        @if(($platsParSection ?? collect())->isNotEmpty())
            <section class="mb-10 space-y-5" aria-label="Notre carte">
                <div>
                    <h2 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white">Notre carte</h2>
                    <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Nos plats, livrés à domicile.</p>
                </div>

                @foreach($platsParSection as $sectionCarte => $platsDeLaSection)
                    <div class="space-y-3">
                        <h3 class="text-sm font-semibold uppercase tracking-wider text-gray-500 dark:text-slate-400">{{ $sectionCarte }}</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
                            @foreach($platsDeLaSection as $plat)
                                <div class="bg-white dark:bg-slate-800 rounded-2xl overflow-hidden border border-gray-200 dark:border-slate-700 hover:shadow-xl transition-all duration-300 hover:-translate-y-1 flex flex-col">
                                    {{-- Visuel du plat : fichier téléversé ou adresse distante
                                         (Prestation::urlImage). Sans photo, un pictogramme
                                         de remplacement évite une carte vide. --}}
                                    <div class="relative aspect-[16/10] bg-gray-100 dark:bg-slate-900 overflow-hidden">
                                        @if($plat->photo)
                                            <img src="{{ \App\Services\ImageVariants::url($plat->photo, 'thumb') }}"
                                                 @if($srcset = \App\Services\ImageVariants::srcset($plat->photo)) srcset="{{ $srcset }}" @endif
                                                 sizes="(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw"
                                                 width="400" height="250"
                                                 alt="{{ $plat->nom }}" class="w-full h-full object-cover" loading="lazy" decoding="async">
                                        @else
                                            <div class="w-full h-full flex items-center justify-center">
                                                <svg class="w-12 h-12 text-gray-300 dark:text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 3h16v8a8 8 0 01-16 0V3zm8 16v2m-4 0h8"/></svg>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="p-4 flex items-start gap-3 flex-1">
                                        <div class="min-w-0 flex-1">
                                            <h4 class="font-semibold text-gray-900 dark:text-white text-sm sm:text-base">{{ $plat->nom }}</h4>
                                            @if($plat->description)
                                                <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5 line-clamp-3">{{ $plat->description }}</p>
                                            @endif
                                            <p class="mt-2 text-base sm:text-lg font-bold boutique-accent">
                                                {{ number_format($plat->prixBoutique(), 0, ',', ' ') }} <span class="text-sm font-normal">F</span>
                                            </p>
                                        </div>
                                        <button type="button" @click="ajouterAuPanier('{{ $plat->id }}')"
                                                aria-label="Ajouter {{ $plat->nom }} au panier"
                                                class="boutique-btn inline-flex items-center gap-1 px-3 py-2 rounded-xl font-medium text-sm shadow-md hover:shadow-lg transition-all hover:scale-105 shrink-0">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                                            <span class="hidden sm:inline">Ajouter</span>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        {{-- Grille produits — RENDUE CÔTÉ SERVEUR.
             Les produits sont donc toujours visibles, même si le JavaScript
             (Alpine) ne se charge pas ou échoue. Alpine ne sert plus qu'au
             panier. --}}
        <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            @forelse($produits as $p)
                @php
                    $prix  = $p->prix_promo ?: $p->prix_vente;
                    $photo = $p->imagePrincipale?->chemin ?? $p->photo;
                    $lien  = route('shop.produit', ['slug' => $institut->slug, 'id' => $p->id]);
                @endphp
                <div class="bg-white dark:bg-slate-800 rounded-2xl overflow-hidden border border-gray-200 dark:border-slate-700 hover:shadow-xl transition-all duration-300 hover:-translate-y-1 flex flex-col">

                    {{-- Image produit --}}
                    <a href="{{ $lien }}" class="relative block aspect-square bg-gray-100 dark:bg-slate-900 overflow-hidden">
                        @if($photo)
                            <img src="{{ \App\Services\ImageVariants::url($photo, 'thumb') }}"
                                 @if($srcset = \App\Services\ImageVariants::srcset($photo)) srcset="{{ $srcset }}" @endif
                                 sizes="(max-width: 640px) 50vw, 25vw"
                                 width="400" height="400"
                                 alt="{{ $p->nom }}" class="w-full h-full object-cover" loading="lazy" decoding="async">
                        @else
                            <div class="w-full h-full flex items-center justify-center">
                                <svg class="w-16 h-16 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </div>
                        @endif
                        @if($p->featured)
                            {{-- Badge vedette --}}
                            <div class="absolute top-2 left-2 bg-amber-400 text-amber-900 text-[10px] font-bold px-2 py-0.5 rounded-full">★ Vedette</div>
                        @endif
                        @if(($p->stock ?? 0) > 0 && $p->stock <= 5)
                            {{-- Badge stock faible --}}
                            <div class="absolute top-2 right-2 bg-orange-500 text-white text-xs font-bold px-2 py-1 rounded-lg">
                                Plus que {{ $p->stock }}
                            </div>
                        @endif
                    </a>

                    {{-- Infos produit --}}
                    <div class="p-3 sm:p-4 flex flex-col flex-1 gap-2">
                        <div>
                            <a href="{{ $lien }}">
                                <h3 class="font-semibold text-gray-900 dark:text-white text-sm sm:text-base line-clamp-2 boutique-accent-hover transition-colors">{{ $p->nom }}</h3>
                            </a>
                            @if($p->categorie)
                                <p class="text-xs text-gray-400 mt-0.5">{{ $p->categorie->nom }}</p>
                            @endif
                        </div>
                        @if($p->description_courte)
                            <p class="text-xs text-gray-500 line-clamp-2">{{ $p->description_courte }}</p>
                        @endif
                        <div class="mt-auto flex items-center justify-between gap-2">
                            <div>
                                @if($p->prix_promo)
                                    <p class="text-xs text-gray-400 dark:text-gray-500 line-through">
                                        {{ number_format($p->prix_vente, 0, ',', ' ') }} F
                                    </p>
                                @endif
                                <p class="text-base sm:text-lg font-bold {{ $p->prix_promo ? 'text-red-500 dark:text-red-400' : 'boutique-accent' }}">
                                    {{ number_format($prix, 0, ',', ' ') }} <span class="text-sm font-normal">F</span>
                                </p>
                            </div>
                            <button type="button" @click="ajouterAuPanier('{{ $p->id }}')"
                                aria-label="Ajouter {{ $p->nom }} au panier"
                                class="boutique-btn inline-flex items-center gap-1 px-3 py-2 rounded-xl font-medium text-sm shadow-md hover:shadow-lg transition-all hover:scale-105">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                                <span class="hidden sm:inline">Ajouter</span>
                            </button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-full text-center py-16">
                    <div class="w-20 h-20 bg-gray-100 dark:bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-4">
                        @if($recherche !== '' || $categorieActive)
                        <svg class="w-10 h-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        @else
                        <svg class="w-10 h-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/></svg>
                        @endif
                    </div>

                    @if($recherche !== '' || $categorieActive)
                        <p class="text-gray-600 dark:text-slate-300 text-lg font-medium">Aucun produit ne correspond à votre recherche</p>
                        <p class="text-sm text-gray-400 mt-1">
                            @if($recherche !== '')Essayez avec un autre mot-clé.@else Cette catégorie est momentanément vide.@endif
                        </p>
                        <a href="{{ route('shop.index', $institut->slug) }}" class="inline-block mt-4 boutique-accent font-semibold underline">Voir tous les produits</a>
                    @else
                        <p class="text-gray-500 text-lg">Boutique en cours de mise en ligne</p>
                        <p class="text-sm text-gray-400 mt-1">Les produits seront bientôt disponibles.</p>
                    @endif
                </div>
            @endforelse
        </div>

        {{-- Pagination --}}
        @if($produits->hasPages())
        <div class="mt-8">
            {{ $produits->links() }}
        </div>
        @endif

        {{-- Info livraison --}}
        <div class="mt-10 grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="flex items-center gap-3 p-4 bg-white dark:bg-slate-800 rounded-xl border border-gray-100 dark:border-slate-700">
                <svg class="w-8 h-8 text-primary-500 boutique-accent flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8l1 12a2 2 0 002 2h8a2 2 0 002-2L19 8M10 12v4M14 12v4"/></svg>
                <div>
                    <p class="font-semibold text-gray-900 dark:text-white text-sm">Livraison à domicile</p>
                    <p class="text-xs text-gray-500 dark:text-slate-400">{{ $institut->boutique_delai_livraison ?: '2-5 jours ouvrables' }}</p>
                </div>
            </div>
            <div class="flex items-center gap-3 p-4 bg-white dark:bg-slate-800 rounded-xl border border-gray-100 dark:border-slate-700">
                <svg class="w-8 h-8 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                <div>
                    {{-- La boutique accepte aussi le paiement en ligne quand la
                         passerelle est configurée : ne plus annoncer « cash »
                         comme seul moyen. --}}
                    @if($paiementEnLigne ?? false)
                    <p class="font-semibold text-gray-900 dark:text-white text-sm">Paiement à la livraison ou en ligne</p>
                    <p class="text-xs text-gray-500 dark:text-slate-400">Cash à la réception, Wave/Orange Money ou carte</p>
                    @else
                    <p class="font-semibold text-gray-900 dark:text-white text-sm">Paiement à la livraison</p>
                    <p class="text-xs text-gray-500 dark:text-slate-400">Payez en cash à la réception</p>
                    @endif
                </div>
            </div>
            <div class="flex items-center gap-3 p-4 bg-white dark:bg-slate-800 rounded-xl border border-gray-100 dark:border-slate-700">
                <svg class="w-8 h-8 text-amber-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <div>
                    <p class="font-semibold text-gray-900 dark:text-white text-sm">Suivi en temps réel</p>
                    <p class="text-xs text-gray-500 dark:text-slate-400">Suivez votre commande en ligne</p>
                </div>
            </div>
        </div>
    </main>

    {{-- Footer --}}
    <footer class="mt-8 py-6 border-t border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800">
        <div class="container mx-auto px-4 text-center">
            <p class="text-sm text-gray-500 dark:text-slate-400">{{ $institut->nom }} &mdash; Boutique en ligne</p>
            <p class="text-xs text-gray-400 dark:text-slate-500 mt-2">
                <a href="{{ route('shop.commandes.form', $institut->slug) }}"
                   class="underline hover:text-gray-600 dark:hover:text-slate-300">Retrouver mes commandes</a>
                <span class="mx-2">·</span>
                Propulsé par Maëlya Gestion
            </p>
        </div>
    </footer>

    {{-- Modal Panier — `x-cloak` : sans lui, l'overlay s'affichait le temps que
         Alpine démarre, sur chaque visite. --}}
    <div x-show="panierOpen" x-cloak
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4"
         role="dialog" aria-modal="true" aria-label="Mon panier"
         @keydown.escape.window="panierOpen = false"
         @click="panierOpen = false">
        <div @click.stop x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-md max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-slate-700">
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">Mon panier</h2>
                <button type="button" @click="panierOpen = false" aria-label="Fermer le panier"
                        class="p-2 text-gray-400 hover:text-gray-600 rounded-lg hover:bg-gray-100 dark:hover:bg-slate-700 transition-colors">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-5 space-y-4">
                <template x-if="panier.length === 0">
                    <div class="text-center py-12">
                        <div class="w-16 h-16 bg-gray-100 dark:bg-slate-900 rounded-full flex items-center justify-center mx-auto mb-4">
                            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                        </div>
                        <p class="text-gray-500 dark:text-slate-400">Votre panier est vide</p>
                    </div>
                </template>
                <template x-for="(item, index) in panier" :key="index">
                    <div class="flex gap-4 p-3 bg-gray-50 dark:bg-slate-900 rounded-xl border border-gray-200 dark:border-slate-700">
                        <div class="flex-1 min-w-0">
                            <p class="font-medium text-gray-900 dark:text-white truncate text-sm" x-text="item.nom"></p>
                            <p class="text-sm text-gray-500 mt-0.5" x-text="new Intl.NumberFormat('fr-FR').format(item.prix) + ' F'"></p>
                        </div>
                        <div class="flex items-center gap-2 flex-shrink-0">
                            <button type="button" @click="diminuerQuantite(index)" aria-label="Diminuer la quantité"
                                    class="w-7 h-7 rounded-lg bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 text-gray-700 flex items-center justify-center font-bold transition-colors hover:bg-gray-100">-</button>
                            <span class="w-8 text-center font-bold text-gray-900 dark:text-white text-sm" x-text="item.quantite"></span>
                            {{-- `stockMax()` : un produit legacy sans stock (null) est illimité.
                                 Sans cela, `quantite >= null` désactivait le « + » dès la
                                 première unité. --}}
                            <button type="button" @click="augmenterQuantite(index)"
                                    aria-label="Augmenter la quantité"
                                    :disabled="item.quantite >= stockMax(item)"
                                    :class="item.quantite >= stockMax(item) ? 'opacity-40 cursor-not-allowed' : 'hover:bg-gray-100'"
                                    class="w-7 h-7 rounded-lg bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 text-gray-700 flex items-center justify-center font-bold transition-colors">+</button>
                        </div>
                        <button type="button" @click="retirerDuPanier(index)" aria-label="Retirer du panier"
                                class="flex-shrink-0 text-red-400 hover:text-red-600 p-1.5 rounded-lg hover:bg-red-50 transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </div>
                </template>
            </div>
            <div x-show="panier.length > 0" class="p-5 border-t border-gray-200 dark:border-slate-700 space-y-4">
                <div class="space-y-2">
                    <div class="flex justify-between text-sm text-gray-600 dark:text-slate-400">
                        <span>Sous-total</span>
                        <span x-text="new Intl.NumberFormat('fr-FR').format(sousTotal) + ' F'"></span>
                    </div>
                    <div class="flex justify-between text-sm text-gray-600 dark:text-slate-400">
                        <span>
                            Livraison
                            @if($aZonesLivraison ?? false)
                            <span class="block text-[11px] text-gray-400 dark:text-slate-500">selon votre zone (calculé à la commande)</span>
                            @endif
                        </span>
                        <span>
                            @if((float) ($institut->boutique_frais_livraison ?? 0) > 0)
                                {{ number_format((float) $institut->boutique_frais_livraison, 0, ',', ' ') }} F
                            @else
                                Gratuite
                            @endif
                        </span>
                    </div>
                    <div class="flex justify-between text-lg font-bold text-gray-900 dark:text-white pt-2 border-t border-gray-200 dark:border-slate-700">
                        <span>Total estimé</span>
                        <span x-text="new Intl.NumberFormat('fr-FR').format(total) + ' F'"></span>
                    </div>
                </div>
                <a href="{{ route('shop.commander.form', $institut->slug) }}" class="boutique-btn w-full py-3 rounded-xl font-bold shadow-lg hover:shadow-xl transition-all text-center block">
                    Commander maintenant
                </a>
            </div>
        </div>
    </div>

    {{-- Données structurées : identité de l'établissement pour Google --}}
    <script type="application/ld+json">
    {!! json_encode(array_filter([
        '@context'   => 'https://schema.org',
        '@type'      => 'Store',
        'name'       => $institut->nom,
        'url'        => route('shop.index', $institut->slug),
        'image'      => $institut->logo ? asset('storage/' . $institut->logo) : null,
        'telephone'  => $institut->telephone ?: null,
        'priceRange' => 'XOF',
        'address'    => array_filter([
            '@type'           => 'PostalAddress',
            'streetAddress'   => $institut->adresse ?: null,
            'addressLocality' => $institut->ville ?: null,
            'addressCountry'  => 'CI',
        ]),
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>

    {{-- Bouton Commander — redirige vers la page checkout --}}
    <div x-show="panier.length > 0 && !panierOpen" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-3"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="fixed right-4 sm:right-6 z-40"
         style="bottom: calc(1rem + env(safe-area-inset-bottom));">
        <a href="{{ route('shop.commander.form', $institut->slug) }}"
           class="boutique-btn flex items-center gap-2 sm:gap-3 px-4 sm:px-6 py-3 sm:py-4 rounded-2xl font-bold shadow-xl hover:shadow-2xl transition-all">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z"/></svg>
            <span class="hidden sm:inline">Commander</span>
            {{-- Même total que le récapitulatif du panier : deux montants
                 différents sur la même page prêtaient à confusion. --}}
            <span class="bg-white/20 px-2.5 py-1 rounded-full text-sm whitespace-nowrap"
                  x-text="new Intl.NumberFormat('fr-FR').format(total) + ' F'"></span>
        </a>
    </div>


    <script>
        function boutique() {
            return {
                panierOpen: false,
                panier: [],
                fraisLivraison: {{ $institut->boutique_frais_livraison ?? 0 }},
                toast: { show: false, message: '' },
                // Seule la page affichée est transmise : le panier n'a besoin
                // que des articles visibles (produits + plats de la carte).
                produits: @json(($produitsJson ?? collect())->concat($platsJson ?? collect())),

                init() {
                    this.panier = this.lirePanier();
                    this.panier = this.panier.filter(item => item.prix && item.prix > 0);
                    this.resynchroniserPanier();
                    this.sauvegarderPanier();

                    // Retour depuis une fiche produit : on ouvre le panier et on
                    // retire uniquement `panier` de l'URL — l'ancien
                    // `location.pathname` effaçait aussi la recherche et le tri.
                    const params = new URLSearchParams(location.search);
                    if (params.get('panier') === '1') {
                        this.panierOpen = true;
                        params.delete('panier');
                        const reste = params.toString();
                        history.replaceState(null, '', location.pathname + (reste ? '?' + reste : '') + location.hash);
                    }
                },

                /**
                 * Quantité maximale commandable.
                 *
                 * Un produit legacy sans stock (null) est illimité : comparer
                 * directement à `item.stock` rendait `quantite >= null` vrai et
                 * bloquait le panier dès la première unité.
                 */
                stockMax(item) {
                    return (item.stock === null || item.stock === undefined) ? Infinity : item.stock;
                },

                /**
                 * Le panier vit dans le navigateur : prix et stock peuvent avoir
                 * changé depuis la dernière visite. On les rafraîchit pour les
                 * articles présents sur la page (le serveur revalide de toute
                 * façon au moment de la commande).
                 */
                resynchroniserPanier() {
                    this.panier = this.panier.map(item => {
                        const produit = this.produits.find(p => String(p.id) === String(item.id));
                        if (!produit) return item;

                        const fusion = {
                            ...item,
                            type: produit.type || item.type || 'produit',
                            nom: produit.nom,
                            prix: produit.prix,
                            stock: produit.stock,
                        };
                        const max = this.stockMax(fusion);
                        if (max !== Infinity) {
                            fusion.quantite = Math.min(fusion.quantite, max);
                        }
                        return fusion;
                    }).filter(item => item.quantite > 0);
                },

                get totalArticles() {
                    return this.panier.reduce((sum, item) => sum + item.quantite, 0);
                },

                get sousTotal() {
                    return this.panier.reduce((sum, item) => sum + (item.prix * item.quantite), 0);
                },

                get total() {
                    return this.sousTotal + this.fraisLivraison;
                },

                ajouterAuPanier(id) {
                    const produit = this.produits.find(p => String(p.id) === String(id));
                    if (!produit) return;

                    const index = this.panier.findIndex(item => String(item.id) === String(id));
                    if (index >= 0) {
                        // Le stock stocké date d'une visite précédente : on
                        // reprend celui de la page avant de comparer.
                        this.panier[index].stock = produit.stock;
                        this.panier[index].prix = produit.prix;
                        this.panier[index].nom  = produit.nom;

                        if (this.panier[index].quantite < this.stockMax(produit)) {
                            this.panier[index].quantite++;
                        } else {
                            this.showToast(`Stock insuffisant (max : ${produit.stock})`);
                            return;
                        }
                    } else {
                        this.panier.push({ ...produit, quantite: 1 });
                    }
                    this.sauvegarderPanier();
                    this.showToast(`${produit.nom} ajouté au panier`);
                },

                augmenterQuantite(index) {
                    const item = this.panier[index];
                    if (item.quantite < this.stockMax(item)) {
                        item.quantite++;
                        this.sauvegarderPanier();
                    }
                },

                diminuerQuantite(index) {
                    if (this.panier[index].quantite > 1) {
                        this.panier[index].quantite--;
                        this.sauvegarderPanier();
                    } else {
                        this.retirerDuPanier(index);
                    }
                },

                retirerDuPanier(index) {
                    this.panier.splice(index, 1);
                    this.sauvegarderPanier();
                },

                /**
                 * Lecture tolérante du panier : un `localStorage` corrompu ou
                 * indisponible (navigation privée, quota) faisait échouer
                 * l'initialisation d'Alpine et donc toute la page.
                 */
                lirePanier() {
                    try {
                        const brut = JSON.parse(localStorage.getItem('panier_{{ $institut->id }}') || '[]');
                        return Array.isArray(brut) ? brut : [];
                    } catch (e) {
                        return [];
                    }
                },

                sauvegarderPanier() {
                    try {
                        localStorage.setItem('panier_{{ $institut->id }}', JSON.stringify(this.panier));
                    } catch (e) {
                        // Stockage plein ou refusé : le panier reste utilisable
                        // le temps de la visite.
                    }
                },

                showToast(message) {
                    this.toast.message = message;
                    this.toast.show = true;
                    setTimeout(() => { this.toast.show = false; }, 3000);
                },
            }
        }
    </script>
</body>
</html>
