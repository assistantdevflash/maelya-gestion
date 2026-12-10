<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Lavages</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Passages, formules et encaissements.</p>
            </div>
            {{-- Icônes seules sur mobile, libellés à partir de `sm`. --}}
            <div class="flex items-center gap-2 flex-nowrap">
                <a href="{{ route('dashboard.lavage.file') }}"
                   title="File d'attente" aria-label="File d'attente"
                   class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h10"/></svg>
                    <span class="hidden sm:inline">File d'attente</span>
                </a>
                <a href="{{ route('dashboard.lavage.passages.create') }}"
                   title="Nouveau lavage" aria-label="Nouveau lavage"
                   class="btn-primary group !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    <span class="hidden sm:inline">Nouveau lavage</span>
                </a>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            @php
                $cartes = [
                    ['label' => 'En attente', 'valeur' => $stats['en_attente'], 'couleur' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', 'icone' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['label' => 'En cours', 'valeur' => $stats['en_cours'], 'couleur' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300', 'icone' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                    ['label' => 'Terminés du jour', 'valeur' => $stats['termines_jour'], 'couleur' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', 'icone' => 'M5 13l4 4L19 7'],
                    ['label' => 'Recette du jour', 'valeur' => number_format($stats['recette_jour'], 0, ',', ' ').' F', 'couleur' => 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300', 'icone' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 1v8m0 0v1'],
                    ['label' => 'Impayés', 'valeur' => $stats['impayes'], 'couleur' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300', 'icone' => 'M12 9v2m0 4h.01M4.93 19h14.14a2 2 0 001.74-3L13.74 4a2 2 0 00-3.48 0L3.2 16a2 2 0 001.73 3z'],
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

        <form method="GET" action="{{ route('dashboard.lavage.passages.index') }}" class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                </svg>
                <input type="text" name="q" value="{{ $search }}" placeholder="N° ticket, plaque, client…"
                       class="form-input pl-9 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            </div>
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="">Tous les statuts</option>
                @foreach(\App\Models\LavagePassage::STATUTS as $code => $label)
                    <option value="{{ $code }}" @selected($statut === $code)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date" value="{{ $date }}"
                   class="form-input w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            <button type="submit" class="btn-primary">Filtrer</button>
            @if($search || $statut || $date)
                <a href="{{ route('dashboard.lavage.passages.index') }}" class="btn-secondary">Réinitialiser</a>
            @endif
        </form>

        <div class="card overflow-hidden">
            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($passages as $passage)
                    @php
                        $badge = match($passage->statut) {
                            'en_attente' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                            'en_cours' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                            'termine' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                            'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                        };
                    @endphp
                    <a href="{{ route('dashboard.lavage.passages.show', $passage) }}" class="block p-4 hover:bg-gray-50 dark:hover:bg-slate-800/50 transition">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-sm text-gray-900 dark:text-white">#{{ $passage->numero }}</p>
                                <p class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                    {{ $passage->vehicule?->plaque_formatee ?? 'Véhicule non renseigné' }}
                                    · {{ $passage->client?->nom_affichage ?? 'Client de passage' }}
                                </p>
                            </div>
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badge }}">{{ $passage->statut_label }}</span>
                        </div>
                        <div class="mt-2 flex items-center justify-between text-xs text-gray-500 dark:text-slate-400">
                            <span>{{ $passage->date_passage?->format('d/m/Y H:i') }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($passage->montant_total, 0, ',', ' ') }} F</span>
                        </div>
                    </a>
                @empty
                    <div class="p-10 text-center text-sm text-gray-400 dark:text-slate-500">Aucun lavage enregistré.</div>
                @endforelse
            </div>

            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-800/60">
                        <tr class="text-left text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">
                            <th class="px-4 py-3">Ticket</th>
                            <th class="px-4 py-3">Véhicule</th>
                            <th class="px-4 py-3">Client</th>
                            <th class="px-4 py-3">Laveur</th>
                            <th class="px-4 py-3 text-right">Total</th>
                            <th class="px-4 py-3">Paiement</th>
                            <th class="px-4 py-3">Statut</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($passages as $passage)
                        <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/40 transition">
                            <td class="px-4 py-3">
                                <a href="{{ route('dashboard.lavage.passages.show', $passage) }}" class="font-semibold text-gray-900 dark:text-white hover:text-primary-600">
                                    #{{ $passage->numero }}
                                </a>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $passage->date_passage?->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-800 dark:text-slate-200">{{ $passage->vehicule?->plaque_formatee ?? '—' }}</p>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $passage->vehicule?->description }}</p>
                            </td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $passage->client?->nom_affichage ?? 'Client de passage' }}</td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $passage->employe?->nom_complet ?? '—' }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-gray-900 dark:text-white">{{ number_format($passage->montant_total, 0, ',', ' ') }} F</td>
                            <td class="px-4 py-3">
                                @if($passage->est_annule)
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400">
                                        Sans objet
                                    </span>
                                @else
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $passage->statut_paiement === 'paye' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : ($passage->statut_paiement === 'partiel' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300') }}">
                                        {{ $passage->statut_paiement_label }}
                                    </span>
                                    @if($passage->abonnement)
                                        <p class="text-[10px] text-gray-400 dark:text-slate-500 mt-0.5">Carnet</p>
                                    @elseif($passage->montant_restant > 0)
                                        <p class="text-[10px] text-red-500 mt-0.5">Reste {{ number_format($passage->montant_restant, 0, ',', ' ') }} F</p>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ match($passage->statut) {
                                    'en_attente' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                                    'en_cours' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                                    'termine' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                                    'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                                    default => 'bg-gray-100 text-gray-600',
                                } }}">{{ $passage->statut_label }}</span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-gray-400 dark:text-slate-500">Aucun lavage enregistré.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $passages->links() }}</div>
    </div>
</x-dashboard-layout>
