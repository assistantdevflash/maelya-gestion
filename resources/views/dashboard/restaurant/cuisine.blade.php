<x-dashboard-layout>
    <meta http-equiv="refresh" content="30">
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Cuisine</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">
                    Plats à préparer, du plus ancien au plus récent. La page se rafraîchit toutes les 30 secondes.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('dashboard.restaurant.cuisine') }}"
                   title="Rafraîchir" aria-label="Rafraîchir"
                   class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span class="hidden sm:inline">Rafraîchir</span>
                </a>
            </div>
        </div>

        @if(session('error'))
            <div class="alert-error">{{ session('error') }}</div>
        @endif

        @forelse($lignes as $commandeId => $lignesCommande)
            @php($commande = $lignesCommande->first()?->commande)
            @if($commande)
                <div class="card p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-base font-bold text-gray-900 dark:text-white">
                                {{ $commande->emplacement_label }}
                                <span class="text-xs font-normal text-gray-400 dark:text-slate-500">#{{ $commande->numero }}</span>
                            </p>
                            <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                Ouverte à {{ $commande->ouverte_le?->format('H:i') }}
                                · {{ $commande->couverts }} couvert(s)
                                @if($commande->user) · {{ $commande->user->nom_complet }} @endif
                            </p>
                        </div>
                        <form method="POST" action="{{ route('dashboard.restaurant.cuisine.commande.prete', $commande) }}">
                            @csrf
                            <button type="submit" class="btn-secondary text-xs py-1.5 px-3">Tout est prêt</button>
                        </form>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-slate-700">
                        @foreach($lignesCommande as $ligne)
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900 dark:text-white">
                                        {{ $ligne->ligne_cuisine }}
                                    </p>
                                    @if($ligne->notes)
                                        <p class="text-[11px] font-medium text-amber-600 dark:text-amber-400">« {{ $ligne->notes }} »</p>
                                    @endif
                                    <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                        {{ $ligne->statut_label }}
                                        @if($ligne->envoye_le) · depuis {{ $ligne->envoye_le->diffForHumans(null, true) }} @endif
                                    </p>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    @if($ligne->statut === 'en_preparation')
                                        <form method="POST" action="{{ route('dashboard.restaurant.cuisine.ligne', $ligne) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="statut" value="pret">
                                            <button type="submit" class="btn-primary text-xs py-1.5 px-3">Prêt</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('dashboard.restaurant.cuisine.ligne', $ligne) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="statut" value="en_preparation">
                                            <button type="submit" class="btn-ghost text-xs">Annuler « prêt »</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @empty
            <div class="card p-10 text-center space-y-2">
                <p class="text-3xl">🍽️</p>
                <p class="text-sm text-gray-500 dark:text-slate-400">Aucun plat en préparation.</p>
                <p class="text-xs text-gray-400 dark:text-slate-500">Les commandes envoyées en cuisine apparaîtront ici.</p>
            </div>
        @endforelse
    </div>
</x-dashboard-layout>
