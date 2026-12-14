<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Commandes</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Service en salle, à emporter et livraison.</p>
            </div>
            {{-- Deux actions maximum : boutons entiers, sur une seule ligne. --}}
            <div class="flex items-center gap-2 flex-nowrap">
                <a href="{{ route('dashboard.restaurant.salle') }}"
                   title="Voir la salle" aria-label="Voir la salle"
                   class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9h18M4.5 9L6 4h12l1.5 5M6 9v10m12-10v10"/></svg>
                    <span>Salle</span>
                </a>
                <a href="{{ route('dashboard.restaurant.commandes.create') }}"
                   title="Nouvelle commande" aria-label="Nouvelle commande"
                   class="btn-primary group text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                    <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    <span>Nouvelle commande</span>
                </a>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $cartes = [
                    ['label' => 'En cours', 'valeur' => $stats['en_cours'], 'couleur' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', 'icone' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['label' => 'Servies (à encaisser)', 'valeur' => $stats['servies'], 'couleur' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300', 'icone' => 'M5 13l4 4L19 7'],
                    ['label' => 'Tables occupées', 'valeur' => $stats['tables_occupees'].'/'.$stats['tables'], 'couleur' => 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300', 'icone' => 'M3 9h18M4.5 9L6 4h12l1.5 5M6 9v10m12-10v10'],
                    ['label' => 'Recette du jour', 'valeur' => number_format($stats['recette_jour'], 0, ',', ' ').' F', 'couleur' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', 'icone' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 1v8m0 0v1'],
                ];
            @endphp
            @foreach($cartes as $carte)
            <div class="card p-4 flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl {{ $carte['couleur'] }} flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $carte['icone'] }}"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="text-lg font-bold text-gray-900 dark:text-white leading-tight">{{ $carte['valeur'] }}</p>
                </div>
            </div>
            @endforeach
        </div>

        <form method="GET" action="{{ route('dashboard.restaurant.commandes.index') }}" class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                </svg>
                <input type="text" name="q" value="{{ $search }}" placeholder="N° commande, table, client…"
                       class="form-input pl-9 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            </div>
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="">Tous les statuts</option>
                @foreach(\App\Models\RestaurantCommande::STATUTS as $code => $label)
                    <option value="{{ $code }}" @selected($statut === $code)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date" value="{{ $date }}"
                   class="form-input w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            <button type="submit" class="btn-primary">Filtrer</button>
            @if($search || $statut || $date)
                <a href="{{ route('dashboard.restaurant.commandes.index') }}" class="btn-secondary">Réinitialiser</a>
            @endif
        </form>

        <div class="card overflow-hidden">
            {{-- Mobile --}}
            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($commandes as $commande)
                    @php
                        $badge = match($commande->statut) {
                            'en_cours' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                            'servie' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                            'payee' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                            'annulee' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                        };
                    @endphp
                    <a href="{{ route('dashboard.restaurant.commandes.show', $commande) }}" class="block p-4 hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-sm text-gray-900 dark:text-white">
                                    #{{ $commande->numero }}
                                    @if($commande->commande_id)
                                        <span class="ml-1 inline-flex px-1.5 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wide bg-primary-100 text-primary-700 dark:bg-primary-900/40 dark:text-primary-300">En ligne</span>
                                    @endif
                                </p>
                                <p class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                    {{ $commande->commande_id ? 'Livraison en ligne' : $commande->emplacement_label }}
                                    · {{ $commande->couverts }} couvert(s)
                                    · {{ $commande->client?->nom_affichage ?? 'Client de passage' }}
                                </p>
                            </div>
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badge }}">{{ $commande->statut_label }}</span>
                        </div>
                        <div class="mt-2 flex items-center justify-between text-xs text-gray-500 dark:text-slate-400">
                            <span>{{ $commande->ouverte_le?->format('d/m/Y H:i') }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($commande->montant_total, 0, ',', ' ') }} F</span>
                        </div>
                    </a>
                @empty
                    <p class="p-6 text-center text-sm text-gray-400 dark:text-slate-500">Aucune commande pour ces critères.</p>
                @endforelse
            </div>

            {{-- Desktop --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-800/60">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Commande</th>
                            <th class="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Emplacement</th>
                            <th class="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Client</th>
                            <th class="px-4 py-2.5 text-left text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Ouverte</th>
                            <th class="px-4 py-2.5 text-center text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Statut</th>
                            <th class="px-4 py-2.5 text-right text-[11px] font-medium text-gray-500 dark:text-slate-400 uppercase">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($commandes as $commande)
                            <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/40 transition cursor-pointer"
                                onclick="window.location='{{ route('dashboard.restaurant.commandes.show', $commande) }}'">
                                <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">
                                    #{{ $commande->numero }}
                                    @if($commande->commande_id)
                                        <span class="ml-1 inline-flex px-1.5 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wide bg-primary-100 text-primary-700 dark:bg-primary-900/40 dark:text-primary-300">En ligne</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-600 dark:text-slate-300">
                                    {{ $commande->commande_id ? 'Livraison en ligne' : $commande->emplacement_label }}
                                    <span class="text-xs text-gray-400">· {{ $commande->couverts }} cv</span>
                                </td>
                                <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $commande->client?->nom_affichage ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-500 dark:text-slate-400">{{ $commande->ouverte_le?->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3 text-center">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold
                                        {{ $commande->statut === 'en_cours' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : '' }}
                                        {{ $commande->statut === 'servie' ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300' : '' }}
                                        {{ $commande->statut === 'payee' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : '' }}
                                        {{ $commande->statut === 'annulee' ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : '' }}">
                                        {{ $commande->statut_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-gray-900 dark:text-white">{{ number_format($commande->montant_total, 0, ',', ' ') }} F</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-gray-400 dark:text-slate-500">Aucune commande pour ces critères.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($commandes->hasPages())
                <div class="px-4 py-3 border-t border-gray-100 dark:border-slate-700">{{ $commandes->links() }}</div>
            @endif
        </div>
    </div>
</x-dashboard-layout>
