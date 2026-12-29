@extends('boutique.layouts.app')

@php
    // Catalogue de la page (produits + plats) : sert à rafraîchir prix et
    // stocks du panier local au chargement, comme à l'ajout d'un article.
    $catalogueBoutique = collect($produitsJson ?? [])->concat(collect($platsJson ?? []))->values();
@endphp

@section('title', $institut->nom . ' - Boutique en ligne')

@push('head')
    @if($recherche !== '' && $institut->facebook_pixel_id)
    @php $qPixel = json_encode($recherche, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); @endphp
    <script>
        fbq('track', 'Search', { search_string: {!! $qPixel !!} });
        fetch('{{ route('fb.event.log', $institut->slug) }}', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' }, body: JSON.stringify({ event: 'Search', data: { search_string: {!! $qPixel !!} } }) }).catch(() => {});
    </script>
    @endif
@endpush

@section('content')
@php
    $nbFiltresActifs = (int) ($prixMin !== null) + (int) ($prixMax !== null) + (int) $enStock + (int) $enPromo;
@endphp
<div x-data="boutiquePage(@js($catalogueBoutique))">

    <main class="container mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">

        {{-- Bannière d'accueil (configurée par l'établissement) --}}
        @if(filled($institut->boutique_banniere_titre))
        <div class="mb-6 rounded-2xl overflow-hidden boutique-header text-white">
            @php
                $cheminBanniere = $institut->boutique_banniere_image;
                // Bandeau pleine largeur : variante 1600 px (une photo
                // téléversée est ainsi nette sur écran large, sans envoyer
                // l'original de plusieurs mégaoctets).
                $imageBanniere = $cheminBanniere
                    ? (preg_match('#^https?://#i', $cheminBanniere)
                        ? $cheminBanniere
                        : \App\Services\ImageVariants::url($cheminBanniere, 'large'))
                    : null;
            @endphp
            @if($imageBanniere)
            {{-- Format 4:1 identique à la dimension recommandée (1600 × 400 px) :
                 l'image s'affiche en entier, sans recadrage. --}}
            <img src="{{ $imageBanniere }}" alt="" class="w-full aspect-[4/1] object-cover" loading="lazy" decoding="async">
            @endif
            <div class="p-5 sm:p-6">
                <p class="text-xl sm:text-2xl font-bold">{{ $institut->boutique_banniere_titre }}</p>
                @if(filled($institut->boutique_banniere_texte))
                <p class="text-sm opacity-90 mt-1">{{ $institut->boutique_banniere_texte }}</p>
                @endif
                @if(filled($institut->boutique_banniere_lien))
                <a href="{{ $institut->boutique_banniere_lien }}" class="inline-block mt-3 px-4 py-2 rounded-xl bg-white text-gray-900 text-sm font-semibold">Découvrir</a>
                @endif
            </div>
        </div>
        @endif

        {{-- Section filtres + tri (tout est traité côté serveur : le lien
             reste partageable et la page est indexable) --}}
        <div class="mb-8 space-y-4">
            <form method="GET" action="{{ route('shop.index', $institut->slug) }}"
                  class="space-y-3"
                  x-data="{ filtresOuverts: {{ $nbFiltresActifs > 0 ? 'true' : 'false' }} }">
                @if($categorieActive)
                <input type="hidden" name="categorie" value="{{ $categorieActive }}">
                @endif
                @if(request('vue'))
                <input type="hidden" name="vue" value="{{ request('vue') }}">
                @endif

                <div class="flex flex-col sm:flex-row gap-3">
                    {{-- Recherche instantanée : suggestions AJAX pendant la frappe,
                         formulaire GET classique conservé comme repli sans JS. --}}
                    <div class="relative flex-1"
                         x-data="rechercheInstant(@js(route('shop.suggestions', $institut->slug)), @js($recherche))"
                         data-suggestions-url="{{ route('shop.suggestions', $institut->slug) }}"
                         @click.outside="fermer()">
                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                            <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input type="search" name="q" x-model="q" value="{{ $recherche }}"
                               @input.debounce.250ms="chercher()"
                               @keydown.down.prevent="descendre()"
                               @keydown.up.prevent="monter()"
                               @keydown.enter="entree($event)"
                               @keydown.escape="fermer()"
                               @focus="reouvrir()"
                               aria-label="Rechercher un produit"
                               aria-autocomplete="list"
                               aria-controls="boutique-suggestions"
                               :aria-expanded="ouvert ? 'true' : 'false'"
                               autocomplete="off"
                               placeholder="Rechercher un produit…"
                               class="boutique-ring w-full pl-11 pr-4 py-3 bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-xl text-gray-900 dark:text-white placeholder-gray-400 focus:ring-2 focus:border-transparent transition-shadow shadow-sm">

                        <div x-show="ouvert" x-cloak id="boutique-suggestions" role="listbox"
                             aria-label="Suggestions de recherche"
                             class="absolute left-0 right-0 mt-2 bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-700 rounded-xl shadow-2xl z-30 overflow-hidden">
                            <template x-if="chargement">
                                <div class="px-4 py-3 text-sm text-gray-500 dark:text-slate-400">Recherche…</div>
                            </template>
                            <template x-if="! chargement && resultats.length === 0">
                                <div class="px-4 py-3 text-sm text-gray-500 dark:text-slate-400">
                                    Aucun résultat pour « <span class="font-semibold" x-text="q"></span> »
                                </div>
                            </template>
                            <template x-for="(item, index) in resultats" :key="item.type + ':' + item.id">
                                <a :href="item.url" role="option"
                                   :aria-selected="index === actif ? 'true' : 'false'"
                                   :class="index === actif ? 'bg-gray-100 dark:bg-slate-700' : ''"
                                   class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50 dark:hover:bg-slate-700">
                                    <span class="w-9 h-9 rounded-lg overflow-hidden bg-gray-100 dark:bg-slate-900 flex items-center justify-center flex-shrink-0">
                                        <template x-if="item.photo">
                                            <img :src="item.photo" :alt="item.nom" class="w-full h-full object-cover" loading="lazy" decoding="async"
                                                 x-on:error="$el.style.display = 'none'">
                                        </template>
                                        <template x-if="! item.photo">
                                            <svg class="w-4 h-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                        </template>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-medium text-gray-900 dark:text-white truncate" x-text="item.nom"></span>
                                        <span class="block text-[11px] uppercase tracking-wide text-gray-400" x-text="item.libelle"></span>
                                    </span>
                                    <span class="text-sm font-semibold boutique-accent whitespace-nowrap"
                                          x-text="item.prix ? window.formatFcfa(item.prix) + ' F' : ''"></span>
                                </a>
                            </template>
                            <a :href="urlComplete"
                               class="block px-4 py-3 text-sm font-semibold text-center boutique-accent border-t border-gray-100 dark:border-slate-700">
                                Voir tous les résultats
                            </a>
                        </div>
                    </div>

                    <select name="tri" onchange="this.form.submit()" aria-label="Trier les produits"
                            class="boutique-ring py-3 px-4 bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-xl text-gray-700 dark:text-white focus:ring-2 shadow-sm">
                        <option value="reco" {{ $tri === 'reco' ? 'selected' : '' }}>Tri : Recommandés</option>
                        <option value="nouveaute" {{ $tri === 'nouveaute' ? 'selected' : '' }}>Tri : Nouveautés</option>
                        <option value="populaire" {{ $tri === 'populaire' ? 'selected' : '' }}>Tri : Meilleures ventes</option>
                        <option value="promo" {{ $tri === 'promo' ? 'selected' : '' }}>Tri : Promotions</option>
                        <option value="nom" {{ $tri === 'nom' ? 'selected' : '' }}>Nom : A → Z</option>
                        <option value="prix_asc" {{ $tri === 'prix_asc' ? 'selected' : '' }}>Prix : croissant</option>
                        <option value="prix_desc" {{ $tri === 'prix_desc' ? 'selected' : '' }}>Prix : décroissant</option>
                    </select>

                    <button type="button" @click="filtresOuverts = ! filtresOuverts"
                            :aria-expanded="filtresOuverts ? 'true' : 'false'"
                            aria-controls="boutique-filtres"
                            class="inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl font-semibold border border-gray-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-gray-700 dark:text-slate-200 hover:bg-gray-50 shadow-sm">
                        Filtres
                        @if($nbFiltresActifs > 0)
                        <span class="inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full boutique-btn text-[11px] font-bold">{{ $nbFiltresActifs }}</span>
                        @endif
                    </button>

                    <button type="submit" class="boutique-btn px-5 py-3 rounded-xl font-semibold shadow-sm">Rechercher</button>
                </div>

                {{-- Panneau de filtres (replié par défaut, ouvert si un filtre est actif) --}}
                <div x-show="filtresOuverts" x-cloak id="boutique-filtres"
                     class="grid grid-cols-2 lg:grid-cols-4 gap-3 p-4 bg-white dark:bg-slate-800 rounded-xl border border-gray-200 dark:border-slate-700">
                    <div>
                        <label for="f-prix-min" class="block text-xs font-medium text-gray-600 dark:text-slate-300 mb-1.5">Prix minimum (F)</label>
                        <input id="f-prix-min" type="number" name="prix_min" min="0" step="100"
                               value="{{ $prixMin ?? '' }}" placeholder="0"
                               class="boutique-ring w-full px-3 py-2 bg-white dark:bg-slate-900 border border-gray-300 dark:border-slate-600 rounded-lg text-sm text-gray-900 dark:text-white">
                    </div>
                    <div>
                        <label for="f-prix-max" class="block text-xs font-medium text-gray-600 dark:text-slate-300 mb-1.5">Prix maximum (F)</label>
                        <input id="f-prix-max" type="number" name="prix_max" min="0" step="100"
                               value="{{ $prixMax ?? '' }}" placeholder="Illimité"
                               class="boutique-ring w-full px-3 py-2 bg-white dark:bg-slate-900 border border-gray-300 dark:border-slate-600 rounded-lg text-sm text-gray-900 dark:text-white">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-slate-200 cursor-pointer">
                        <input type="checkbox" name="en_promo" value="1" @checked($enPromo) class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                        En promotion uniquement
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-slate-200 cursor-pointer">
                        <input type="checkbox" name="en_stock" value="1" @checked($enStock) class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                        En stock uniquement
                    </label>
                    <div class="col-span-2 lg:col-span-4 flex justify-end">
                        <button type="submit" class="boutique-btn px-4 py-2 rounded-lg text-sm font-semibold shadow-sm">Appliquer les filtres</button>
                    </div>
                </div>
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
                    @if($vueActive === 'carte')
                        {{ \App\Helpers\TexteHelper::pluriel($platsParSection->flatten(1)->count(), 'plat', 'plats') }} à la carte
                    @else
                        {{ \App\Helpers\TexteHelper::pluriel($produits->total(), 'produit', 'produits') }}
                    @endif
                    @if($recherche !== '')
                        pour « <span class="font-semibold text-gray-700 dark:text-slate-200">{{ $recherche }}</span> »
                    @endif
                </p>

                @if($recherche !== '' || $categorieActive || $nbFiltresActifs > 0)
                <a href="{{ route('shop.index', $institut->slug) }}" class="text-sm font-semibold text-gray-500 hover:text-gray-700 underline">
                    Réinitialiser les filtres
                </a>
                @endif
            </div>
        </div>

        {{-- Onglets Boutique / Carte : affichés seulement quand l'établissement
             vend à la fois des produits et des plats (restaurant). --}}
        @if($aCarte && $aProduits)
        @php
            $lienOnglet = fn (string $vue) => route('shop.index', array_filter([
                'slug' => $institut->slug,
                'q' => $recherche ?: null,
                'categorie' => $categorieActive ?: null,
                'tri' => $tri !== 'reco' ? $tri : null,
                'vue' => $vue,
            ]));
        @endphp
        <nav class="flex gap-2 mb-6" aria-label="Boutique ou carte">
            <a href="{{ $lienOnglet('produits') }}"
               class="px-4 py-2 rounded-xl text-sm font-semibold border transition-colors {{ $vueActive === 'produits' ? 'boutique-btn border-transparent' : 'bg-white dark:bg-slate-800 border-gray-200 dark:border-slate-600 text-gray-700 dark:text-slate-200 hover:bg-gray-50' }}">
                Boutique
            </a>
            <a href="{{ $lienOnglet('carte') }}"
               class="px-4 py-2 rounded-xl text-sm font-semibold border transition-colors {{ $vueActive === 'carte' ? 'boutique-btn border-transparent' : 'bg-white dark:bg-slate-800 border-gray-200 dark:border-slate-600 text-gray-700 dark:text-slate-200 hover:bg-gray-50' }}">
                Carte
            </a>
        </nav>
        @endif

        {{-- Carte du restaurant (§3.11) : plats publiés, groupés par section.
             Rendue côté serveur pour rester lisible sans JavaScript ; Alpine ne
             sert qu'au panier. --}}
        @if(($platsParSection ?? collect())->isNotEmpty() && $vueActive === 'carte')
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
        @if($vueActive === 'produits')
        <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            @forelse($produits as $p)
                @php
                    $prix  = $p->prix_promo ?: $p->prix_vente;
                    $photo = $p->imagePrincipale?->chemin ?? $p->photo;
                    $lien  = route('shop.produit', ['slug' => $institut->slug, 'id' => $p->slug ?: $p->id]);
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
                        @php
                            $remisePct = ($p->prix_promo && $p->prix_vente > 0)
                                ? (int) round((1 - $p->prix_promo / $p->prix_vente) * 100)
                                : 0;
                        @endphp
                        @if($remisePct > 0)
                            <div class="absolute bottom-2 left-2 bg-red-500 text-white text-[11px] font-bold px-2 py-0.5 rounded-full">-{{ $remisePct }} %</div>
                        @endif
                        @if($p->stock !== null && (int) $p->stock <= 0)
                            <div class="absolute inset-0 bg-black/40 flex items-center justify-center">
                                <span class="bg-white/95 text-gray-800 text-xs font-bold px-3 py-1 rounded-full">Rupture de stock</span>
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
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ $lien }}">
                                    <h3 class="font-semibold text-gray-900 dark:text-white text-sm sm:text-base line-clamp-2 boutique-accent-hover transition-colors">{{ $p->nom }}</h3>
                                </a>
                                @if($p->categorie)
                                    <p class="text-xs text-gray-400 mt-0.5">{{ $p->categorie->nom }}</p>
                                @endif
                                @php $noteProduit = ($notesParProduit ?? collect())[$p->id] ?? null; @endphp
                                @if($noteProduit)
                                <p class="text-xs text-amber-600 dark:text-amber-400 mt-0.5 font-semibold">
                                    ★ {{ number_format((float) $noteProduit->moyenne, 1, ',', ' ') }} <span class="font-normal text-gray-400">({{ (int) $noteProduit->nb }})</span>
                                </p>
                                @endif
                            </div>
                            {{-- Favori (localStorage, sans compte client requis) --}}
                            <button type="button" @click="$store.favoris.basculer('{{ $p->id }}')"
                                    :aria-pressed="$store.favoris.a('{{ $p->id }}') ? 'true' : 'false'"
                                    :aria-label="$store.favoris.a('{{ $p->id }}') ? 'Retirer des favoris' : 'Ajouter aux favoris'"
                                    class="flex-shrink-0 w-8 h-8 rounded-full border border-gray-200 dark:border-slate-600 flex items-center justify-center transition-colors hover:bg-gray-50">
                                <svg class="w-4 h-4" :class="$store.favoris.a('{{ $p->id }}') ? 'text-red-500' : 'text-gray-400'"
                                     :fill="$store.favoris.a('{{ $p->id }}') ? 'currentColor' : 'none'"
                                     stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                                </svg>
                            </button>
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
        @endif

    </main>

    {{-- Données structurées : identité de l'établissement pour Google --}}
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
    <div x-show="$store.panier.totalArticles > 0 && ! $store.panier.panierOuvert" x-cloak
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
                  x-text="window.formatFcfa($store.panier.total) + ' F'"></span>
        </a>
    </div>

</div>
@endsection

@push('scripts')
<script>
    /**
     * Recherche instantanée de la boutique.
     *
     * - debounce de 250 ms (côté attribut `@input.debounce`) ;
     * - les requêtes obsolètes sont annulées (`AbortController`) et les
     *   réponses arrivées dans le désordre sont ignorées (`sequence`) ;
     * - navigation clavier ↑ ↓ Entrée Échap ;
     * - le formulaire GET reste le repli sans JavaScript.
     */
    function rechercheInstant(url, initial) {
        let controleur = null;
        let sequence = 0;

        return {
            q: initial || '',
            ouvert: false,
            chargement: false,
            actif: -1,
            resultats: [],

            get urlComplete() {
                return window.location.pathname + '?q=' + encodeURIComponent((this.q || '').trim());
            },

            async chercher() {
                const terme = (this.q || '').trim();

                if (terme.length < 2) {
                    this.resultats = [];
                    this.fermer();
                    return;
                }

                const jeton = ++sequence;
                if (controleur) controleur.abort();
                controleur = new AbortController();

                this.chargement = true;
                this.ouvert = true;

                try {
                    const reponse = await fetch(url + '?q=' + encodeURIComponent(terme), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        signal: controleur.signal,
                    });

                    if (! reponse.ok) throw new Error('HTTP ' + reponse.status);

                    const data = await reponse.json();
                    if (jeton !== sequence) return;

                    const items = [];
                    (data.produits || []).forEach((p) => items.push({ type: 'produit', id: p.id, nom: p.nom, prix: p.prix, photo: p.photo, url: p.url, libelle: 'Produit' }));
                    (data.plats || []).forEach((p) => items.push({ type: 'plat', id: p.id, nom: p.nom, prix: p.prix, photo: p.photo, url: p.url, libelle: 'Carte' }));
                    (data.categories || []).forEach((c) => items.push({ type: 'categorie', id: c.id, nom: c.nom, url: c.url, libelle: 'Catégorie' }));

                    this.resultats = items;
                    this.actif = -1;
                } catch (e) {
                    if (e && e.name === 'AbortError') return;
                    this.resultats = [];
                } finally {
                    if (jeton === sequence) this.chargement = false;
                }
            },

            fermer() {
                this.ouvert = false;
                this.actif = -1;
            },

            reouvrir() {
                if ((this.q || '').trim().length >= 2) this.ouvert = true;
            },

            descendre() {
                if (! this.resultats.length) return;
                this.ouvert = true;
                this.actif = (this.actif + 1) % this.resultats.length;
            },

            monter() {
                if (! this.resultats.length) return;
                this.actif = (this.actif - 1 + this.resultats.length) % this.resultats.length;
            },

            entree(event) {
                if (this.ouvert && this.actif >= 0 && this.resultats[this.actif]) {
                    event.preventDefault();
                    window.location.href = this.resultats[this.actif].url;
                }
            },
        };
    }

    function boutiquePage(catalogue) {
        return {
            catalogue: catalogue,

            init() {
                const { retires, prixChanges } = Alpine.store('panier').synchroniser(this.catalogue);

                if (retires.length) {
                    window.boutiqueToast('Retiré du panier : ' + retires.join(', ') + ' (indisponible)', 'error');
                }
                if (prixChanges.length) {
                    window.boutiqueToast('Le prix de certains articles du panier a été mis à jour.');
                }
            },

            ajouterAuPanier(id) {
                const produit = this.catalogue.find((p) => String(p.id) === String(id));
                if (! produit) return;

                if (Alpine.store('panier').ajouter(produit, 1)) {
                    window.boutiqueToast(`${produit.nom} ajouté au panier`);
                }
            },
        };
    }
</script>
@endpush

