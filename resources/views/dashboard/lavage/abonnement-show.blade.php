<x-dashboard-layout>
    <div class="max-w-3xl mx-auto space-y-5">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.lavage.abonnements.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div class="flex-1">
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">{{ $abonnement->libelle }}</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">{{ $abonnement->vehicule?->plaque }} · acheté le {{ $abonnement->achete_le?->format('d/m/Y') }}</p>
            </div>
            @if($abonnement->statut !== 'annule')
            <form method="POST" action="{{ route('dashboard.lavage.abonnements.annuler', $abonnement) }}"
                  onsubmit="return confirm('Annuler ce carnet ?')">
                @csrf
                <button type="submit" class="btn-ghost text-xs text-red-600 dark:text-red-400">Annuler le carnet</button>
            </form>
            @endif
        </div>

        <div class="card p-5 grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Solde</p>
                <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $abonnement->solde }}</p>
                <p class="text-[11px] text-gray-400 dark:text-slate-500">sur {{ $abonnement->nb_lavages }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Utilisés</p>
                <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ $abonnement->lavages_utilises }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Prix total</p>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ number_format($abonnement->prix_total, 0, ',', ' ') }} F</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 dark:text-slate-500">Statut</p>
                <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $abonnement->statut_label }}</p>
                @if($abonnement->expire_le)
                    <p class="text-[11px] text-gray-400 dark:text-slate-500">Expire le {{ $abonnement->expire_le->format('d/m/Y') }}</p>
                @endif
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-3">Lavages consommés</h2>
            @if($abonnement->utilisations->isEmpty())
                <p class="text-sm text-gray-400 dark:text-slate-500">Aucun lavage consommé pour le moment.</p>
            @else
                <div class="divide-y divide-gray-100 dark:divide-slate-700">
                    @foreach($abonnement->utilisations as $utilisation)
                        <div class="py-2 flex items-center justify-between gap-3 text-sm">
                            <div class="min-w-0">
                                @if($utilisation->passage)
                                    <a href="{{ route('dashboard.lavage.passages.show', $utilisation->passage) }}" class="font-medium text-gray-900 dark:text-white hover:text-primary-600">
                                        #{{ $utilisation->passage->numero }}
                                    </a>
                                @else
                                    <span class="font-medium text-gray-900 dark:text-white">Lavage supprimé</span>
                                @endif
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                    {{ $utilisation->created_at?->format('d/m/Y H:i') }}
                                    @if($utilisation->user) · {{ $utilisation->user->nom_complet }} @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-dashboard-layout>
