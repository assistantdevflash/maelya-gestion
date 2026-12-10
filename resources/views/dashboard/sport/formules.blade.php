<x-dashboard-layout>
    @php
        $typeDemande = request('type');
        // Une seule « Séance à l'unité » : on ne la propose plus à la création.
        $typeDemande = $typeDemande === 'seance' && $seanceExistante ? null : $typeDemande;
    @endphp
    <div class="space-y-5" x-data="{ creation: {{ $errors->any() || $typeDemande ? 'true' : 'false' }} }">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Formules</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Séances, abonnements et accès aux cours proposés au comptoir.</p>
            </div>
            <div class="flex items-center gap-2 flex-nowrap">
                <button type="button" @click="creation = !creation"
                        class="btn-primary text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap"
                        title="Nouvelle formule" aria-label="Nouvelle formule">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <span>Nouvelle formule</span>
                </button>
            </div>
        </div>

        @if($errors->any())
            <div class="alert-error">
                <ul class="list-disc list-inside text-sm space-y-1">
                    @foreach($errors->all() as $erreur)<li>{{ $erreur }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div x-show="creation" x-cloak class="card p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Ajouter une formule</h2>
            <form method="POST" action="{{ route('dashboard.sport.formules.store') }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                @csrf
                <div class="sm:col-span-2">
                    <label class="form-label" for="f-nom">Nom *</label>
                    <input id="f-nom" name="nom" value="{{ old('nom') }}" required placeholder="Abonnement mensuel"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="f-type">Type *</label>
                    <select id="f-type" name="type" required class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        @foreach(\App\Models\SportFormule::TYPES as $code => $libelle)
                            <option value="{{ $code }}" @selected(old('type', $typeDemande) === $code)
                                    @if($code === 'seance' && $seanceExistante) disabled @endif>
                                {{ $libelle }}{{ $code === 'seance' && $seanceExistante ? ' — déjà configurée' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-3 -mt-1">
                    <p class="text-[11px] text-gray-500 dark:text-slate-400">
                        Une seule formule « Séance à l’unité » par établissement : c’est elle qui fixe le prix
                        d’une entrée ou d’une séance de cours non couverte.
                        @if($seanceExistante)
                            Elle existe déjà (« {{ $seanceExistante->nom }} ») : modifiez-la ci-dessous au lieu d’en créer une autre.
                        @endif
                    </p>
                </div>
                <div>
                    <label class="form-label" for="f-prix">Prix (FCFA) *</label>
                    <input id="f-prix" type="number" name="prix" min="0" value="{{ old('prix', 0) }}" required
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="f-duree">Durée (jours)</label>
                    <input id="f-duree" type="number" name="duree_jours" min="1" value="{{ old('duree_jours', $typeDemande === 'seance' ? 1 : 30) }}" placeholder="30"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="f-seances">Séances incluses</label>
                    <input id="f-seances" type="number" name="nb_seances" min="1" value="{{ old('nb_seances') }}" placeholder="Vide = illimité"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-slate-200">
                        <input type="checkbox" name="acces_cours" value="1" @checked(old('acces_cours')) class="rounded"> Accès aux cours collectifs
                    </label>
                </div>
                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-slate-200">
                        <input type="checkbox" name="actif" value="1" checked class="rounded"> Proposée au comptoir
                    </label>
                </div>
                <div class="sm:col-span-3 flex items-center gap-2">
                    <button type="submit" class="btn-primary">Enregistrer</button>
                    <button type="button" @click="creation = false" class="btn-secondary">Annuler</button>
                </div>
            </form>
        </div>

        @if($seancesActives->count() > 1)
            <div class="alert-warning">
                <p class="text-sm">
                    {{ $seancesActives->count() }} formules « Séance à l’unité » sont actives : seule la
                    <strong>moins chère</strong>
                    ({{ number_format($tarifUnitaire->prix, 0, ',', ' ') }} F · {{ $tarifUnitaire->nom }})
                    est appliquée au comptoir. Retirez ou supprimez les autres pour éviter toute ambiguïté.
                </p>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($formules as $formule)
                    <div class="p-4" x-data="{ edition: false }">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white break-words">
                                    {{ $formule->nom }}
                                    <span class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-primary-600 dark:text-primary-400">{{ $formule->libelle_type }}</span>
                                    @unless($formule->actif)
                                        <span class="ml-1 text-[10px] font-semibold uppercase text-gray-400">Retirée</span>
                                    @endunless
                                    @if($tarifUnitaire && $formule->is($tarifUnitaire))
                                        <span class="ml-1 rounded-full bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300"
                                              title="C’est ce prix qui est utilisé au comptoir pour une entrée ou une séance de cours non couverte.">
                                            Tarif appliqué
                                        </span>
                                    @endif
                                </p>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                    {{ number_format($formule->prix, 0, ',', ' ') }} F · {{ $formule->libelle_duree }} · {{ $formule->libelle_seances }}
                                    @if($formule->acces_cours) · cours inclus @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="edition = !edition" class="text-xs text-primary-600 dark:text-primary-400 hover:underline">Modifier</button>
                                <form method="POST" action="{{ route('dashboard.sport.formules.toggle', $formule) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="text-xs text-gray-500 dark:text-slate-400 hover:underline">
                                        {{ $formule->actif ? 'Retirer' : 'Proposer' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('dashboard.sport.formules.destroy', $formule) }}"
                                      data-confirm="Supprimer la formule « {{ $formule->nom }} » ?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs text-red-500 hover:underline">Supprimer</button>
                                </form>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('dashboard.sport.formules.update', $formule) }}" x-show="edition" x-cloak
                              class="mt-3 grid gap-2 sm:grid-cols-5 border-t border-gray-100 dark:border-slate-700 pt-3">
                            @csrf
                            @method('PUT')
                            <input name="nom" value="{{ $formule->nom }}" required class="form-input text-sm sm:col-span-2 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <select name="type" class="form-select text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                @foreach(\App\Models\SportFormule::TYPES as $code => $libelle)
                                    <option value="{{ $code }}" @selected($formule->type === $code)
                                            @if($code === 'seance' && $seanceExistante && $seanceExistante->getKey() !== $formule->getKey()) disabled @endif>
                                        {{ $libelle }}{{ $code === 'seance' && $seanceExistante && $seanceExistante->getKey() !== $formule->getKey() ? ' — déjà configurée' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="number" name="prix" value="{{ $formule->prix }}" min="0" required class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <input type="number" name="duree_jours" value="{{ $formule->duree_jours }}" min="1" placeholder="Durée" class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <input type="number" name="nb_seances" value="{{ $formule->nb_seances }}" min="1" placeholder="Séances" class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <label class="flex items-center gap-2 text-xs text-gray-700 dark:text-slate-200">
                                <input type="checkbox" name="acces_cours" value="1" @checked($formule->acces_cours) class="rounded"> Cours
                            </label>
                            <label class="flex items-center gap-2 text-xs text-gray-700 dark:text-slate-200">
                                <input type="checkbox" name="actif" value="1" @checked($formule->actif) class="rounded"> Active
                            </label>
                            <button type="submit" class="btn-primary text-sm">Enregistrer</button>
                        </form>
                    </div>
                @empty
                    <p class="p-6 text-center text-sm text-gray-500 dark:text-slate-400">Aucune formule : commencez par une séance à l’unité et un abonnement mensuel.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-dashboard-layout>
