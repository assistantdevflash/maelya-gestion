<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">File d'attente</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Véhicules présents aujourd'hui, en attente ou en cours de lavage.</p>
            </div>
            <a href="{{ route('dashboard.lavage.passages.create') }}"
               title="Nouveau lavage" aria-label="Nouveau lavage"
               class="btn-primary group !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                <span class="hidden sm:inline">Nouveau lavage</span>
            </a>
        </div>

        @if($enCours->isEmpty() && $enAttente->isEmpty())
            <div class="card p-10 text-center">
                <p class="text-sm text-gray-400 dark:text-slate-500">Aucun véhicule en attente. La file est vide.</p>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="card p-5 space-y-3">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">En cours ({{ $enCours->count() }})</h2>
                @forelse($enCours as $passage)
                    <div class="rounded-xl border border-blue-200 dark:border-blue-800/40 bg-blue-50/60 dark:bg-blue-950/20 p-3 space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('dashboard.lavage.passages.show', $passage) }}" class="font-semibold text-sm text-gray-900 dark:text-white">#{{ $passage->numero }}</a>
                                <p class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                    {{ $passage->vehicule?->plaque_formatee ?? '—' }} · {{ $passage->client?->nom_affichage ?? 'Client de passage' }}
                                </p>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                    Laveur : {{ $passage->employe?->nom_complet ?? 'non affecté' }} · {{ $passage->date_passage?->format('H:i') }}
                                </p>
                            </div>
                            <form method="POST" action="{{ route('dashboard.lavage.passages.statut', $passage) }}">
                                @csrf
                                <input type="hidden" name="statut" value="termine">
                                <button type="submit" class="btn-primary text-xs py-1.5 px-3">Terminer</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucun lavage en cours.</p>
                @endforelse
            </div>

            <div class="card p-5 space-y-3">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">À laver ({{ $enAttente->count() }})</h2>
                @forelse($enAttente as $passage)
                    <div class="rounded-xl border border-gray-200 dark:border-slate-700 p-3 space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('dashboard.lavage.passages.show', $passage) }}" class="font-semibold text-sm text-gray-900 dark:text-white">#{{ $passage->numero }}</a>
                                <p class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                    {{ $passage->vehicule?->plaque_formatee ?? '—' }} · {{ $passage->client?->nom_affichage ?? 'Client de passage' }}
                                </p>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">Arrivée {{ $passage->date_passage?->format('H:i') }}</p>
                            </div>
                            <form method="POST" action="{{ route('dashboard.lavage.passages.statut', $passage) }}">
                                @csrf
                                <input type="hidden" name="statut" value="en_cours">
                                <button type="submit" class="btn-secondary text-xs py-1.5 px-3">Démarrer</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucun véhicule en attente.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-dashboard-layout>
