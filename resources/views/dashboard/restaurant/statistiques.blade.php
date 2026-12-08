<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
                <a href="{{ route('dashboard.restaurant.commandes.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div>
                    <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Statistiques restaurant</h1>
                    <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Service, plats et recettes.</p>
                </div>
            </div>

            <form method="GET" action="{{ route('dashboard.restaurant.statistiques') }}" class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="form-label text-xs">Du</label>
                    <input type="date" name="debut" value="{{ $debut }}"
                           class="form-input w-auto text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label text-xs">Au</label>
                    <input type="date" name="fin" value="{{ $fin }}"
                           class="form-input w-auto text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <button type="submit" class="btn-primary text-sm">Appliquer</button>
            </form>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            @php
                $cartes = [
                    ['label' => 'Commandes', 'valeur' => number_format($stats['commandes'], 0, ',', ' ')],
                    ['label' => 'Couverts', 'valeur' => number_format($stats['couverts'], 0, ',', ' ')],
                    ['label' => 'Ticket moyen', 'valeur' => number_format($stats['ticket_moyen'], 0, ',', ' ').' F'],
                    ['label' => 'Recette encaissée', 'valeur' => number_format($stats['recette'], 0, ',', ' ').' F'],
                    ['label' => 'Commandes annulées', 'valeur' => number_format($stats['annulees'], 0, ',', ' ')],
                ];
            @endphp
            @foreach($cartes as $carte)
                <div class="card p-4">
                    <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="text-xl font-bold text-gray-900 dark:text-white leading-tight mt-1">{{ $carte['valeur'] }}</p>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Répartition par service</h2>
                @php $maxType = max(1, $parType->max('total')); @endphp
                <div class="space-y-3">
                    @forelse($parType as $ligne)
                        <div class="flex items-center gap-3">
                            <span class="w-24 text-xs text-gray-500 dark:text-slate-400">{{ $ligne['type'] }}</span>
                            <div class="flex-1 h-3 rounded-full bg-gray-100 dark:bg-slate-700 overflow-hidden">
                                <div class="h-3 rounded-full bg-gradient-to-r from-primary-500 to-secondary-500"
                                     style="width: {{ max(2, round(($ligne['total'] / $maxType) * 100)) }}%"></div>
                            </div>
                            <span class="w-28 text-right text-xs font-medium text-gray-700 dark:text-slate-300">
                                {{ $ligne['nombre'] }} · {{ number_format($ligne['total'], 0, ',', ' ') }} F
                            </span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400 dark:text-slate-500">Aucune commande sur la période.</p>
                    @endforelse
                </div>
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Plats les plus vendus</h2>
                <div class="divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($plats as $plat)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm">
                            <span class="text-gray-700 dark:text-slate-300 truncate">{{ $plat->designation }}</span>
                            <span class="shrink-0 font-semibold text-gray-900 dark:text-white">
                                {{ (int) $plat->quantite }} ×
                                <span class="text-xs font-normal text-gray-400 dark:text-slate-500">{{ number_format((int) $plat->total, 0, ',', ' ') }} F</span>
                            </span>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400 dark:text-slate-500">Aucun plat vendu sur la période.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Tables les plus actives</h2>
            <div class="divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($tables as $table)
                    <div class="py-2 flex items-center justify-between gap-3 text-sm">
                        <span class="text-gray-700 dark:text-slate-300">{{ $table->nom }}</span>
                        <span class="font-semibold text-gray-900 dark:text-white">
                            {{ (int) $table->nombre }} commande(s)
                            <span class="text-xs font-normal text-gray-400 dark:text-slate-500">{{ number_format((int) $table->total, 0, ',', ' ') }} F</span>
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucune table utilisée sur la période.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-dashboard-layout>
