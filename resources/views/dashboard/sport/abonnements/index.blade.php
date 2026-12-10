<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Abonnements</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Formules en cours, soldes et impayés.</p>
            </div>
            <div class="flex items-center gap-2 flex-nowrap">
                <a href="{{ route('dashboard.sport.abonnements.create') }}"
                   title="Nouvelle souscription" aria-label="Nouvelle souscription"
                   class="btn-primary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <span>Nouvelle souscription</span>
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('dashboard.sport.abonnements.index') }}" class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                </svg>
                <input type="search" name="q" value="{{ $recherche }}" placeholder="Membre, téléphone, formule…"
                       class="form-input pl-9 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            </div>
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="en_cours" @selected($statut === 'en_cours')>En cours</option>
                <option value="impayes" @selected($statut === 'impayes')>Impayés</option>
                @foreach(\App\Models\SportAbonnement::STATUTS as $code => $libelle)
                    <option value="{{ $code }}" @selected($statut === $code)>{{ $libelle }}</option>
                @endforeach
                <option value="" @selected($statut === '')>Tous</option>
            </select>
            <button type="submit" class="btn-primary">Filtrer</button>
        </form>

        <div class="card overflow-hidden">
            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($abonnements as $abonnement)
                    <a href="{{ route('dashboard.sport.abonnements.show', $abonnement) }}" class="block p-4 hover:bg-gray-50 dark:hover:bg-slate-700/40">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white break-words">{{ $abonnement->membre?->nom_complet }}</p>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                    {{ $abonnement->libelle }} · {{ $abonnement->date_debut?->format('d/m/Y') }} → {{ $abonnement->date_fin?->format('d/m/Y') ?? '∞' }}
                                </p>
                            </div>
                            <span class="text-xs font-semibold text-gray-900 dark:text-white shrink-0">
                                {{ number_format($abonnement->montant_paye, 0, ',', ' ') }} F
                            </span>
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full
                                {{ $abonnement->montant_restant > 0 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' }}">
                                {{ $abonnement->montant_restant > 0 ? number_format($abonnement->montant_restant, 0, ',', ' ').' F dû' : 'Soldé' }}
                            </span>
                            <span class="text-[10px] text-gray-500 dark:text-slate-400">{{ $abonnement->libelle_statut }}</span>
                        </div>
                    </a>
                @empty
                    <p class="p-6 text-center text-sm text-gray-500 dark:text-slate-400">Aucun abonnement.</p>
                @endforelse
            </div>

            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-700/40 text-left text-xs uppercase tracking-wider text-gray-500 dark:text-slate-300">
                        <tr>
                            <th class="px-4 py-3">Membre</th>
                            <th class="px-4 py-3">Formule</th>
                            <th class="px-4 py-3">Période</th>
                            <th class="px-4 py-3">Séances</th>
                            <th class="px-4 py-3 text-right">Payé</th>
                            <th class="px-4 py-3 text-right">Reste</th>
                            <th class="px-4 py-3">Statut</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($abonnements as $abonnement)
                            <tr>
                                <td class="px-4 py-3">
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $abonnement->membre?->nom_complet }}</span>
                                    <span class="text-xs text-gray-400">({{ $abonnement->membre?->numero }})</span>
                                </td>
                                <td class="px-4 py-3">{{ $abonnement->libelle }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ $abonnement->date_debut?->format('d/m/Y') }} → {{ $abonnement->date_fin?->format('d/m/Y') ?? '∞' }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ $abonnement->nb_seances !== null ? $abonnement->seances_utilisees.'/'.$abonnement->nb_seances : 'illimité' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold">{{ number_format($abonnement->montant_paye, 0, ',', ' ') }} F</td>
                                <td class="px-4 py-3 text-right {{ $abonnement->montant_restant > 0 ? 'text-amber-600 dark:text-amber-400 font-semibold' : 'text-gray-400' }}">
                                    {{ number_format($abonnement->montant_restant, 0, ',', ' ') }} F
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold
                                        {{ $abonnement->statut === 'actif' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : '' }}
                                        {{ $abonnement->statut === 'suspendu' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : '' }}
                                        {{ in_array($abonnement->statut, ['expire', 'annule'], true) ? 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' : '' }}">
                                        {{ $abonnement->libelle_statut }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('dashboard.sport.abonnements.show', $abonnement) }}" class="text-primary-600 dark:text-primary-400 hover:underline text-xs font-medium">Ouvrir</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500 dark:text-slate-400">Aucun abonnement.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $abonnements->links() }}</div>
    </div>
</x-dashboard-layout>
