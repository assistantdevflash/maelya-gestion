<x-dashboard-layout>
    @php
        $baseUrl = url('dashboard/lavage/formules');
    @endphp

    <div class="max-w-5xl mx-auto space-y-5" x-data="formulesPage(@js($baseUrl))">
        {{-- En-tête --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
                <a href="{{ route('dashboard.lavage.passages.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div>
                    <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Formules de lavage</h1>
                    <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Prix des formules proposées au comptoir.</p>
                </div>
            </div>
            <button type="button" @click="ouvrirCreation()" class="btn-primary group">
                <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                Nouvelle formule
            </button>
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

        @if(!$categorie)
            <div class="rounded-xl border border-amber-200 bg-amber-50 dark:border-amber-800/40 dark:bg-amber-950/30 px-4 py-3">
                <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">Aucune formule enregistrée</p>
                <p class="text-xs text-amber-700 dark:text-amber-400 mt-1">
                    Ajoutez votre première formule : la catégorie « {{ config('modules-metier.lavage_auto.categorie_prestation', 'Lavage auto') }} » sera créée automatiquement.
                </p>
            </div>
        @endif

        {{-- Formulaire de création (masqué par défaut) --}}
        <div x-show="creation" x-cloak x-transition.origin.top
             class="card p-5 space-y-4 ring-2 ring-primary-200 dark:ring-primary-500/30">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Nouvelle formule</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">Elle sera proposée immédiatement à la caisse des lavages.</p>
                </div>
                <button type="button" @click="fermerCreation()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" title="Fermer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('dashboard.lavage.formules.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                @csrf
                <div class="sm:col-span-3">
                    <label class="form-label">Désignation *</label>
                    <input type="text" name="nom" required maxlength="150" value="{{ old('nom') }}"
                           placeholder="Ex : Lavage extérieur + intérieur"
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
                <div>
                    <label class="form-label">Description</label>
                    <input type="text" name="description" maxlength="500" value="{{ old('description') }}"
                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div class="sm:col-span-3 flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="fermerCreation()" class="btn-ghost text-sm">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer la formule</button>
                </div>
            </form>
        </div>

        {{-- Liste --}}
        <div class="card overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">
                    Formules existantes ({{ $prestations->count() }})
                </h2>
                <p class="text-[11px] text-gray-400 dark:text-slate-500 hidden sm:block">Prix appliqué au moment du lavage</p>
            </div>

            @if($prestations->isEmpty())
                <div class="p-10 text-center">
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucune formule pour le moment.</p>
                    <button type="button" @click="ouvrirCreation()" class="btn-secondary text-sm mt-3">Créer la première formule</button>
                </div>
            @else
                {{-- Mobile --}}
                <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                    @foreach($prestations as $prestation)
                        <div class="p-4 space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold text-sm text-gray-900 dark:text-white">{{ $prestation->nom }}</p>
                                    <p class="text-xs text-gray-500 dark:text-slate-400">
                                        {{ number_format($prestation->prix, 0, ',', ' ') }} F
                                        @if($prestation->duree) · {{ $prestation->duree }} min @endif
                                    </p>
                                </div>
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $prestation->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                    {{ $prestation->actif ? 'Active' : 'Inactive' }}
                                </span>
                            </div>
                            @include('dashboard.lavage.partials.formule-actions', ['prestation' => $prestation])
                        </div>
                    @endforeach
                </div>

                {{-- Desktop --}}
                <div class="hidden sm:block overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-slate-800/60">
                            <tr class="text-left text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">
                                <th class="px-4 py-3">Désignation</th>
                                <th class="px-4 py-3 text-right">Prix</th>
                                <th class="px-4 py-3 text-center">Durée</th>
                                <th class="px-4 py-3">Description</th>
                                <th class="px-4 py-3">Statut</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                            @foreach($prestations as $prestation)
                            <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/40 transition">
                                <td class="px-4 py-3 font-semibold text-gray-900 dark:text-white">{{ $prestation->nom }}</td>
                                <td class="px-4 py-3 text-right font-medium text-gray-900 dark:text-white">{{ number_format($prestation->prix, 0, ',', ' ') }} F</td>
                                <td class="px-4 py-3 text-center text-gray-600 dark:text-slate-300">{{ $prestation->duree ? $prestation->duree.' min' : '—' }}</td>
                                <td class="px-4 py-3 text-gray-500 dark:text-slate-400 max-w-[240px] truncate">{{ $prestation->description ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $prestation->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                        {{ $prestation->actif ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    @include('dashboard.lavage.partials.formule-actions', ['prestation' => $prestation, 'compact' => true])
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Modale de modification --}}
        <div x-show="edition !== null" x-cloak x-transition.opacity
             class="fixed inset-0 z-50 flex items-start justify-center pt-[12vh] px-4"
             style="background: rgba(0,0,0,0.5);" @keydown.escape.window="edition = null">
            <template x-if="edition !== null">
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden" @click.stop>
                    <div class="flex items-start justify-between gap-3 px-5 py-4 border-b border-gray-100 dark:border-slate-700">
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Modifier la formule</h2>
                            <p class="text-xs text-gray-400 dark:text-slate-500 mt-0.5">Le nouveau prix s'appliquera aux prochains lavages.</p>
                        </div>
                        <button type="button" @click="edition = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" title="Fermer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" :action="baseUrl + '/' + edition.id" class="p-5 space-y-3">
                        @csrf
                        @method('PUT')

                        <div>
                            <label class="form-label">Désignation *</label>
                            <input type="text" name="nom" required maxlength="150" x-model="edition.nom"
                                   class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">Prix (FCFA) *</label>
                                <input type="number" name="prix" required min="0" x-model.number="edition.prix"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label">Durée indicative (minutes)</label>
                                <input type="number" name="duree" min="0" max="480" x-model="edition.duree"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>
                        <div>
                            <label class="form-label">Description</label>
                            <input type="text" name="description" maxlength="500" x-model="edition.description"
                                   class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-1">
                            <button type="button" @click="edition = null" class="btn-ghost text-sm">Annuler</button>
                            <button type="submit" class="btn-primary">Enregistrer</button>
                        </div>
                    </form>
                </div>
            </template>
        </div>
    </div>

    @push('scripts')
    <script>
        function formulesPage(baseUrl) {
            return {
                baseUrl,
                creation: {{ $errors->any() ? 'true' : 'false' }},
                edition: null,
                ouvrirCreation() {
                    this.creation = true;
                    this.$nextTick(() => this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },
                fermerCreation() {
                    this.creation = false;
                },
                ouvrirEdition(formule) {
                    this.edition = { ...formule };
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
