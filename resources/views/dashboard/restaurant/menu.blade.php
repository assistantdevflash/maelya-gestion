<x-dashboard-layout>
    <div class="max-w-5xl mx-auto space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Menu</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Sections de la carte, plats et prix.</p>
            </div>
            {{-- Deux actions maximum : boutons entiers, sur une seule ligne. --}}
            <div class="flex items-center gap-2 flex-nowrap">
                @if($sections->isEmpty())
                    <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.defaut') }}">
                        @csrf
                        <button type="submit" title="Créer les sections standard" aria-label="Créer les sections standard"
                                class="btn-secondary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7"/></svg>
                            <span>Créer les sections standard</span>
                        </button>
                    </form>
                @endif
                @if($sections->isNotEmpty())
                    <button type="button" onclick="document.getElementById('nouveau-plat').scrollIntoView({behavior:'smooth'}); document.getElementById('plat-nom').focus();"
                            title="Nouveau plat" aria-label="Nouveau plat"
                            class="btn-primary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                        <span>Nouveau plat</span>
                    </button>
                @endif
            </div>
        </div>

        @if($errors->any())
            <div class="alert-error">
                <ul class="list-disc list-inside text-sm space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Sections --}}
        <div class="card p-5 space-y-3">
            <div>
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Sections de la carte</h2>
                <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">Entrées, plats, grillades, boissons, desserts…</p>
            </div>

            @unless($carteCadree)
                <div class="rounded-xl border border-amber-200 dark:border-amber-700/50 bg-amber-50/60 dark:bg-amber-900/20 px-3 py-2">
                    <p class="text-xs text-amber-700 dark:text-amber-300">
                        La carte n'est pas encore cadrée : la commande propose <strong>tout</strong> le catalogue de
                        l'établissement. Rattachez les sections ci-dessous pour ne garder que celles du restaurant.
                    </p>
                </div>
            @endunless

            <div class="flex flex-wrap gap-2">
                @foreach($sections as $section)
                    <div class="inline-flex flex-wrap items-center gap-1.5 rounded-xl border border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-800 pl-3 pr-1.5 py-1.5 text-xs">
                        <span class="font-medium text-gray-700 dark:text-slate-200">{{ $section->nom }}</span>
                        <span class="text-gray-400 dark:text-slate-500">{{ $section->prestations->count() }}</span>

                        @if($section->module_metier === \App\Http\Controllers\Dashboard\Restaurant\RestaurantMenuController::MODULE)
                            <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.detacher', $section) }}"
                                  data-confirm="Retirer « {{ $section->nom }} » de la carte ? Les plats et la catégorie sont conservés.">
                                @csrf
                                <button type="submit"
                                        class="btn btn-ghost btn-sm !px-2 !py-1 min-h-[2rem] text-amber-700 hover:bg-amber-100 dark:text-amber-300 dark:hover:bg-amber-900/30 whitespace-nowrap"
                                        title="Retirer de la carte" aria-label="Retirer « {{ $section->nom }} » de la carte">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    Retirer de la carte
                                </button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.destroy', $section) }}"
                              data-confirm="Supprimer la section « {{ $section->nom }} » ?">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="btn btn-ghost btn-sm !px-2 !py-1 min-h-[2rem] text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-900/30 whitespace-nowrap"
                                    title="Supprimer la section" aria-label="Supprimer la section « {{ $section->nom }} »">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                                Supprimer
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.store') }}" class="flex flex-wrap items-end gap-2 pt-1 border-t border-gray-100 dark:border-slate-700">
                @csrf
                <div class="flex-1 min-w-[180px]">
                    <label class="form-label text-xs">Ajouter une section</label>
                    <input type="text" name="nom" required maxlength="50" placeholder="Ex : Grillades, Cocktails…"
                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <button type="submit" class="btn-secondary text-sm">Ajouter</button>
            </form>

            @if($sectionsDisponibles->isNotEmpty())
                <form method="POST" action="{{ route('dashboard.restaurant.menu.sections.rattacher') }}"
                      class="flex flex-wrap items-end gap-2 pt-3 border-t border-gray-100 dark:border-slate-700">
                    @csrf
                    <div class="flex-1 min-w-[220px]">
                        <label class="form-label text-xs">Rattacher une section existante</label>
                        <select name="categorie_id" required
                                class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">— Choisir dans le catalogue —</option>
                            @foreach($sectionsDisponibles as $disponible)
                                <option value="{{ $disponible->id }}">
                                    {{ $disponible->nom }}{{ $disponible->module_metier ? ' (' . $disponible->module_metier . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn-secondary text-sm">Rattacher à la carte</button>
                </form>
            @endif
        </div>

        {{-- Nouveau plat --}}
        @if($sections->isNotEmpty())
            <div id="nouveau-plat" class="card p-5 space-y-3">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Nouveau plat</h2>
                <form method="POST" action="{{ route('dashboard.restaurant.menu.plats.store') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                    @csrf
                    <div class="sm:col-span-5">
                        <label class="form-label text-xs">Désignation *</label>
                        <input id="plat-nom" type="text" name="nom" required maxlength="150" placeholder="Poulet braisé, Attiéké poisson…"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="form-label text-xs">Section *</label>
                        <select name="categorie_id" required class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            @foreach($sections as $section)
                                <option value="{{ $section->id }}">{{ $section->nom }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="form-label text-xs">Prix (FCFA) *</label>
                        <input type="number" name="prix" required min="0" value="{{ old('prix', 0) }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="form-label text-xs">Préparation (min)</label>
                        <input type="number" name="duree" min="0" max="480"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <button type="submit" class="sm:col-span-12 btn-primary">Ajouter au menu</button>
                </form>
            </div>
        @endif

        {{-- Liste groupée --}}
        @forelse($sections as $section)
            @if($section->prestations->isNotEmpty())
                <div class="card overflow-hidden">
                    <div class="px-5 py-3 bg-gray-50 dark:bg-slate-800/60 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">{{ $section->nom }}</h2>
                        <span class="text-[11px] text-gray-400 dark:text-slate-500">{{ $section->prestations->count() }} plat(s)</span>
                    </div>

                    <div class="divide-y divide-gray-100 dark:divide-slate-700">
                        @foreach($section->prestations as $plat)
                            <div class="px-5 py-3 space-y-2">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium {{ $plat->actif ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-slate-500 line-through' }}">
                                            {{ $plat->nom }}
                                        </p>
                                        @if($plat->duree || $plat->description)
                                            <p class="text-[11px] text-gray-400 dark:text-slate-500">
                                                @if($plat->duree) {{ $plat->duree }} min @endif
                                                @if($plat->duree && $plat->description) · @endif
                                                {{ $plat->description }}
                                            </p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ number_format($plat->prix, 0, ',', ' ') }} F</span>
                                        <button type="button" class="text-gray-400 hover:text-primary-600 px-1" title="Modifier"
                                                onclick="document.getElementById('plat-edit-{{ $plat->id }}').classList.toggle('hidden')">✏️</button>
                                        <form method="POST" action="{{ route('dashboard.restaurant.menu.plats.toggle', $plat) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="text-gray-400 hover:text-amber-600 px-1" title="{{ $plat->actif ? 'Désactiver' : 'Activer' }}">
                                                {{ $plat->actif ? '⏸' : '▶' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('dashboard.restaurant.menu.plats.destroy', $plat) }}"
                                              data-confirm="Supprimer « {{ $plat->nom }} » du menu ?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-gray-400 hover:text-red-600 px-1" title="Supprimer">🗑</button>
                                        </form>
                                    </div>
                                </div>

                                <form id="plat-edit-{{ $plat->id }}" method="POST"
                                      action="{{ route('dashboard.restaurant.menu.plats.update', $plat) }}"
                                      class="hidden grid grid-cols-1 sm:grid-cols-12 gap-2 items-end pt-2 border-t border-gray-100 dark:border-slate-700">
                                    @csrf
                                    @method('PUT')
                                    <div class="sm:col-span-5">
                                        <input type="text" name="nom" value="{{ $plat->nom }}" required maxlength="150"
                                               class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-3">
                                        <select name="categorie_id" class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                            @foreach($sections as $choix)
                                                <option value="{{ $choix->id }}" @selected($choix->id === $plat->categorie_id)>{{ $choix->nom }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <input type="number" name="prix" value="{{ $plat->prix }}" min="0" required
                                               class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <button type="submit" class="btn-primary w-full text-xs py-1.5">Enregistrer</button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @empty
            <div class="card p-8 text-center space-y-2">
                <p class="text-sm text-gray-500 dark:text-slate-400">Le menu est vide.</p>
                <p class="text-xs text-gray-400 dark:text-slate-500">Commencez par créer les sections standard, puis ajoutez vos plats.</p>
            </div>
        @endforelse
    </div>
</x-dashboard-layout>
