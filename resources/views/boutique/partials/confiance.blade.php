{{-- Bandeau de réassurance commun (livraison, paiement, suivi).
     Masquable par une page via `@section('sans_confiance')`. --}}
<div class="container mx-auto px-4 sm:px-6 lg:px-8 pt-6">
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
        <div class="flex items-center gap-3 p-4 bg-white dark:bg-slate-800 rounded-xl border border-gray-100 dark:border-slate-700">
            <svg class="w-8 h-8 text-primary-500 boutique-accent flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8l1 12a2 2 0 002 2h8a2 2 0 002-2L19 8M10 12v4M14 12v4"/></svg>
            <div>
                <p class="font-semibold text-gray-900 dark:text-white text-sm">Livraison à domicile</p>
                <p class="text-xs text-gray-500 dark:text-slate-400">{{ $institut->boutique_delai_livraison ?: '2-5 jours ouvrables' }}</p>
                @if(($seuilLivraisonGratuite ?? 0) > 0)
                <p class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                    Offerte dès {{ number_format((float) $seuilLivraisonGratuite, 0, ',', ' ') }} F d'achat
                </p>
                @endif
            </div>
        </div>
        <div class="flex items-center gap-3 p-4 bg-white dark:bg-slate-800 rounded-xl border border-gray-100 dark:border-slate-700">
            <svg class="w-8 h-8 text-emerald-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            <div>
                {{-- La boutique accepte aussi le paiement en ligne quand la
                     passerelle est configurée : ne plus annoncer « cash »
                     comme seul moyen. --}}
                @if($paiementEnLigne)
                <p class="font-semibold text-gray-900 dark:text-white text-sm">Paiement à la livraison ou en ligne</p>
                <p class="text-xs text-gray-500 dark:text-slate-400">Cash à la réception, Wave/Orange Money ou carte</p>
                @else
                <p class="font-semibold text-gray-900 dark:text-white text-sm">Paiement à la livraison</p>
                <p class="text-xs text-gray-500 dark:text-slate-400">Payez en cash à la réception</p>
                @endif
            </div>
        </div>
        <div class="flex items-center gap-3 p-4 bg-white dark:bg-slate-800 rounded-xl border border-gray-100 dark:border-slate-700">
            <svg class="w-8 h-8 text-amber-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            <div>
                <p class="font-semibold text-gray-900 dark:text-white text-sm">Suivi en temps réel</p>
                <p class="text-xs text-gray-500 dark:text-slate-400">Suivez votre commande en ligne</p>
            </div>
        </div>
    </div>
</div>
