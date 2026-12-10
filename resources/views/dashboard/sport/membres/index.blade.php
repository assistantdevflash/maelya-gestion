<x-dashboard-layout>
    <div class="space-y-5" x-data="{ creation: {{ $errors->any() ? 'true' : 'false' }} }">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Membres</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">{{ $membres->total() }} fiche(s) — inscription, formules et historique.</p>
            </div>
            <div class="flex items-center gap-2 flex-nowrap">
                <button type="button" @click="creation = !creation"
                        class="btn-primary group text-xs sm:text-sm !px-3 sm:!px-4 min-h-[2.5rem] whitespace-nowrap"
                        title="Nouveau membre" aria-label="Nouveau membre">
                    <svg class="w-4 h-4 transition-transform" :class="creation ? 'rotate-45' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    <span>Nouveau membre</span>
                </button>
            </div>
        </div>

        @if($errors->any())
            <div class="alert-error">
                <ul class="list-disc list-inside text-sm space-y-1">
                    @foreach($errors->all() as $erreur)
                        <li>{{ $erreur }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Création rapide au comptoir --}}
        <div x-show="creation" x-cloak class="card p-4 sm:p-5">
            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Inscrire un membre</h2>
            <p class="text-xs text-gray-500 dark:text-slate-400 mt-1">Si le téléphone correspond à un client existant, la fiche est rattachée à ce client.</p>

            <form method="POST" action="{{ route('dashboard.sport.membres.store') }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                @csrf
                <div>
                    <label class="form-label" for="m-prenom">Prénom *</label>
                    <input id="m-prenom" name="prenom" value="{{ old('prenom') }}" required
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="m-nom">Nom</label>
                    <input id="m-nom" name="nom" value="{{ old('nom') }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="m-tel">Téléphone *</label>
                    <input id="m-tel" name="telephone" value="{{ old('telephone') }}" inputmode="tel" required
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="m-email">E-mail</label>
                    <input id="m-email" type="email" name="email" value="{{ old('email') }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="m-objectif">Objectif</label>
                    <select id="m-objectif" name="objectif" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <option value="">—</option>
                        @foreach(\App\Models\SportMembre::OBJECTIFS as $code => $libelle)
                            <option value="{{ $code }}" @selected(old('objectif') === $code)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="m-niveau">Niveau</label>
                    <select id="m-niveau" name="niveau" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <option value="">—</option>
                        @foreach(\App\Models\SportMembre::NIVEAUX as $code => $libelle)
                            <option value="{{ $code }}" @selected(old('niveau') === $code)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="m-date">Date d’inscription</label>
                    <input id="m-date" type="date" name="date_inscription" value="{{ old('date_inscription', now()->toDateString()) }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="m-urg-nom">Contact d’urgence</label>
                    <input id="m-urg-nom" name="contact_urgence_nom" value="{{ old('contact_urgence_nom') }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div>
                    <label class="form-label" for="m-urg-tel">Téléphone d’urgence</label>
                    <input id="m-urg-tel" name="contact_urgence_telephone" value="{{ old('contact_urgence_telephone') }}" inputmode="tel"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div class="sm:col-span-3">
                    <label class="form-label" for="m-notes">Notes</label>
                    <textarea id="m-notes" name="notes" rows="2" class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">{{ old('notes') }}</textarea>
                </div>
                <div class="sm:col-span-3 flex items-center gap-2">
                    <button type="submit" class="btn-primary">Enregistrer le membre</button>
                    <button type="button" @click="creation = false" class="btn-secondary">Annuler</button>
                </div>
            </form>
        </div>

        <form method="GET" action="{{ route('dashboard.sport.membres.index') }}" class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                </svg>
                <input type="search" name="q" value="{{ $recherche }}" placeholder="Nom, téléphone, n° de membre…"
                       class="form-input pl-9 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            </div>
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="">Tous</option>
                <option value="actifs" @selected($statut === 'actifs')>Actifs</option>
                <option value="inactifs" @selected($statut === 'inactifs')>Archivés</option>
            </select>
            <button type="submit" class="btn-primary">Filtrer</button>
        </form>

        <div class="card overflow-hidden">
            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($membres as $membre)
                    <a href="{{ route('dashboard.sport.membres.show', $membre) }}" class="block p-4 hover:bg-gray-50 dark:hover:bg-slate-700/40">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-900 dark:text-white break-words">{{ $membre->nom_complet }}</p>
                                <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                    {{ $membre->numero }} · {{ $membre->client?->telephone ?? 'sans téléphone' }}
                                </p>
                            </div>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full shrink-0
                                {{ $membre->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' }}">
                                {{ $membre->actif ? 'Actif' : 'Archivé' }}
                            </span>
                        </div>
                        <p class="mt-1 text-[11px] text-gray-500 dark:text-slate-400">
                            Inscrit le {{ $membre->date_inscription?->format('d/m/Y') }}
                            @if($membre->libelle_objectif) · {{ $membre->libelle_objectif }} @endif
                        </p>
                    </a>
                @empty
                    <p class="p-6 text-center text-sm text-gray-500 dark:text-slate-400">Aucun membre pour l’instant.</p>
                @endforelse
            </div>

            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-700/40 text-left text-xs uppercase tracking-wider text-gray-500 dark:text-slate-300">
                        <tr>
                            <th class="px-4 py-3">N°</th>
                            <th class="px-4 py-3">Membre</th>
                            <th class="px-4 py-3">Téléphone</th>
                            <th class="px-4 py-3">Inscrit le</th>
                            <th class="px-4 py-3">Objectif</th>
                            <th class="px-4 py-3">Statut</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($membres as $membre)
                            <tr>
                                <td class="px-4 py-3 whitespace-nowrap font-mono text-xs">{{ $membre->numero }}</td>
                                <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $membre->nom_complet }}</td>
                                <td class="px-4 py-3">{{ $membre->client?->telephone ?? '—' }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $membre->date_inscription?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">{{ $membre->libelle_objectif ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold
                                        {{ $membre->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' }}">
                                        {{ $membre->actif ? 'Actif' : 'Archivé' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('dashboard.sport.membres.show', $membre) }}" class="text-primary-600 dark:text-primary-400 hover:underline text-xs font-medium">Fiche</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500 dark:text-slate-400">Aucun membre pour l’instant.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $membres->links() }}</div>
    </div>
</x-dashboard-layout>
