<x-dashboard-layout>
    <div class="space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Salle</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Tables, zones et occupation en temps réel.</p>
            </div>
            {{-- Icônes seules sur mobile, libellés à partir de `sm`. --}}
            <div class="flex items-center gap-2 flex-nowrap">
                <a href="{{ route('dashboard.restaurant.commandes.index') }}"
                   title="Voir les commandes" aria-label="Voir les commandes"
                   class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    <span class="hidden sm:inline">Commandes</span>
                </a>
                @if(in_array(auth()->user()->role, ['admin', 'gerant'], true))
                    <button type="button" onclick="document.getElementById('nouvelle-table').scrollIntoView({behavior:'smooth'}); document.getElementById('table-nom').focus();"
                            title="Nouvelle table" aria-label="Nouvelle table"
                            class="btn-primary !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                        <span class="hidden sm:inline">Nouvelle table</span>
                    </button>
                @endif
            </div>
        </div>

        @if(session('error'))
            <div class="alert-error">{{ session('error') }}</div>
        @endif

        @forelse($zones as $bloc)
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">{{ $bloc['zone'] }}</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                    @foreach($bloc['tables'] as $table)
                        @php($commande = $commandesOuvertes->get($table->id))
                        <div class="card p-4 space-y-2 {{ $table->active ? '' : 'opacity-60' }}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-base font-bold text-gray-900 dark:text-white" title="{{ $table->nom }}">{{ $table->nom }}</p>
                                    <p class="whitespace-nowrap text-[11px] text-gray-400 dark:text-slate-500">{{ $table->capacite }} couverts</p>
                                </div>
                                <span class="shrink-0 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold
                                    {{ $commande ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' }}">
                                    {{ $commande ? 'Occupée' : 'Libre' }}
                                </span>
                            </div>

                            @if($commande)
                                <a href="{{ route('dashboard.restaurant.commandes.show', $commande) }}"
                                   class="block rounded-xl bg-gray-50 dark:bg-slate-800/60 px-3 py-2 hover:bg-gray-100 dark:hover:bg-slate-800 transition">
                                    <p class="text-xs font-semibold text-gray-900 dark:text-white">#{{ $commande->numero }}</p>
                                    <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                        {{ number_format($commande->montant_total, 0, ',', ' ') }} F · {{ $commande->statut_label }}
                                    </p>
                                </a>
                            @elseif($table->active)
                                <a href="{{ route('dashboard.restaurant.commandes.create', ['table_id' => $table->id]) }}"
                                   class="block text-center rounded-xl border border-primary-200 dark:border-primary-500/30 px-3 py-2 text-xs font-semibold text-primary-700 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-500/10 transition">
                                    Ouvrir une commande
                                </a>
                            @else
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">Table désactivée</p>
                            @endif

                            @if(in_array(auth()->user()->role, ['admin', 'gerant'], true))
                                <div class="flex items-center justify-end gap-1 pt-1 border-t border-gray-100 dark:border-slate-700">
                                    <button type="button" class="text-gray-400 hover:text-primary-600 px-1" title="Modifier"
                                            onclick="document.getElementById('table-edit-{{ $table->id }}').classList.toggle('hidden')">✏️</button>
                                    <form method="POST" action="{{ route('dashboard.restaurant.tables.toggle', $table) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-gray-400 hover:text-amber-600 px-1" title="{{ $table->active ? 'Désactiver' : 'Activer' }}">
                                            {{ $table->active ? '⏸' : '▶' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('dashboard.restaurant.tables.destroy', $table) }}"
                                          data-confirm="Supprimer la table {{ $table->nom }} ?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-gray-400 hover:text-red-600 px-1" title="Supprimer">🗑</button>
                                    </form>
                                </div>

                                <form id="table-edit-{{ $table->id }}" method="POST"
                                      action="{{ route('dashboard.restaurant.tables.update', $table) }}"
                                      class="hidden space-y-2 pt-2 border-t border-gray-100 dark:border-slate-700">
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="nom" value="{{ $table->nom }}" required maxlength="30"
                                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <select name="zone" class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                        @foreach(\App\Models\RestaurantTable::ZONES as $code => $label)
                                            <option value="{{ $code }}" @selected($table->zone === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="capacite" value="{{ $table->capacite }}" min="1" max="50"
                                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <button type="submit" class="btn-primary w-full text-xs py-1.5">Enregistrer</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="card p-8 text-center space-y-3">
                <p class="text-sm text-gray-500 dark:text-slate-400">Aucune table pour le moment.</p>
                @if(in_array(auth()->user()->role, ['admin', 'gerant'], true))
                    <p class="text-xs text-gray-400 dark:text-slate-500">Créez votre première table ci-dessous.</p>
                @else
                    <p class="text-xs text-gray-400 dark:text-slate-500">Demandez à un gérant de configurer la salle.</p>
                @endif
            </div>
        @endforelse

        @if(in_array(auth()->user()->role, ['admin', 'gerant'], true))
            <div id="nouvelle-table" class="card p-5 space-y-3">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Ajouter une table</h2>
                <form method="POST" action="{{ route('dashboard.restaurant.tables.store') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-2 items-end">
                    @csrf
                    <div>
                        <label class="form-label text-xs">Nom *</label>
                        <input id="table-nom" type="text" name="nom" required maxlength="30" placeholder="T1, Terrasse 2…"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label text-xs">Zone</label>
                        <select name="zone" class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            @foreach(\App\Models\RestaurantTable::ZONES as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label text-xs">Capacité</label>
                        <input type="number" name="capacite" value="2" min="1" max="50"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <button type="submit" class="btn-primary">Ajouter</button>
                </form>
            </div>
        @endif
    </div>
</x-dashboard-layout>
