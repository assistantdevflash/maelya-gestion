{{-- Tiroir panier partagé (store Alpine `panier`).
     `x-cloak` : sans lui, le tiroir se dessine une fraction de seconde avant
     qu'Alpine ne démarre. --}}
<div x-show="$store.panier.panierOuvert" x-cloak
     x-transition:enter="transition ease-out duration-300"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-200"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     class="fixed inset-0 z-50 bg-black/60"
     role="dialog" aria-modal="true" aria-label="Mon panier"
     @keydown.escape.window="$store.panier.fermerPanier()"
     @click="$store.panier.fermerPanier()">
    <aside @click.stop
           class="absolute right-0 top-0 h-full w-full max-w-md bg-white dark:bg-slate-800 shadow-2xl flex flex-col">
        <div class="flex items-center justify-between p-5 border-b border-gray-200 dark:border-slate-700">
            <div>
                <h2 class="text-xl font-bold text-gray-900 dark:text-white">Mon panier</h2>
                <p class="text-xs text-gray-500 dark:text-slate-400"
                   x-text="$store.panier.totalArticles === 0 ? 'Aucun article' : $store.panier.totalArticles + ($store.panier.totalArticles > 1 ? ' articles' : ' article')"></p>
            </div>
            <button type="button" @click="$store.panier.fermerPanier()" aria-label="Fermer le panier"
                    class="p-2 text-gray-400 hover:text-gray-600 rounded-lg hover:bg-gray-100 dark:hover:bg-slate-700 transition-colors">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-5 space-y-4">
            <template x-if="$store.panier.articles.length === 0">
                <div class="text-center py-12">
                    <div class="w-16 h-16 bg-gray-100 dark:bg-slate-900 rounded-full flex items-center justify-center mx-auto mb-4">
                        <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    </div>
                    <p class="text-gray-500 dark:text-slate-400">Votre panier est vide</p>
                    <a href="{{ route('shop.index', $institut->slug) }}"
                       class="inline-block mt-4 boutique-accent font-semibold underline">Voir les produits</a>
                </div>
            </template>

            <template x-for="(item, index) in $store.panier.articles" :key="(item.type || 'produit') + ':' + item.id">
                <div class="flex gap-3 p-3 bg-gray-50 dark:bg-slate-900 rounded-xl border border-gray-200 dark:border-slate-700">
                    {{-- Vignette : repère visuel utile quand le panier contient
                         plusieurs articles proches. --}}
                    <div class="w-14 h-14 rounded-lg overflow-hidden bg-white dark:bg-slate-800 flex-shrink-0 flex items-center justify-center">
                        <template x-if="item.photo">
                            <img :src="item.photo" :alt="item.nom" class="w-full h-full object-cover" loading="lazy" decoding="async"
                                 x-on:error="$el.style.display = 'none'">
                        </template>
                        <template x-if="! item.photo">
                            <svg class="w-6 h-6 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </template>
                    </div>

                    <div class="flex-1 min-w-0">
                        <p class="font-medium text-gray-900 dark:text-white text-sm line-clamp-2" x-text="item.nom"></p>
                        {{-- Prix unitaire puis sous-total de la ligne : sans le
                             sous-total, un client voyait un prix unitaire à côté
                             d'une quantité sans comprendre le montant total. --}}
                        <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                            <span x-text="window.formatFcfa(item.prix) + ' F'"></span> × <span x-text="item.quantite"></span>
                            = <span class="font-semibold text-gray-700 dark:text-slate-200" x-text="window.formatFcfa(item.prix * item.quantite) + ' F'"></span>
                        </p>
                        <div class="flex items-center gap-2 mt-2">
                            <button type="button" @click="$store.panier.diminuer(index)" aria-label="Diminuer la quantité"
                                    class="w-7 h-7 rounded-lg bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 text-gray-700 dark:text-slate-200 flex items-center justify-center font-bold transition-colors hover:bg-gray-100">-</button>
                            <span class="w-8 text-center font-bold text-gray-900 dark:text-white text-sm" x-text="item.quantite"></span>
                            {{-- `stockMax()` : un produit legacy sans stock (null) est illimité. --}}
                            <button type="button" @click="$store.panier.augmenter(index)"
                                    aria-label="Augmenter la quantité"
                                    :disabled="item.quantite >= $store.panier.stockMax(item)"
                                    :class="item.quantite >= $store.panier.stockMax(item) ? 'opacity-40 cursor-not-allowed' : 'hover:bg-gray-100'"
                                    class="w-7 h-7 rounded-lg bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 text-gray-700 dark:text-slate-200 flex items-center justify-center font-bold transition-colors">+</button>
                            <button type="button" @click="$store.panier.retirer(index)" aria-label="Retirer du panier"
                                    class="ml-auto text-red-400 hover:text-red-600 p-1.5 rounded-lg hover:bg-red-50 transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div x-show="$store.panier.articles.length > 0" class="p-5 border-t border-gray-200 dark:border-slate-700 space-y-4">
            <div class="space-y-2">
                <div class="flex justify-between text-sm text-gray-600 dark:text-slate-400">
                    <span>Sous-total</span>
                    <span x-text="window.formatFcfa($store.panier.sousTotal) + ' F'"></span>
                </div>
                <template x-if="$store.panier.remiseAppliquee > 0">
                    <div class="flex justify-between text-sm text-emerald-600 dark:text-emerald-400">
                        <span>Remise <span x-text="$store.panier.codePromo"></span></span>
                        <span x-text="'-' + window.formatFcfa($store.panier.remiseAppliquee) + ' F'"></span>
                    </div>
                </template>
                <div class="flex justify-between text-sm text-gray-600 dark:text-slate-400">
                    <span>
                        Livraison
                        @if($aZonesLivraison)
                        <span class="block text-[11px] text-gray-400 dark:text-slate-500">selon votre zone (calculé à la commande)</span>
                        @endif
                    </span>
                    <span>
                        @if($aZonesLivraison)
                            {{-- Le montant dépend de la zone : on ne l'affiche
                                 pas ici pour ne pas annoncer un faux total. --}}
                            <span class="text-xs">à l'étape suivante</span>
                        @elseif((float) ($institut->boutique_frais_livraison ?? 0) > 0)
                            <span x-text="$store.panier.fraisEffectif > 0 ? window.formatFcfa($store.panier.fraisEffectif) + ' F' : 'Gratuite'">{{ number_format((float) $institut->boutique_frais_livraison, 0, ',', ' ') }} F</span>
                        @else
                            Gratuite
                        @endif
                    </span>
                </div>
                <div class="flex justify-between text-lg font-bold text-gray-900 dark:text-white pt-2 border-t border-gray-200 dark:border-slate-700">
                    <span>Total</span>
                    <span x-text="window.formatFcfa($store.panier.total) + ' F'"></span>
                </div>
            </div>
            {{-- Progression vers la livraison offerte (seuil configuré par l'établissement) --}}
            <template x-if="$store.panier.seuilLivraisonGratuite > 0 && $store.panier.sousTotal > 0">
                <div class="rounded-xl bg-gray-50 dark:bg-slate-900 border border-gray-200 dark:border-slate-700 p-3">
                    <template x-if="$store.panier.resteLivraisonOfferte > 0">
                        <div>
                            <p class="text-xs text-gray-600 dark:text-slate-300">
                                Plus que <strong x-text="window.formatFcfa($store.panier.resteLivraisonOfferte)"></strong> F pour la livraison offerte
                            </p>
                            <div class="h-1.5 bg-gray-200 dark:bg-slate-700 rounded-full mt-2 overflow-hidden">
                                <div class="h-full rounded-full boutique-bg transition-all"
                                     :style="`width: ${Math.min(100, Math.round(($store.panier.sousTotal / $store.panier.seuilLivraisonGratuite) * 100))}%`"></div>
                            </div>
                        </div>
                    </template>
                    <template x-if="$store.panier.resteLivraisonOfferte === 0">
                        <p class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">Livraison offerte 🎉</p>
                    </template>
                </div>
            </template>

            <a href="{{ route('shop.commander.form', $institut->slug) }}"
               class="boutique-btn w-full py-3 rounded-xl font-bold shadow-lg hover:shadow-xl transition-all text-center block">
                Commander maintenant
            </a>
            <button type="button" @click="$store.panier.fermerPanier()"
                    class="w-full py-2 text-sm text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-200">
                Poursuivre mes achats
            </button>
        </div>
    </aside>
</div>
