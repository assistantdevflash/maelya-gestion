<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Dépôts pressing</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Tickets de dépôt, retraits et encaissements.</p>
            </div>
            <a href="{{ route('dashboard.pressing.depots.create') }}"
               title="Nouveau dépôt" aria-label="Nouveau dépôt"
               class="btn-primary group !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                <span class="hidden sm:inline">Nouveau dépôt</span>
            </a>
        </div>

        {{-- Indicateurs --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $cartes = [
                    ['label' => 'En cours', 'valeur' => $stats['en_cours'], 'couleur' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300', 'icone' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                    ['label' => 'Prêts', 'valeur' => $stats['prets'], 'couleur' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', 'icone' => 'M5 13l4 4L19 7'],
                    ['label' => 'Retraits du jour', 'valeur' => $stats['retraits_jour'], 'couleur' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', 'icone' => 'M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                    ['label' => 'Impayés', 'valeur' => $stats['impayes'], 'couleur' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300', 'icone' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 1v8m0 0v1'],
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
                    <p class="text-xl font-bold text-gray-900 dark:text-white leading-tight">{{ $carte['valeur'] }}</p>
                </div>
            </div>
            @endforeach
        </div>

        {{-- Filtres --}}
        <form method="GET" action="{{ route('dashboard.pressing.depots.index') }}" class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                </svg>
                <input type="text" name="q" value="{{ $search }}" placeholder="N° ticket, code retrait, client…"
                       class="form-input pl-9 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            </div>
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="">Tous les statuts</option>
                @foreach(\App\Models\PressingDepot::STATUTS as $code => $label)
                    <option value="{{ $code }}" @selected($statut === $code)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date" value="{{ $date }}"
                   class="form-input w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            <button type="submit" class="btn-primary">Filtrer</button>
            @if($search || $statut || $date)
                <a href="{{ route('dashboard.pressing.depots.index') }}" class="btn-secondary">Réinitialiser</a>
            @endif
        </form>

        {{-- Liste --}}
        <div class="card overflow-hidden">
            {{-- Mobile --}}
            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($depots as $depot)
                    @php
                        $badge = match($depot->statut) {
                            'depose' => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
                            'en_traitement' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                            'pret' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                            'partiellement_retire' => 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300',
                            'retire' => 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400',
                            'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                        };
                    @endphp
                    <a href="{{ route('dashboard.pressing.depots.show', $depot) }}" class="block p-4 hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-sm text-gray-900 dark:text-white">#{{ $depot->numero }}</p>
                                <p class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                    {{ $depot->client?->nom_affichage ?? 'Client de passage' }}
                                    @if($depot->client?->telephone) · {{ $depot->client->telephone }} @endif
                                </p>
                            </div>
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badge }}">{{ $depot->statut_label }}</span>
                        </div>
                        <div class="mt-2 flex items-center justify-between text-xs text-gray-500 dark:text-slate-400">
                            <span>{{ $depot->nb_retirees > 0 ? $depot->nb_retirees . '/' . $depot->nb_pieces : $depot->nb_pieces }} pièce(s) · {{ number_format($depot->montant_total, 0, ',', ' ') }} F</span>
                            <span>{{ $depot->date_retrait_prevue?->format('d/m/Y') ?? '—' }}</span>
                        </div>
                    </a>
                @empty
                    <div class="p-10 text-center text-gray-400 text-sm">Aucun dépôt trouvé.</div>
                @endforelse
            </div>

            {{-- Desktop --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-slate-700">
                    <thead class="bg-gray-50 dark:bg-slate-800">
                        <tr>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Ticket</th>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Client</th>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Dépôt</th>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Retrait prévu</th>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Pièces</th>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Total</th>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Paiement</th>
                            <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wider">Statut</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-slate-900 divide-y divide-gray-200 dark:divide-slate-700">
                        @forelse($depots as $depot)
                        @php
                            $badge = match($depot->statut) {
                                'depose' => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
                                'en_traitement' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                                'pret' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                                'partiellement_retire' => 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300',
                                'retire' => 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400',
                                'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                            };
                            $badgePaiement = match($depot->statut_paiement) {
                                'paye' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                                'partiel' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                                default => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                            };
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="px-5 py-3 whitespace-nowrap">
                                <a href="{{ route('dashboard.pressing.depots.show', $depot) }}" class="font-semibold text-sm text-primary-600 dark:text-primary-400 hover:underline">
                                    #{{ $depot->numero }}
                                </a>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $depot->date_depot?->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <p class="text-sm text-gray-900 dark:text-white">{{ $depot->client?->nom_affichage ?? 'Client de passage' }}</p>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $depot->client?->telephone ?? '—' }}</p>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-sm text-gray-600 dark:text-slate-300">
                                {{ $depot->date_depot?->format('d/m/Y') }}
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-sm {{ $depot->est_en_retard ? 'text-red-600 font-semibold' : 'text-gray-600 dark:text-slate-300' }}">
                                {{ $depot->date_retrait_prevue?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-sm text-gray-600 dark:text-slate-300">{{ $depot->nb_retirees > 0 ? $depot->nb_retirees . '/' . $depot->nb_pieces : $depot->nb_pieces }}</td>
                            <td class="px-5 py-3 whitespace-nowrap text-sm font-semibold text-gray-900 dark:text-white">{{ number_format($depot->montant_total, 0, ',', ' ') }} F</td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badgePaiement }}">{{ $depot->statut_paiement_label }}</span>
                                @if($depot->est_impaye)
                                    <p class="text-[11px] text-gray-400 dark:text-slate-500 mt-0.5">Reste {{ number_format($depot->montant_restant, 0, ',', ' ') }} F</p>
                                @endif
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badge }}">{{ $depot->statut_label }}</span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center text-gray-400 text-sm">Aucun dépôt trouvé.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($depots->hasPages())
            <div class="px-5 py-4 border-t border-gray-100 dark:border-slate-700">
                {{ $depots->links() }}
            </div>
            @endif
        </div>
    </div>
</x-dashboard-layout>
