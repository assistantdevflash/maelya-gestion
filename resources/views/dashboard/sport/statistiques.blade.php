<x-dashboard-layout>
    <div class="space-y-5">
        <div>
            <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Statistiques de la salle</h1>
            <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Recette, effectif, impayés et fréquentation.</p>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $cartes = [
                    ['label' => 'Recette du jour', 'valeur' => number_format($stats['recette_jour'], 0, ',', ' ').' F', 'couleur' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', 'aide' => 'Encaissements du jour des ventes de la salle (crédit compté au versement).'],
                    ['label' => 'Recette du mois', 'valeur' => number_format($stats['recette_mois'], 0, ',', ' ').' F', 'couleur' => 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300', 'aide' => 'Encaissements du mois des ventes de la salle.'],
                    ['label' => 'Membres actifs', 'valeur' => $stats['membres_actifs'], 'couleur' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300'],
                    ['label' => 'Nouveaux ce mois', 'valeur' => $stats['nouveaux_membres'], 'couleur' => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200'],
                    ['label' => 'Abonnements actifs', 'valeur' => $stats['abonnements_actifs'], 'couleur' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'],
                    ['label' => 'Expirent sous 7 j', 'valeur' => $stats['expirations_proches'], 'couleur' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300'],
                    ['label' => 'Impayés', 'valeur' => number_format($stats['impayes'], 0, ',', ' ').' F', 'couleur' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300'],
                    ['label' => 'Entrées du jour', 'valeur' => $stats['passages_jour'], 'couleur' => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300'],
                ];
            @endphp
            @foreach($cartes as $carte)
                <div class="card p-4" title="{{ $carte['aide'] ?? '' }}">
                    <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="mt-1 inline-flex px-2.5 py-1 rounded-lg text-lg font-bold {{ $carte['couleur'] }}">{{ $carte['valeur'] }}</p>
                </div>
            @endforeach
        </div>

        <p class="text-[11px] text-gray-500 dark:text-slate-400">
            Recette = encaissements des ventes de la salle (abonnements et séances), une vente à crédit
            comptée au versement. L’historique des ventes de la caisse, lui, additionne <strong>toutes</strong>
            les ventes de l’établissement (bar, boutique…), d’où un total différent.
        </p>

        <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
            <div class="card p-4">
                <p class="text-xs font-medium text-gray-500 dark:text-slate-400">Fréquentation moyenne (7 j)</p>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $stats['moyenne_passages'] }} entrée(s)/jour</p>
            </div>
            <div class="card p-4">
                <p class="text-xs font-medium text-gray-500 dark:text-slate-400">Cours au planning</p>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $stats['cours_actifs'] }}</p>
            </div>
            <div class="card p-4">
                <p class="text-xs font-medium text-gray-500 dark:text-slate-400">Remplissage des cours (7 j)</p>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $stats['taux_remplissage'] === null ? '—' : $stats['taux_remplissage'].' %' }}</p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Expirations proches</h2>
                <div class="mt-3 divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($abonnements as $abonnement)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                <a href="{{ route('dashboard.sport.abonnements.show', $abonnement) }}" class="text-gray-900 dark:text-white hover:underline">
                                    {{ $abonnement->membre?->nom_complet }}
                                </a>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">{{ $abonnement->libelle }}</p>
                            </div>
                            <span class="text-xs font-semibold text-amber-600 dark:text-amber-400 shrink-0">{{ $abonnement->date_fin?->format('d/m/Y') }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-gray-500 dark:text-slate-400">Aucune expiration dans les 7 prochains jours.</p>
                    @endforelse
                </div>
            </div>

            <div class="card p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Impayés à relancer</h2>
                <div class="mt-3 divide-y divide-gray-100 dark:divide-slate-700">
                    @forelse($impayes as $abonnement)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                <a href="{{ route('dashboard.sport.abonnements.show', $abonnement) }}" class="text-gray-900 dark:text-white hover:underline">
                                    {{ $abonnement->membre?->nom_complet }}
                                </a>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">{{ $abonnement->libelle }}</p>
                            </div>
                            <span class="text-xs font-semibold text-red-600 dark:text-red-400 shrink-0">{{ number_format($abonnement->montant_restant, 0, ',', ' ') }} F</span>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-gray-500 dark:text-slate-400">Aucun impayé. 🎉</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="card p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Dernières entrées</h2>
            <div class="mt-3 divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($stats['derniers_passages'] as $passage)
                    <div class="py-2 flex items-center justify-between gap-3 text-sm">
                        <div class="min-w-0">
                            <span class="text-gray-900 dark:text-white">{{ $passage->membre?->nom_complet }}</span>
                            <span class="text-[11px] text-gray-500 dark:text-slate-400"> · {{ $passage->libelle_type }}</span>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-slate-400">{{ $passage->date_entree?->format('d/m/Y H:i') }}</span>
                    </div>
                @empty
                    <p class="py-4 text-sm text-gray-500 dark:text-slate-400">Aucune entrée enregistrée.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-dashboard-layout>
