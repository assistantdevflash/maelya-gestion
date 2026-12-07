<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.lavage.passages.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Statistiques lavage</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Activité, recettes et production des laveurs.</p>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
            @php
                $cartes = [
                    ['label' => 'Lavages ce mois', 'valeur' => $passagesMois, 'suffixe' => ''],
                    ['label' => 'Véhicules ce mois', 'valeur' => $vehiculesMois, 'suffixe' => ''],
                    ['label' => 'Recette du jour', 'valeur' => $recetteJour, 'suffixe' => ' F'],
                    ['label' => 'Recette du mois', 'valeur' => $recetteMois, 'suffixe' => ' F'],
                    ['label' => 'Impayés', 'valeur' => $impayes, 'suffixe' => ' F'],
                ];
            @endphp
            @foreach($cartes as $carte)
            <div class="card p-4">
                <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                <p class="text-xl font-bold text-gray-900 dark:text-white leading-tight mt-1">
                    {{ number_format($carte['valeur'], 0, ',', ' ') }}{{ $carte['suffixe'] }}
                </p>
            </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Recette sur 6 mois</h2>
                @php $maxEvolution = max(1, $evolution->max('total')); @endphp
                <div class="space-y-3">
                    @foreach($evolution as $point)
                        <div class="flex items-center gap-3">
                            <span class="w-20 text-xs text-gray-500 dark:text-slate-400">{{ $point['label'] }}</span>
                            <div class="flex-1 h-3 rounded-full bg-gray-100 dark:bg-slate-700 overflow-hidden">
                                <div class="h-3 rounded-full bg-gradient-to-r from-primary-500 to-secondary-500"
                                     style="width: {{ max(2, round(($point['total'] / $maxEvolution) * 100)) }}%"></div>
                            </div>
                            <span class="w-24 text-right text-xs font-medium text-gray-700 dark:text-slate-300">{{ number_format($point['total'], 0, ',', ' ') }} F</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Répartition par statut</h2>
                <div class="space-y-2">
                    @foreach(\App\Models\LavagePassage::STATUTS as $code => $label)
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-600 dark:text-slate-300">{{ $label }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ $parStatut[$code] ?? 0 }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Production par laveur (mois)</h2>
                @if($production->isEmpty())
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucun lavage terminé avec un laveur affecté.</p>
                @else
                    <div class="space-y-3">
                        @foreach($production as $ligne)
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-gray-600 dark:text-slate-300">
                                    {{ $ligne->employe?->nom_complet ?? 'Laveur supprimé' }}
                                </span>
                                <span class="text-xs text-gray-500 dark:text-slate-400">
                                    {{ $ligne->passages }} lavage(s) · {{ number_format($ligne->montant, 0, ',', ' ') }} F
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Formules les plus vendues</h2>
                @if($parFormule->isEmpty())
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucune formule enregistrée.</p>
                @else
                    @php $maxFormule = max(1, $parFormule->max('total')); @endphp
                    <div class="space-y-3">
                        @foreach($parFormule as $formule)
                            <div>
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="text-gray-600 dark:text-slate-300">{{ $formule->designation }}</span>
                                    <span class="font-semibold text-gray-900 dark:text-white">{{ $formule->total }}</span>
                                </div>
                                <div class="h-2 rounded-full bg-gray-100 dark:bg-slate-700 overflow-hidden">
                                    <div class="h-2 rounded-full bg-primary-500" style="width: {{ max(3, round(($formule->total / $maxFormule) * 100)) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Véhicules les plus fidèles</h2>
                @if($topVehicules->isEmpty())
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucun véhicule enregistré.</p>
                @else
                    <div class="space-y-2">
                        @foreach($topVehicules as $ligne)
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-gray-600 dark:text-slate-300">{{ $ligne->vehicule?->plaque_formatee ?? '—' }}</span>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ $ligne->total }} passage(s)</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Clients les plus actifs</h2>
                @if($topClients->isEmpty())
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucun client rattaché aux lavages.</p>
                @else
                    <div class="space-y-2">
                        @foreach($topClients as $client)
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-gray-600 dark:text-slate-300">{{ $client->client?->nom_affichage ?? 'Client supprimé' }}</span>
                                <span class="font-semibold text-gray-900 dark:text-white">{{ $client->total }} lavage(s)</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-dashboard-layout>
