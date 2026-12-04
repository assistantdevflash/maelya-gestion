<x-dashboard-layout>
    <div class="max-w-4xl mx-auto space-y-5">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.pressing.depots.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Tarifs pressing</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Prix des pièces et prestations proposées au dépôt.</p>
            </div>
        </div>

        @if(!$categorie)
            <div class="rounded-xl border border-amber-200 bg-amber-50 dark:border-amber-800/40 dark:bg-amber-950/30 px-4 py-3">
                <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">Aucun tarif enregistré</p>
                <p class="text-xs text-amber-700 dark:text-amber-400 mt-1">
                    Ajoutez votre premier tarif ci-dessous : la catégorie « {{ config('modules-metier.pressing.categorie_prestation', 'Pressing') }} » sera créée automatiquement.
                </p>
            </div>
        @endif

        {{-- Ajout --}}
        <div class="card p-5 space-y-3">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Ajouter un tarif</h2>
            <form method="POST" action="{{ route('dashboard.pressing.tarifs.store') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <div class="sm:col-span-2">
                    <label class="form-label">Désignation *</label>
                    <input type="text" name="nom" required maxlength="150" value="{{ old('nom') }}"
                           placeholder="Ex : Chemise — lavage + repassage"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label">Prix (FCFA) *</label>
                    <input type="number" name="prix" required min="0" value="{{ old('prix', 0) }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label">Durée indicative (minutes)</label>
                    <input type="number" name="duree" min="0" max="480" value="{{ old('duree') }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label">Description</label>
                    <input type="text" name="description" maxlength="500" value="{{ old('description') }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div class="sm:col-span-2 flex justify-end">
                    <button type="submit" class="btn-primary">Ajouter le tarif</button>
                </div>
            </form>
        </div>

        {{-- Liste --}}
        <div class="card overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-slate-700">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">
                    Tarifs existants ({{ $prestations->count() }})
                </h2>
            </div>

            @if($prestations->isEmpty())
                <div class="p-10 text-center text-gray-400 dark:text-slate-500 text-sm">
                    Aucun tarif pour le moment. Utilisez le formulaire ci-dessus.
                </div>
            @else
                <div class="divide-y divide-gray-100 dark:divide-slate-700">
                    @foreach($prestations as $prestation)
                    <div class="p-4 space-y-3">
                        <form method="POST" action="{{ route('dashboard.pressing.tarifs.update', $prestation) }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                            @csrf
                            @method('PUT')
                            <div class="sm:col-span-5">
                                <label class="form-label text-xs">Désignation</label>
                                <input type="text" name="nom" value="{{ $prestation->nom }}" required maxlength="150"
                                       class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="form-label text-xs">Prix</label>
                                <input type="number" name="prix" value="{{ $prestation->prix }}" required min="0"
                                       class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="form-label text-xs">Durée</label>
                                <input type="number" name="duree" value="{{ $prestation->duree }}" min="0" max="480"
                                       class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="form-label text-xs">Description</label>
                                <input type="text" name="description" value="{{ $prestation->description }}" maxlength="500"
                                       class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div class="sm:col-span-12 flex items-center justify-between gap-2 pt-1">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $prestation->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                        {{ $prestation->actif ? 'Actif' : 'Inactif' }}
                                    </span>
                                </div>
                                <button type="submit" class="btn-primary text-xs py-1.5 px-3">Enregistrer</button>
                            </div>
                        </form>

                        <div class="flex items-center justify-end gap-2">
                            <form method="POST" action="{{ route('dashboard.pressing.tarifs.toggle', $prestation) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-ghost text-xs">
                                    {{ $prestation->actif ? 'Désactiver' : 'Activer' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('dashboard.pressing.tarifs.destroy', $prestation) }}"
                                  onsubmit="return confirm('Supprimer ce tarif ?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-ghost text-xs text-red-600 dark:text-red-400">Supprimer</button>
                            </form>
                        </div>
                    </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-dashboard-layout>
