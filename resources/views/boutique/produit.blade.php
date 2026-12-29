@extends('boutique.layouts.app')

@php
    $ogUrl = url('/shop/' . $institut->slug . '/produit/' . ($produit->slug ?: $produit->id));
    $canonical = $ogUrl;
    $robots = 'index, follow';
@endphp

@section('title', $produit->nom . ' — ' . $institut->nom)
@section('og_type', 'product')

@push('head')
    @if($institut->facebook_pixel_id)
    <script>
        fbq('track', 'ViewContent', { content_name: @json($produit->nom), content_ids: ['{{ $produit->id }}'], content_type: 'product', value: {{ $produit->prix_promo ?: $produit->prix_vente }}, currency: 'XOF' });
        fetch('{{ route('fb.event.log', $institut->slug) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ event: 'ViewContent', data: { content_name: @json($produit->nom), content_ids: ['{{ $produit->id }}'], value: {{ $produit->prix_promo ?: $produit->prix_vente }} } }) }).catch(() => {});
    </script>
    @endif
@endpush

@section('content')
<div x-data="ficheProduit()">

    {{-- Lightbox galerie --}}
    <div x-show="lightboxOpen" x-cloak
         @keydown="onLightboxKeydown"
         tabindex="0"
         x-init="$watch('lightboxOpen', v => { if (v) { $nextTick(() => $el.focus()); } })"
         class="fixed inset-0 z-[100] flex items-center justify-center bg-black/90 backdrop-blur-sm p-4"
         @click.self="closeLightbox()"
         @keydown.escape.window="closeLightbox()">
        <div class="relative w-full max-w-3xl">
            {{-- Fermer --}}
            <button type="button" @click="closeLightbox()"
                    aria-label="Fermer la galerie"
                    class="absolute -top-12 right-0 z-10 w-11 h-11 rounded-full bg-black/60 hover:bg-black/80 text-white ring-1 ring-white/25 flex items-center justify-center transition-colors">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>

            {{-- Image + navigation --}}
            <div class="relative bg-white dark:bg-slate-800 rounded-2xl overflow-hidden">
                <template x-if="lightboxImage">
                    <img :src="urlImage(lightboxImage)" :alt="'{{ $produit->nom }}'" class="w-full max-h-[70vh] object-contain">
                </template>

                {{-- ⚠️ `x-if` n'accepte qu'UN SEUL élément racine : avec deux
                     <div> frères, Alpine ne rendait que la flèche de gauche.
                     Les deux boutons sont donc regroupés dans un conteneur. --}}
                <template x-if="gallery.length > 1">
                    <div class="pointer-events-none">
                        <button type="button" @click.stop="prevImage()"
                                aria-label="Image précédente"
                                class="pointer-events-auto absolute left-2 sm:left-3 top-1/2 -translate-y-1/2 w-12 h-12 rounded-full bg-white text-gray-900 shadow-2xl ring-1 ring-black/10 hover:bg-gray-100 hover:scale-105 active:scale-95 flex items-center justify-center transition">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
                        </button>

                        <button type="button" @click.stop="nextImage()"
                                aria-label="Image suivante"
                                class="pointer-events-auto absolute right-2 sm:right-3 top-1/2 -translate-y-1/2 w-12 h-12 rounded-full bg-white text-gray-900 shadow-2xl ring-1 ring-black/10 hover:bg-gray-100 hover:scale-105 active:scale-95 flex items-center justify-center transition">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    </div>
                </template>
            </div>

            {{-- Miniatures + compteur --}}
            <div class="mt-4">
                <p class="text-center text-white/70 text-sm mb-3">
                    <span x-text="lightboxIndex + 1"></span> / <span x-text="gallery.length"></span>
                </p>
                <div class="flex justify-center gap-2 overflow-x-auto pb-1" x-show="gallery.length > 1">
                    <template x-for="(img, i) in gallery" :key="i">
                        <button @click="lightboxIndex = i"
                                :class="lightboxIndex === i ? 'ring-2 ring-white opacity-100' : 'opacity-60 hover:opacity-100'"
                                class="w-16 h-16 rounded-lg overflow-hidden flex-shrink-0 transition-all">
                            <img :src="urlImage(img)" alt="" class="w-full h-full object-cover">
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <main class="container mx-auto px-4 sm:px-6 lg:px-8 py-8">

        {{-- Breadcrumb --}}
        <nav class="flex items-center gap-2 text-sm text-gray-500 mb-6">
            <a href="{{ route('shop.index', $institut->slug) }}" class="boutique-accent-hover transition-colors">Boutique</a>
            @if($produit->categorie)
            <span>/</span>
            <a href="{{ route('shop.index', $institut->slug) }}" class="boutique-accent-hover transition-colors">{{ $produit->categorie->nom }}</a>
            @endif
            <span>/</span>
            <span class="text-gray-900 dark:text-white font-medium">{{ $produit->nom }}</span>
        </nav>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-12">

{{-- Images --}}
        @php
            // Galerie : photo principale (colonne photo) en premier, puis images de la table (sans doublons)
            $galleryChemins = collect();
            if ($produit->photo) $galleryChemins->push($produit->photo);
            foreach ($produit->images as $img) {
                if ($img->chemin !== $produit->photo) $galleryChemins->push($img->chemin);
            }
            $galleryChemins = $galleryChemins->unique()->values();

            // Variantes 400/800 px : la fiche produit ne télécharge plus une
            // photo de 3 Mo pour un affichage de 600 px de large.
            $galerieVariantes = $galleryChemins->mapWithKeys(fn ($chemin) => [
                $chemin => [
                    'medium' => \App\Services\ImageVariants::url($chemin, 'medium'),
                    'thumb'  => \App\Services\ImageVariants::url($chemin, 'thumb'),
                    'srcset' => \App\Services\ImageVariants::srcset($chemin),
                ],
            ]);
        @endphp
        <div x-data="{ activeImg: '{{ $galleryChemins->first() }}' }">
            {{-- Image principale --}}
            <div class="aspect-square bg-white dark:bg-slate-800 rounded-2xl overflow-hidden border border-gray-200 dark:border-slate-700 shadow-sm cursor-zoom-in"
                 @click="openLightbox(0)">
                @if($galleryChemins->isNotEmpty())
                    <img :src="variantes[activeImg]?.medium || urlImage(activeImg)"
                         :srcset="variantes[activeImg]?.srcset || null"
                         sizes="(max-width: 1024px) 100vw, 50vw"
                         width="800" height="800"
                         alt="{{ $produit->nom }}" class="w-full h-full object-cover" fetchpriority="high">
                @else
                    <div class="w-full h-full flex items-center justify-center">
                        <svg class="w-24 h-24 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                @endif
                <div class="absolute bottom-3 right-3 w-9 h-9 bg-white/90 dark:bg-slate-900/90 rounded-full flex items-center justify-center shadow">
                    <svg class="w-5 h-5 text-gray-600 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v6m3-3H7"/></svg>
                </div>
            </div>
            {{-- Miniatures (si plusieurs images) --}}
            @if($galleryChemins->count() > 1)
            <div class="flex gap-2 mt-3 overflow-x-auto pb-1">
                @foreach($galleryChemins as $cheminImg)
                <button @click="activeImg = '{{ $cheminImg }}'; openLightbox({{ $loop->index }})"
                        :class="activeImg === '{{ $cheminImg }}' ? 'boutique-ring-active' : 'hover:opacity-80'"
                        class="w-16 h-16 rounded-xl overflow-hidden flex-shrink-0 transition-all">
                    <img src="{{ \App\Services\ImageVariants::url($cheminImg, 'thumb') }}"
                         alt="" width="400" height="400" loading="lazy"
                         class="w-full h-full object-cover">
                </button>
                @endforeach
            </div>
                @endif
            </div>

            {{-- Infos --}}
            <div class="space-y-5">
                {{-- Badge vedette + catégorie --}}
                <div class="flex items-center gap-2 flex-wrap">
                    @if($produit->featured)
                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 text-xs font-bold rounded-full">⭐ Produit vedette</span>
                    @endif
                    @if($produit->categorie)
                    <span class="px-3 py-1 bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-slate-300 text-xs font-medium rounded-full">{{ $produit->categorie->nom }}</span>
                    @endif
                </div>

                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white leading-tight">{{ $produit->nom }}</h1>
                        @if($produit->reference)
                        <p class="text-sm text-gray-400 mt-1">Réf : {{ $produit->reference }}</p>
                        @endif
                    </div>
                    <button type="button" @click="$store.favoris.basculer('{{ $produit->id }}')"
                            :aria-pressed="$store.favoris.a('{{ $produit->id }}') ? 'true' : 'false'"
                            :aria-label="$store.favoris.a('{{ $produit->id }}') ? 'Retirer des favoris' : 'Ajouter aux favoris'"
                            class="flex-shrink-0 w-10 h-10 rounded-full border border-gray-200 dark:border-slate-600 flex items-center justify-center transition-colors hover:bg-gray-50">
                        <svg class="w-5 h-5" :class="$store.favoris.a('{{ $produit->id }}') ? 'text-red-500' : 'text-gray-400'"
                             :fill="$store.favoris.a('{{ $produit->id }}') ? 'currentColor' : 'none'"
                             stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                        </svg>
                    </button>
                </div>

                <div class="flex items-baseline gap-3">
                    @if($produit->prix_promo)
                    <span class="text-lg text-gray-400 dark:text-gray-500 line-through">
                        {{ number_format($produit->prix_vente, 0, ',', ' ') }} FCFA
                    </span>
                    <span class="text-3xl font-bold text-red-500 dark:text-red-400">
                        {{ number_format($produit->prix_promo, 0, ',', ' ') }} <span class="text-xl font-normal">FCFA</span>
                    </span>
                    @php
                        $remisePct = $produit->prix_vente > 0
                            ? (int) round((1 - $produit->prix_promo / $produit->prix_vente) * 100)
                            : 0;
                    @endphp
                    @if($remisePct > 0)
                    <span class="px-2 py-1 bg-red-500 text-white text-xs font-bold rounded-full">-{{ $remisePct }} %</span>
                    @endif
                    @else
                    <span class="text-3xl font-bold boutique-accent">
                        {{ number_format($produit->prix_vente, 0, ',', ' ') }} <span class="text-xl font-normal">FCFA</span>
                    </span>
                    @endif
                </div>

                {{-- Indicateur stock --}}
                @if($produit->stock <= 5)
                <div class="flex items-center gap-2 text-orange-600 dark:text-orange-400 text-sm font-medium">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    Plus que {{ $produit->stock }} en stock !
                </div>
                @elseif($produit->stock > 0)
                <div class="flex items-center gap-2 text-emerald-600 dark:text-emerald-400 text-sm font-medium">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    En stock ({{ $produit->stock }} {{ $produit->unite }})
                </div>
                @else
                <div class="flex items-center gap-2 text-red-600 text-sm font-medium">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    Rupture de stock
                </div>
                @endif

                {{-- Description --}}
                @if($produit->description)
                <div class="contenu-riche text-gray-600 dark:text-slate-300">
                    {!! \App\Support\HtmlRiche::rendre($produit->description) !!}
                </div>
                @endif

                {{-- Sélecteur quantité + ajout panier --}}
                @if($produit->stock > 0)
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">Quantité</label>
                        <div class="flex items-center gap-3">
                            <button @click="if(quantite > 1) quantite--"
                                    class="w-10 h-10 rounded-xl border border-gray-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-gray-700 dark:text-white flex items-center justify-center text-xl font-bold hover:bg-gray-100 transition-colors">−</button>
                            <span class="w-12 text-center text-lg font-bold text-gray-900 dark:text-white" x-text="quantite"></span>
                            <button @click="if(quantite < {{ $produit->stock }}) quantite++"
                                    :disabled="quantite >= {{ $produit->stock }}"
                                    :class="quantite >= {{ $produit->stock }} ? 'opacity-40 cursor-not-allowed' : 'hover:bg-gray-100'"
                                    class="w-10 h-10 rounded-xl border border-gray-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-gray-700 dark:text-white flex items-center justify-center text-xl font-bold transition-colors">+</button>
                            <span class="text-sm text-gray-400">/ {{ $produit->stock }} disponibles</span>
                        </div>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-3">
                        <button @click="ajouterEtRetourner()"
                                class="boutique-btn flex-1 py-4 rounded-xl font-bold text-lg shadow-lg hover:shadow-xl transition-all flex items-center justify-center gap-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            Ajouter au panier
                        </button>

                        <button @click="acheterMaintenant()"
                                class="flex-1 py-4 rounded-xl font-bold text-lg shadow-lg hover:shadow-xl transition-all flex items-center justify-center gap-3 text-white"
                                style="background: linear-gradient(135deg, var(--couleur-primaire), var(--couleur-secondaire));">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            Acheter maintenant
                        </button>
                    </div>

                    {{-- Réassurance : les mêmes informations que la boutique,
                         au moment où le client décide d'acheter. --}}
                    <ul class="space-y-2 text-sm text-gray-600 dark:text-slate-300 border-t border-gray-200 dark:border-slate-700 pt-4">
                        <li class="flex items-start gap-2">
                            <svg class="w-4 h-4 mt-0.5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8l1 12a2 2 0 002 2h8a2 2 0 002-2L19 8"/></svg>
                            <span>
                                Livraison : {{ $institut->boutique_delai_livraison ?: '2-5 jours ouvrables' }}
                                @if(filled($institut->adresse) || filled($institut->ville))
                                <span class="block text-xs text-gray-500 dark:text-slate-400">Retrait gratuit en boutique possible à l'étape suivante</span>
                                @endif
                            </span>
                        </li>
                        <li class="flex items-start gap-2">
                            <svg class="w-4 h-4 mt-0.5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                            <span>{{ $paiementEnLigne ?? false ? 'Paiement à la livraison ou en ligne' : 'Paiement à la livraison' }}</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <svg class="w-4 h-4 mt-0.5 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <a href="{{ route('shop.conditions', $institut->slug) }}" class="underline hover:text-gray-800 dark:hover:text-white">Conditions de commande</a>
                        </li>
                    </ul>

                    <a href="{{ route('shop.index', $institut->slug) }}" class="block text-center text-sm text-gray-500 boutique-accent-hover transition-colors">
                        ← Continuer mes achats
                    </a>
                </div>
                @else
                <div id="alerte-stock" class="space-y-3">
                    <button disabled class="w-full py-4 bg-gray-200 text-gray-500 rounded-xl font-bold text-lg cursor-not-allowed">
                        Rupture de stock
                    </button>

                    {{-- Alerte : un seul e-mail, envoyé au retour en stock. --}}
                    <form method="POST" action="{{ route('shop.alerte-stock', ['slug' => $institut->slug, 'id' => $produit->id]) }}"
                          class="bg-white dark:bg-slate-800 rounded-2xl border border-gray-200 dark:border-slate-700 p-4 space-y-3">
                        @csrf
                        <p class="text-sm font-semibold text-gray-900 dark:text-white">Ce produit vous intéresse ?</p>
                        <p class="text-xs text-gray-500 dark:text-slate-400">Laissez votre e-mail : vous serez prévenu dès son retour en stock.</p>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <input type="email" name="email" required placeholder="vous@exemple.com"
                                   class="form-input flex-1" aria-label="Votre e-mail">
                            <button type="submit" class="boutique-btn px-4 py-2 rounded-xl font-semibold text-sm shadow-sm whitespace-nowrap">
                                Me prévenir
                            </button>
                        </div>
                        {{-- Honeypot anti-spam --}}
                        <input type="text" name="site_web" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
                    </form>
                </div>
                @endif

                {{-- Partage --}}
                <div class="flex items-center gap-3 pt-2">
                    <span class="text-sm text-gray-500">Partager :</span>
                    <a href="https://wa.me/?text={{ urlencode($produit->nom . ' — ' . $ogUrl) }}"
                       class="flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg transition-colors">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                        WhatsApp
                    </a>
                    <span class="inline-flex items-center gap-2">
                        <button @click="partager()"
                                class="flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                            Partager
                        </button>
                        <span x-show="copied" x-cloak class="text-xs font-semibold text-emerald-600">✓ Lien copié !</span>
                    </span>
                </div>
            </div>
        </div>

        {{-- Avis clients (modération a priori) --}}
        <section id="avis" class="mt-16">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">Avis clients</h2>
                @if(($nbAvis ?? 0) > 0)
                <p class="text-sm text-gray-600 dark:text-slate-300">
                    <span class="text-amber-500 font-bold">★ {{ number_format((float) $noteMoyenne, 1, ',', ' ') }}/5</span>
                    <span class="text-gray-500">· {{ \App\Helpers\TexteHelper::pluriel($nbAvis, 'avis', 'avis') }}</span>
                </p>
                @endif
            </div>

            @if(session('success'))
            <p class="mb-4 text-sm font-medium text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 rounded-xl px-4 py-3">
                {{ session('success') }}
            </p>
            @endif
            @if(session('error'))
            <p class="mb-4 text-sm font-medium text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800 rounded-xl px-4 py-3">
                {{ session('error') }}
            </p>
            @endif

            @if(($avis ?? collect())->isEmpty())
            <p class="text-sm text-gray-500 dark:text-slate-400">
                Aucun avis publié pour ce produit pour le moment.
            </p>
            @else
            <ul class="space-y-4">
                @foreach($avis as $unAvis)
                <li class="bg-white dark:bg-slate-800 rounded-2xl border border-gray-200 dark:border-slate-700 p-4">
                    <div class="flex items-center justify-between gap-3">
                        <p class="font-semibold text-gray-900 dark:text-white text-sm">{{ $unAvis->auteur_affiche }}</p>
                        <p class="text-xs text-gray-400">{{ $unAvis->created_at->format('d/m/Y') }}</p>
                    </div>
                    <p class="text-amber-500 text-sm mt-1" aria-label="Note : {{ $unAvis->note }} sur 5">
                        {{ str_repeat('★', (int) $unAvis->note) }}{{ str_repeat('☆', 5 - (int) $unAvis->note) }}
                    </p>
                    @if($unAvis->commentaire)
                    <p class="text-sm text-gray-600 dark:text-slate-300 mt-2">{{ $unAvis->commentaire }}</p>
                    @endif
                    @if($unAvis->reponse_proprietaire)
                    <div class="mt-3 pl-3 border-l-2 boutique-border">
                        <p class="text-xs font-semibold text-gray-700 dark:text-slate-200">Réponse de {{ $institut->nom }}</p>
                        <p class="text-sm text-gray-600 dark:text-slate-300">{{ $unAvis->reponse_proprietaire }}</p>
                    </div>
                    @endif
                </li>
                @endforeach
            </ul>
            @endif

            {{-- Formulaire : accessible depuis le lien « Donner mon avis » du suivi
                 de commande (`?avis=1`). La commande livrée est vérifiée côté serveur.
                 Envoyé en AJAX (`formulaireAvis()`), avec repli POST classique sans JS. --}}
            @if($formulaireAvis ?? false)
            <div x-data="formulaireAvis()">
            <form method="POST" action="{{ route('shop.avis.store', ['slug' => $institut->slug, 'id' => $produit->id]) }}"
                  @submit.prevent="soumettre($event)"
                  x-show="! envoye"
                  class="mt-6 bg-white dark:bg-slate-800 rounded-2xl border border-gray-200 dark:border-slate-700 p-5 space-y-4">
                @csrf
                <h3 class="font-semibold text-gray-900 dark:text-white">Laisser un avis</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="avis-nom" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Votre nom *</label>
                        <input id="avis-nom" type="text" name="auteur_nom" value="{{ old('auteur_nom', $avisPrefill['nom'] ?? '') }}" required
                               class="form-input w-full">
                    </div>
                    <div>
                        <label for="avis-contact" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">E-mail ou téléphone de la commande *</label>
                        <input id="avis-contact" type="text" name="contact" value="{{ old('contact', $avisPrefill['contact'] ?? '') }}" required
                               class="form-input w-full">
                    </div>
                </div>

                <div>
                    <label for="avis-note" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Votre note *</label>
                    <select id="avis-note" name="note" required class="form-input w-full sm:w-40">
                        @for($n = 5; $n >= 1; $n--)
                        <option value="{{ $n }}" {{ (int) old('note', 5) === $n ? 'selected' : '' }}>{{ $n }} / 5</option>
                        @endfor
                    </select>
                </div>

                <div>
                    <label for="avis-commentaire" class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Votre commentaire</label>
                    <textarea id="avis-commentaire" name="commentaire" rows="3" maxlength="1000"
                              class="form-textarea w-full">{{ old('commentaire') }}</textarea>
                </div>

                @if(! empty($avisPrefill['commande_id']))
                <input type="hidden" name="commande_id" value="{{ $avisPrefill['commande_id'] }}">
                @endif

                {{-- Honeypot : un humain laisse ce champ vide. --}}
                <input type="text" name="site_web" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

                <div x-show="erreurs.length" x-cloak
                     class="text-sm font-medium text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800 rounded-xl px-4 py-3 space-y-1"
                     role="alert">
                    <template x-for="(erreur, i) in erreurs" :key="i">
                        <p x-text="erreur"></p>
                    </template>
                </div>

                <button type="submit" :disabled="envoi" :class="{ 'btn-chargement': envoi }"
                        class="boutique-btn px-5 py-3 rounded-xl font-semibold shadow-sm disabled:opacity-70">
                    Envoyer mon avis
                </button>
                <p class="text-xs text-gray-500 dark:text-slate-400">
                    Réservé aux clients ayant une commande livrée de ce produit (indiquez l'e-mail ou le
                    téléphone utilisé lors de la commande). Votre avis est publié après validation par l'établissement.
                </p>
            </form>

            {{-- Confirmation affichée sans rechargement après l'envoi AJAX. --}}
            <div x-show="envoye" x-cloak
                 class="mt-6 bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 rounded-2xl px-5 py-4">
                <p class="font-semibold text-emerald-800 dark:text-emerald-200">Merci ! Votre avis sera publié après validation par l'établissement.</p>
                <p class="text-sm text-emerald-700 dark:text-emerald-300 mt-1">
                    Il apparaîtra sur cette page dès son approbation.
                </p>
            </div>
            </div>
            @else
            <div class="mt-6 flex flex-wrap items-center gap-3">
                <a href="{{ route('shop.produit', ['slug' => $institut->slug, 'id' => $produit->id]) }}?avis=1#avis"
                   class="boutique-btn px-5 py-3 rounded-xl font-semibold shadow-sm">
                    Laisser un avis
                </a>
                <p class="text-sm text-gray-500 dark:text-slate-400">
                    Vous avez commandé ce produit ?
                    <a href="{{ route('shop.commandes.form', $institut->slug) }}" class="underline boutique-accent">Retrouvez votre commande</a>
                    pour retrouver ce produit.
                </p>
            </div>
            @endif
        </section>

        {{-- Produits similaires --}}
        @if($produitsSimilaires->isNotEmpty())
        <div class="mt-16">
            <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-6">Vous pourriez aussi aimer</h2>
            <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach($produitsSimilaires as $sim)
                <a href="{{ route('shop.produit', [$institut->slug, $sim->id]) }}"
                   class="bg-white dark:bg-slate-800 rounded-2xl overflow-hidden border border-gray-200 dark:border-slate-700 hover:shadow-xl transition-all hover:-translate-y-1 flex flex-col">
                    @php $photoSim = $sim->imagePrincipale?->chemin ?? $sim->photo; @endphp
                    <div class="aspect-square bg-gray-100 dark:bg-slate-900">
                        @if($photoSim)
                            <img src="{{ \App\Services\ImageVariants::url($photoSim, 'thumb') }}"
                                 srcset="{{ \App\Services\ImageVariants::srcset($photoSim) }}"
                                 sizes="(max-width: 640px) 50vw, 25vw"
                                 width="400" height="400" loading="lazy" decoding="async"
                                 alt="{{ $sim->nom }}" class="w-full h-full object-cover">
                        @else
                            <div class="w-full h-full flex items-center justify-center">
                                <svg class="w-12 h-12 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </div>
                        @endif
                    </div>
                    <div class="p-3 flex-1">
                        <h3 class="font-semibold text-gray-900 dark:text-white text-sm line-clamp-2">{{ $sim->nom }}</h3>
                        <p class="boutique-accent font-bold mt-1">{{ number_format($sim->prix_vente, 0, ',', ' ') }} F</p>
                    </div>
                </a>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Données structurées : Google peut afficher le prix et la
             disponibilité directement dans les résultats de recherche. --}}
        @php
            $prixAffiche  = $produit->prix_promo ?: $produit->prix_vente;
            $photoSchema  = $galleryChemins->first();
            $enStock      = $produit->stock === null || $produit->stock > 0;
        @endphp
        <script type="application/ld+json">
        {!! json_encode(array_filter([
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => $produit->nom,
            'description' => $produit->description_courte
                ?: \Illuminate\Support\Str::limit(\App\Support\HtmlRiche::texte($produit->description), 300)
                ?: $produit->nom,
            'sku'         => $produit->reference ?: $produit->id,
            'url'         => $ogUrl,
            'image'       => $photoSchema ? [\App\Services\ImageVariants::url($photoSchema, 'medium')] : null,
            'brand'       => ['@type' => 'Brand', 'name' => $institut->nom],
            // Note agrégée : uniquement les avis publiés (modération a priori).
            'aggregateRating' => ($nbAvis ?? 0) > 0 ? [
                '@type'       => 'AggregateRating',
                'ratingValue' => (float) $noteMoyenne,
                'reviewCount' => (int) $nbAvis,
            ] : null,
            'review'      => ($avis ?? collect())->take(5)->map(fn ($a) => [
                '@type'         => 'Review',
                'author'        => ['@type' => 'Person', 'name' => $a->auteur_affiche],
                'datePublished' => $a->created_at->toDateString(),
                'reviewBody'    => (string) $a->commentaire,
                'reviewRating'  => ['@type' => 'Rating', 'ratingValue' => (int) $a->note, 'bestRating' => 5],
            ])->values()->all() ?: null,
            'offers'      => [
                '@type'         => 'Offer',
                'url'           => $ogUrl,
                'price'         => (float) $prixAffiche,
                'priceCurrency' => 'XOF',
                'availability'  => $enStock
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'seller'        => ['@type' => 'Organization', 'name' => $institut->nom],
            ],
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
        </script>
    </main>

</div>
@endsection

@push('scripts')
<script>
    @php
        $galleryArray = $galleryChemins->values()->toArray();
        $produitData = [
            'type'             => 'produit',
            'id'               => $produit->id,
            'nom'              => $produit->nom,
            'prix'             => $produit->prix_promo ?: $produit->prix_vente,
            'prix_promo'       => $produit->prix_promo,
            'stock'            => $produit->stock,
            'photo'            => ($premierVisuel = $galleryChemins->first())
                ? \App\Services\ImageVariants::url($premierVisuel, 'thumb')
                : null,
            'categorie'        => $produit->categorie?->nom,
            'categorie_id'     => $produit->categorie_id,
            'description_courte' => $produit->description_courte,
            'featured'         => $produit->featured ? true : false,
        ];
    @endphp
    /**
     * Dépôt d'un avis produit en AJAX : pas de rechargement de la fiche.
     * Succès -> confirmation en place + toast ; refus -> messages sous le
     * formulaire + toast. Le serveur reste seul juge (commande livrée, contact).
     */
    function formulaireAvis() {
        return {
            envoi: false,
            envoye: false,
            erreurs: [],

            async soumettre(evenement) {
                if (this.envoi) return;
                this.envoi = true;
                this.erreurs = [];

                const formulaire = evenement.target;
                // Le layout public n'a pas de <meta name="csrf-token"> : le jeton
                // vient du champ caché `@csrf` du formulaire lui-même.
                const jeton = formulaire.querySelector('input[name="_token"]')?.value
                    || document.querySelector('meta[name="csrf-token"]')?.content
                    || '';

                try {
                    const reponse = await fetch(formulaire.action, {
                        method: 'POST',
                        body: new FormData(formulaire),
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': jeton,
                        },
                        credentials: 'same-origin',
                    });

                    const data = await reponse.json().catch(() => ({}));

                    if (! reponse.ok || data.ok === false) {
                        const messages = data.errors ? Object.values(data.errors).flat() : [];
                        this.erreurs = messages.length ? messages : [data.message || 'Impossible d\'envoyer votre avis. Réessayez.'];

                        window.boutiqueToast(this.erreurs[0], 'error');
                        return;
                    }

                    this.envoye = true;
                    window.boutiqueToast(data.message || 'Merci ! Votre avis sera publié après validation par l\'établissement.');
                } catch (e) {
                    this.erreurs = ['Connexion perdue. Vérifiez votre réseau puis réessayez.'];
                    window.boutiqueToast(this.erreurs[0], 'error');
                } finally {
                    this.envoi = false;
                }
            },
        };
    }

    function ficheProduit() {
        return {
            quantite: 1,
            produit: @json($produitData),
            copied: false,
            lightboxOpen: false,
            lightboxIndex: 0,
            gallery: @json($galleryArray),
            variantes: @json($galerieVariantes),

            /** Un visuel peut être un fichier local ou une adresse distante. */
            urlImage(chemin) {
                if (! chemin) return '';
                return /^https?:\/\//i.test(chemin) ? chemin : ('/storage/' + chemin);
            },

            get lightboxImage() {
                return this.gallery[this.lightboxIndex] || null;
            },

            openLightbox(index) {
                if (!this.gallery.length) return;
                this.lightboxIndex = index;
                this.lightboxOpen = true;
                document.body.style.overflow = 'hidden';
            },

            closeLightbox() {
                this.lightboxOpen = false;
                document.body.style.overflow = '';
            },

            prevImage() {
                if (!this.gallery.length) return;
                this.lightboxIndex = (this.lightboxIndex - 1 + this.gallery.length) % this.gallery.length;
            },

            nextImage() {
                if (!this.gallery.length) return;
                this.lightboxIndex = (this.lightboxIndex + 1) % this.gallery.length;
            },

            // Gestion clavier (Échap / flèches) dans la lightbox
            onLightboxKeydown(e) {
                if (!this.lightboxOpen) return;
                if (e.key === 'Escape') this.closeLightbox();
                if (e.key === 'ArrowLeft') this.prevImage();
                if (e.key === 'ArrowRight') this.nextImage();
            },

            /**
             * Partage natif quand le navigateur le propose (mobile,
             * Safari/Chrome récents), copie du lien sinon.
             */
            async partager() {
                const url = @json($ogUrl);
                const donnees = {
                    title: @json($produit->nom),
                    text: @json(($produit->description_courte ?: $produit->nom) . ' — ' . $institut->nom),
                    url,
                };

                if (navigator.share) {
                    try {
                        await navigator.share(donnees);
                        return;
                    } catch (e) {
                        if (e && e.name === 'AbortError') return; // annulé par l'utilisateur
                    }
                }

                try {
                    await navigator.clipboard.writeText(url);
                } catch (e) {
                    // Navigateur sans API presse-papiers (http, vieux Safari)
                    const champ = document.createElement('textarea');
                    champ.value = url;
                    document.body.appendChild(champ);
                    champ.select();
                    document.execCommand('copy');
                    document.body.removeChild(champ);
                }

                this.copied = true;
                setTimeout(() => this.copied = false, 2000);
            },

            ajouterEtRetourner() {
                if (! this.ajouterAuPanier()) return;
                Alpine.store('panier').ouvrirPanier();
            },

            // Ajoute le produit au panier puis va directement au checkout
            acheterMaintenant() {
                if (! this.ajouterAuPanier()) return;
                window.location.href = '{{ route('shop.commander.form', $institut->slug) }}';
            },

            /** Ajout au panier partagé + pixel ; `false` si le stock bloque. */
            ajouterAuPanier() {
                if (! Alpine.store('panier').ajouter(this.produit, this.quantite)) return false;

                window.boutiqueToast(`${this.produit.nom} ajouté au panier`);

                if (typeof fbq !== 'undefined') {
                    fbq('track', 'AddToCart', {
                        content_name: this.produit.nom,
                        content_ids: [this.produit.id],
                        content_type: 'product',
                        value: this.produit.prix,
                        currency: 'XOF',
                    });
                }
                fetch('{{ route('fb.event.log', $institut->slug) }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({
                        event: 'AddToCart',
                        data: { content_name: this.produit.nom, content_ids: [this.produit.id], value: this.produit.prix },
                    }),
                }).catch(() => {});

                return true;
            },
        }
    }
</script>
@endpush
