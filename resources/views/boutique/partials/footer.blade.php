{{-- Pied de page commun à la boutique --}}
<footer class="mt-8 py-8 border-t border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800">
    <div class="container mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-center sm:text-left">
                <p class="text-sm font-semibold text-gray-700 dark:text-slate-200">{{ $institut->nom }} &mdash; Boutique en ligne</p>
                @if($institut->adresse || $institut->ville)
                <p class="text-xs text-gray-400 dark:text-slate-500 mt-0.5">{{ trim(($institut->adresse ?? '') . ' ' . ($institut->ville ?? '')) }}</p>
                @endif
            </div>
            <nav aria-label="Liens utiles" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 text-xs text-gray-500 dark:text-slate-400">
                <a href="{{ route('shop.index', $institut->slug) }}" class="underline hover:text-gray-700 dark:hover:text-slate-200">Boutique</a>
                <a href="{{ route('shop.commandes.form', $institut->slug) }}" class="underline hover:text-gray-700 dark:hover:text-slate-200">Retrouver mes commandes</a>
                <a href="{{ route('shop.conditions', $institut->slug) }}" class="underline hover:text-gray-700 dark:hover:text-slate-200">Conditions de commande</a>
                @if($institut->telephone)
                <a href="tel:{{ preg_replace('/\s+/', '', $institut->telephone) }}" class="underline hover:text-gray-700 dark:hover:text-slate-200">{{ $institut->telephone }}</a>
                @endif
            </nav>
        </div>
        <p class="text-center text-xs text-gray-400 dark:text-slate-500 mt-4">Propulsé par Maëlya Gestion</p>
    </div>
</footer>
