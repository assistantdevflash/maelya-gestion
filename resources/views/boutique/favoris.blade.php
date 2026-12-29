@extends('boutique.layouts.app')

@section('title', 'Mes favoris — ' . $institut->nom)
@section('sans_confiance')
@endsection

@section('content')
<main class="container mx-auto px-4 sm:px-6 lg:px-8 py-8"
      x-data="pageFavoris(@js(route('shop.produits.json', $institut->slug)))">
    <div class="flex items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Mes favoris</h1>
            <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">
                Vos envies sont conservées sur cet appareil.
            </p>
        </div>
        <button type="button" x-show="$store.favoris.total > 0" x-cloak @click="$store.favoris.vider(); produits = []"
                class="text-sm font-semibold text-gray-500 hover:text-gray-700 underline">
            Tout retirer
        </button>
    </div>

    <template x-if="chargement">
        <p class="text-sm text-gray-500 dark:text-slate-400">Chargement…</p>
    </template>

    <template x-if="! chargement && produits.length === 0">
        <div class="text-center py-16">
            <div class="w-20 h-20 bg-gray-100 dark:bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-10 h-10 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
            </div>
            <p class="text-gray-600 dark:text-slate-300 font-medium">Aucun favori pour le moment</p>
            <a href="{{ route('shop.index', $institut->slug) }}" class="inline-block mt-4 boutique-accent font-semibold underline">
                Parcourir la boutique
            </a>
        </div>
    </template>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6" x-show="produits.length > 0" x-cloak>
        <template x-for="produit in produits" :key="produit.id">
            <div class="bg-white dark:bg-slate-800 rounded-2xl overflow-hidden border border-gray-200 dark:border-slate-700 flex flex-col">
                <a :href="produit.url" class="block aspect-square bg-gray-100 dark:bg-slate-900 overflow-hidden">
                    <template x-if="produit.photo">
                        <img :src="produit.photo" :alt="produit.nom" class="w-full h-full object-cover" loading="lazy" decoding="async"
                             x-on:error="$el.style.display = 'none'">
                    </template>
                </a>
                <div class="p-3 sm:p-4 flex flex-col flex-1 gap-2">
                    <a :href="produit.url">
                        <h3 class="font-semibold text-gray-900 dark:text-white text-sm sm:text-base line-clamp-2 boutique-accent-hover transition-colors" x-text="produit.nom"></h3>
                    </a>
                    <p class="text-base sm:text-lg font-bold boutique-accent mt-auto"
                       x-text="window.formatFcfa(produit.prix) + ' F'"></p>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="$store.panier.ajouter(produit, 1) && window.boutiqueToast(produit.nom + ' ajouté au panier')"
                                class="boutique-btn flex-1 px-3 py-2 rounded-xl font-medium text-sm shadow-sm">
                            Ajouter
                        </button>
                        <button type="button" @click="$store.favoris.retirer(produit.id); produits = produits.filter((p) => String(p.id) !== String(produit.id))"
                                aria-label="Retirer des favoris"
                                class="w-9 h-9 rounded-xl border border-gray-200 dark:border-slate-600 flex items-center justify-center text-red-500">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</main>
@endsection

@push('scripts')
<script>
    /** Charge les fiches des produits favoris (ids conservés dans le navigateur). */
    function pageFavoris(url) {
        return {
            produits: [],
            chargement: true,

            async init() {
                const ids = Alpine.store('favoris').ids;

                if (! ids.length) {
                    this.chargement = false;
                    return;
                }

                try {
                    const params = new URLSearchParams();
                    ids.forEach((id) => params.append('ids[]', id));

                    const reponse = await fetch(url + '?' + params.toString(), {
                        headers: { 'Accept': 'application/json' },
                    });

                    const data = await reponse.json();
                    this.produits = data.produits || [];
                } catch (e) {
                    this.produits = [];
                } finally {
                    this.chargement = false;
                }
            },
        };
    }
</script>
@endpush
