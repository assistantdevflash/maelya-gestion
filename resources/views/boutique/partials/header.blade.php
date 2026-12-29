{{-- En-tête commun à toutes les pages de la boutique (accueil, fiche produit,
     commande, suivi…). Le panier est un store Alpine global : le bouton et le
     tiroir latéral sont partagés par tout le parcours. --}}
<header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 sticky top-0 z-40 shadow-sm">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8 py-3">
        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('shop.index', $institut->slug) }}" class="flex items-center gap-3 min-w-0">
                {{-- `aUnLogo()` évite l'image cassée quand le fichier a été
                     supprimé du disque mais que la colonne est restée. --}}
                @if($institut->aUnLogo())
                    <img src="{{ $institut->logo_url }}" alt="{{ $institut->nom }}" class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl object-cover flex-shrink-0">
                @endif
                <span class="min-w-0">
                    <span class="block text-base sm:text-lg font-bold text-gray-900 dark:text-white truncate">{{ $institut->nom }}</span>
                    <span class="block text-xs text-gray-500 dark:text-slate-400">Boutique en ligne</span>
                </span>
            </a>

            <div class="flex items-center gap-2">
                <nav aria-label="Navigation boutique" class="hidden md:flex items-center gap-1">
                    <a href="{{ route('shop.index', $institut->slug) }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 transition-colors">Boutique</a>
                    <a href="{{ route('shop.commandes.form', $institut->slug) }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 transition-colors">Mes commandes</a>
                    <a href="{{ route('shop.compte.index', $institut->slug) }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 transition-colors">Mon compte</a>
                    <a href="{{ route('shop.favoris', $institut->slug) }}"
                       class="relative px-3 py-2 rounded-lg text-sm font-medium text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-700 transition-colors">
                        Favoris
                        <span x-show="$store.favoris.total > 0" x-cloak x-text="$store.favoris.total"
                              class="ml-1 inline-flex items-center justify-center min-w-[1.15rem] h-[1.15rem] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold align-middle"></span>
                    </a>
                </nav>

                {{-- Partage WhatsApp — icône seule sur mobile, le libellé
                     n'apparaît qu'à partir de `sm`. --}}
                <a href="https://wa.me/?text={{ urlencode('Découvrez la boutique de ' . $institut->nom . ' : ' . $ogUrl) }}"
                   target="_blank" rel="noopener"
                   aria-label="Partager la boutique sur WhatsApp"
                   class="flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-gray-600 hover:text-emerald-600 border border-gray-200 rounded-xl hover:border-emerald-200 transition-colors">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                    <span class="hidden sm:inline">Partager</span>
                </a>

                {{-- Bouton panier (store global) --}}
                <button type="button" @click="$store.panier.ouvrirPanier()"
                        aria-label="Ouvrir mon panier"
                        class="boutique-btn relative inline-flex items-center gap-2 px-4 py-2.5 rounded-xl font-semibold shadow-lg hover:shadow-xl transition-all hover:scale-105 flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="hidden sm:inline">Panier</span>
                    <span x-show="$store.panier.totalArticles > 0" x-cloak x-text="$store.panier.totalArticles"
                          class="absolute -top-2 -right-2 min-w-[1.5rem] h-6 px-1.5 bg-red-500 text-white text-xs font-bold rounded-full flex items-center justify-center border-2 border-white dark:border-slate-900 shadow-lg"></span>
                </button>
            </div>
        </div>
    </div>
</header>
