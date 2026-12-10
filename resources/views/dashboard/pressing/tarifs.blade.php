<x-dashboard-layout>
    @php
        $baseUrl = url('dashboard/pressing/tarifs');
        $categoriesUrl = url('dashboard/pressing/categories-tarif');
        $categoriesActives = $categoriesTarif->where('actif', true)->values();
    @endphp

    <div class="max-w-5xl mx-auto space-y-5"
         x-data="pressingTarifsPage(
             @js($baseUrl),
             @js($categoriesUrl),
             @js($categoriesActives->map(fn ($c) => ['id' => $c->id, 'nom' => $c->nom])->values())
         )">
        {{-- En-tête --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
                <a href="{{ route('dashboard.pressing.depots.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div>
                    <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Tarifs pressing</h1>
                    <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Prix des pièces, par catégorie de prestation.</p>
                </div>
            </div>
            <button type="button" @click="ouvrirCreation()"
                    title="Nouveau tarif" aria-label="Nouveau tarif"
                    class="btn-primary group !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                <span class="hidden sm:inline">Nouveau tarif</span>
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
                <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">Aucun tarif enregistré</p>
                <p class="text-xs text-amber-700 dark:text-amber-400 mt-1">
                    Ajoutez votre premier tarif : la catégorie « {{ config('modules-metier.pressing.categorie_prestation', 'Pressing') }} » sera créée automatiquement.
                </p>
            </div>
        @endif

        {{-- Formulaire de création (masqué par défaut) --}}
        <div x-show="creation" x-cloak x-transition.origin.top
             class="card p-5 space-y-4 ring-2 ring-primary-200 dark:ring-primary-500/30">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Nouveau tarif</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                        Le prix de base sert de tarif par défaut ; chaque catégorie de prestation peut avoir son propre prix.
                    </p>
                </div>
                <button type="button" @click="fermerCreation()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" title="Fermer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('dashboard.pressing.tarifs.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-3">
                        <label class="form-label">Désignation *</label>
                        <input type="text" name="nom" required maxlength="150" value="{{ old('nom') }}"
                               placeholder="Ex : Chemise, Pantalon, Couette…"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Prix de base (FCFA) *</label>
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
                </div>

                @include('dashboard.pressing.partials.prix-categories', [
                    'categoriesTarif' => $categoriesActives,
                    'valeurs' => (array) old('prix_categories', []),
                ])

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="fermerCreation()" class="btn-ghost text-sm">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer le tarif</button>
                </div>
            </form>
        </div>

        {{-- Catégories de prestation --}}
        <div class="card p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Catégories de prestation</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                        Lavage, séchage, repassage, détachage… Chaque service porte un prix par défaut,
                        appliqué au dépôt quand la pièce n'utilise pas de tarif du catalogue.
                    </p>
                </div>
                @if($categoriesTarif->isEmpty())
                    <form method="POST" action="{{ route('dashboard.pressing.categories-tarif.defaut') }}">
                        @csrf
                        <button type="submit" class="btn-secondary text-sm">Créer les catégories standard</button>
                    </form>
                @endif
            </div>

            @if($categoriesTarif->isNotEmpty())
                <div class="flex flex-wrap gap-2">
                    @foreach($categoriesTarif as $cat)
                        <div class="inline-flex items-center gap-1 rounded-full border pl-3 pr-1 py-1 text-xs
                                    {{ $cat->actif ? 'border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-800' : 'border-dashed border-gray-300 dark:border-slate-600 opacity-60' }}">
                            <span class="font-medium text-gray-700 dark:text-slate-200">{{ $cat->nom }}</span>
                            <span class="text-gray-400 dark:text-slate-500">
                                {{ $cat->prix > 0 ? number_format($cat->prix, 0, ',', ' ').' F' : 'prix libre' }}
                            </span>
                            <button type="button" @click="renommer(@js($cat->id), @js($cat->nom), {{ (int) $cat->prix }})"
                                    class="text-gray-400 hover:text-primary-600 px-1" title="Modifier">✏️</button>
                            <form method="POST" action="{{ route('dashboard.pressing.categories-tarif.toggle', $cat) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="text-gray-400 hover:text-amber-600 px-1"
                                        title="{{ $cat->actif ? 'Désactiver' : 'Activer' }}">
                                    {{ $cat->actif ? '⏸' : '▶' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('dashboard.pressing.categories-tarif.destroy', $cat) }}"
                                  data-confirm="Supprimer la catégorie « {{ $cat->nom }} » ?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-gray-400 hover:text-red-600 px-1" title="Supprimer">🗑</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-gray-400 dark:text-slate-500">
                    Aucune catégorie : tous les tarifs utilisent leur prix de base.
                </p>
            @endif

            <template x-if="renommage !== null">
                <div class="flex flex-wrap items-end gap-2 pt-1 border-t border-gray-100 dark:border-slate-700">
                    <form method="POST" :action="categoriesUrl + '/' + renommage.id" class="flex flex-wrap items-end gap-2">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="form-label text-xs">Nom de la catégorie</label>
                            <input type="text" name="nom" required maxlength="50" x-model="renommage.nom"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <div class="w-36">
                            <label class="form-label text-xs">Prix par défaut (FCFA)</label>
                            <input type="number" name="prix" min="0" inputmode="numeric" x-model.number="renommage.prix"
                                   class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <button type="submit" class="btn-primary text-sm">Enregistrer</button>
                        <button type="button" @click="renommage = null" class="btn-ghost text-sm">Annuler</button>
                    </form>
                </div>
            </template>

            <form method="POST" action="{{ route('dashboard.pressing.categories-tarif.store') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="flex-1 min-w-[180px]">
                    <label class="form-label text-xs">Ajouter une catégorie</label>
                    <input type="text" name="nom" required maxlength="50" placeholder="Ex : Nettoyage à sec, Blanchisserie…"
                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <div class="w-36">
                    <label class="form-label text-xs">Prix par défaut (FCFA)</label>
                    <input type="number" name="prix" min="0" inputmode="numeric" value="{{ old('prix') }}" placeholder="0"
                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                </div>
                <button type="submit" class="btn-secondary text-sm">Ajouter</button>
            </form>
        </div>

        {{-- Liste --}}
        <div class="card overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">
                    Tarifs existants ({{ $prestations->count() }})
                </h2>
                <p class="text-[11px] text-gray-400 dark:text-slate-500 hidden sm:block">Prix appliqué au moment du dépôt</p>
            </div>

            @if($prestations->isEmpty())
                <div class="p-10 text-center">
                    <p class="text-sm text-gray-400 dark:text-slate-500">Aucun tarif pour le moment.</p>
                    <button type="button" @click="ouvrirCreation()" class="btn-secondary text-sm mt-3">Créer le premier tarif</button>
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
                                        @if($prestation->pressingPrix->isNotEmpty())
                                            · {{ $prestation->pressingPrix->count() }} prix par catégorie
                                        @endif
                                        @if($prestation->duree) · {{ $prestation->duree }} min @endif
                                    </p>
                                </div>
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $prestation->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                    {{ $prestation->actif ? 'Actif' : 'Inactif' }}
                                </span>
                            </div>
                            @include('dashboard.pressing.partials.tarif-actions', ['prestation' => $prestation])
                        </div>
                    @endforeach
                </div>

                {{-- Desktop --}}
                <div class="hidden sm:block overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-slate-800/60">
                            <tr class="text-left text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">
                                <th class="px-4 py-3">Désignation</th>
                                <th class="px-4 py-3 text-right">Prix de base</th>
                                <th class="px-4 py-3 text-center">Grille prestation</th>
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
                                <td class="px-4 py-3 text-center">
                                    @if($prestation->pressingPrix->isEmpty())
                                        <span class="text-[11px] text-gray-400 dark:text-slate-500">prix unique</span>
                                    @else
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300">
                                            {{ $prestation->pressingPrix->count() }} prix
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center text-gray-600 dark:text-slate-300">{{ $prestation->duree ? $prestation->duree.' min' : '—' }}</td>
                                <td class="px-4 py-3 text-gray-500 dark:text-slate-400 max-w-[220px] truncate">{{ $prestation->description ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $prestation->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                        {{ $prestation->actif ? 'Actif' : 'Inactif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    @include('dashboard.pressing.partials.tarif-actions', ['prestation' => $prestation, 'compact' => true])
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
             class="fixed inset-0 z-50 flex items-start justify-center pt-[8vh] px-4 overflow-y-auto"
             style="background: rgba(0,0,0,0.5);" @keydown.escape.window="edition = null">
            <template x-if="edition !== null">
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden my-8" @click.stop>
                    <div class="flex items-start justify-between gap-3 px-5 py-4 border-b border-gray-100 dark:border-slate-700">
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Modifier le tarif</h2>
                            <p class="text-xs text-gray-400 dark:text-slate-500 mt-0.5">Les nouveaux prix s'appliquent aux prochains dépôts.</p>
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
                                <label class="form-label">Prix de base (FCFA) *</label>
                                <input type="number" name="prix" required min="0" x-model.number="edition.prix"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label">Durée indicative (minutes)</label>
                                <input type="number" name="duree" min="0" max="480" x-model="edition.duree"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>

                        <template x-if="categories.length > 0">
                            <div class="rounded-xl border border-gray-200 dark:border-slate-600 overflow-hidden">
                                <div class="px-3 py-2 bg-gray-50 dark:bg-slate-800/60 border-b border-gray-100 dark:border-slate-700">
                                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-slate-400">Prix par catégorie de prestation</p>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 p-3">
                                    <template x-for="categorie in categories" :key="categorie.id">
                                        <div>
                                            <label class="block text-[11px] font-medium text-gray-500 dark:text-slate-400 mb-1 truncate" x-text="categorie.nom"></label>
                                            <input type="number" min="0" inputmode="numeric"
                                                   :name="'prix_categories[' + categorie.id + ']'"
                                                   x-model="edition.prix_categories[categorie.id]"
                                                   placeholder="Prix de base"
                                                   class="form-input text-sm dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <div>
                            <label class="form-label">Description</label>
                            <input type="text" name="description" maxlength="500" x-model="edition.description"
                                   class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                        </div>

                        <p class="text-[11px] text-gray-400 dark:text-slate-500">
                            Laisser un prix vide : la catégorie utilise le prix de base.
                        </p>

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
        function pressingTarifsPage(baseUrl, categoriesUrl, categories) {
            return {
                baseUrl,
                categoriesUrl,
                categories,
                renommage: null,
                creation: {{ $errors->any() ? 'true' : 'false' }},
                edition: null,
                ouvrirCreation() {
                    this.creation = true;
                    this.$nextTick(() => this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },
                fermerCreation() {
                    this.creation = false;
                },
                renommer(id, nom, prix) {
                    this.renommage = { id, nom, prix };
                },
                ouvrirEdition(tarif) {
                    this.edition = { ...tarif, prix_categories: { ...(tarif.prix_categories || {}) } };
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
