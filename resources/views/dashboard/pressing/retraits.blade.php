<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.pressing.depots.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Retraits du jour</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Dépôts prêts ou en retard à remettre aux clients.</p>
            </div>
        </div>

        @php
            $sections = [
                ['titre' => 'En retard', 'depots' => $enRetard, 'couleur' => 'red'],
                ['titre' => 'À retirer aujourd’hui', 'depots' => $aujourdhui, 'couleur' => 'amber'],
            ];
        @endphp

        @foreach($sections as $section)
            <div class="card overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">
                        {{ $section['titre'] }}
                    </h2>
                    <span class="inline-flex items-center justify-center min-w-[24px] h-6 px-2 rounded-full text-xs font-bold
                        {{ $section['couleur'] === 'red' ? 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' }}">
                        {{ $section['depots']->count() }}
                    </span>
                </div>

                @if($section['depots']->isEmpty())
                    <div class="p-8 text-center text-gray-400 dark:text-slate-500 text-sm">
                        Aucun dépôt dans cette catégorie.
                    </div>
                @else
                    <div class="divide-y divide-gray-100 dark:divide-slate-700">
                        @foreach($section['depots'] as $depot)
                            @php
                                $badge = match($depot->statut) {
                                    'depose' => 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
                                    'en_traitement' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
                                    'pret' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                                    'partiellement_retire' => 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300',
                                    default => 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400',
                                };
                            @endphp
                            <div class="p-4 flex flex-col sm:flex-row sm:items-center gap-3">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <a href="{{ route('dashboard.pressing.depots.show', $depot) }}" class="font-semibold text-sm text-primary-600 dark:text-primary-400 hover:underline">
                                            #{{ $depot->numero }}
                                        </a>
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badge }}">{{ $depot->statut_label }}</span>
                                        @if($depot->est_impaye)
                                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300">
                                                Reste {{ number_format($depot->montant_restant, 0, ',', ' ') }} F
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-sm text-gray-700 dark:text-slate-300 mt-1">
                                        {{ $depot->client?->nom_affichage ?? 'Client de passage' }}
                                        @if($depot->client?->telephone)
                                            <span class="text-gray-400 dark:text-slate-500">· {{ $depot->client->telephone }}</span>
                                        @endif
                                    </p>
                                    <p class="text-xs text-gray-400 dark:text-slate-500 mt-0.5">
                                        {{ $depot->nb_retirees > 0 ? $depot->nb_retirees . '/' . $depot->nb_pieces : $depot->nb_pieces }} pièce(s) · retrait prévu le {{ $depot->date_retrait_prevue?->format('d/m/Y') }}
                                    </p>
                                </div>

                                <div class="flex items-center gap-2 flex-wrap">
                                    @if($depot->statut === 'depose')
                                        <form method="POST" action="{{ route('dashboard.pressing.depots.statut', $depot) }}">
                                            @csrf
                                            <input type="hidden" name="statut" value="en_traitement">
                                            <button type="submit" class="btn-secondary text-xs py-1.5 px-3">En traitement</button>
                                        </form>
                                    @endif
                                    @if($depot->statut === 'en_traitement')
                                        <form method="POST" action="{{ route('dashboard.pressing.depots.statut', $depot) }}">
                                            @csrf
                                            <input type="hidden" name="statut" value="pret">
                                            <button type="submit" class="btn-secondary text-xs py-1.5 px-3">Marquer prêt</button>
                                        </form>
                                    @endif
                                    @if(in_array($depot->statut, ['pret', 'partiellement_retire'], true))
                                        @php
                                            $restant = $depot->total_restant;
                                            $ligneRestante = $depot->lignes->first(fn ($ligne) => $ligne->quantite_restante > 0);
                                        @endphp
                                        @if($restant > 1)
                                            <a href="{{ route('dashboard.pressing.depots.show', $depot) }}" class="btn-primary text-xs py-1.5 px-3">
                                                Choisir les articles
                                            </a>
                                        @elseif($ligneRestante)
                                            <form method="POST" action="{{ route('dashboard.pressing.depots.retrait', $depot) }}"
                                                  onsubmit="return confirm('Confirmer le retrait ?{{ $depot->est_impaye ? ' Il reste ' . number_format($depot->montant_restant, 0, ',', ' ') . ' F à payer.' : '' }}')">
                                                @csrf
                                                <input type="hidden" name="selection[{{ $ligneRestante->id }}]" value="1">
                                                <input type="hidden" name="quantites[{{ $ligneRestante->id }}]" value="1">
                                                <button type="submit" class="btn-primary text-xs py-1.5 px-3">Retirer</button>
                                            </form>
                                        @endif
                                    @endif
                                    <a href="{{ route('dashboard.pressing.depots.show', $depot) }}" class="btn-ghost text-xs">Détails</a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</x-dashboard-layout>
