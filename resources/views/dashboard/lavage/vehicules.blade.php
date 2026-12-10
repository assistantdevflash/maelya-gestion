<x-dashboard-layout>
    @php
        $baseUrl = url('dashboard/lavage/vehicules');
    @endphp

    <div class="space-y-5"
         x-data="vehiculesPage(@js($baseUrl), @js($categories->map(fn ($c) => ['id' => $c->id, 'nom' => $c->nom, 'actif' => (bool) $c->actif])->values()))">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Véhicules</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Fiches créées au comptoir : corrigez, archivez ou supprimez.</p>
            </div>
            {{-- Icônes seules sur mobile, libellés à partir de `sm`. --}}
            <div class="flex items-center gap-2 flex-nowrap">
                <a href="{{ route('dashboard.lavage.passages.create') }}"
                   title="Nouveau lavage" aria-label="Nouveau lavage"
                   class="btn-secondary text-sm !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    <span class="hidden sm:inline">Nouveau lavage</span>
                </a>
                <button type="button" @click="ouvrirCreation()"
                        title="Nouveau véhicule" aria-label="Nouveau véhicule"
                        class="btn-primary group !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    <span class="hidden sm:inline">Nouveau véhicule</span>
                </button>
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

        {{-- Formulaire de création (masqué par défaut) --}}
        <div x-show="creation" x-cloak x-transition.origin.top
             class="card p-5 space-y-4 ring-2 ring-primary-200 dark:ring-primary-500/30">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Nouveau véhicule</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                        La fiche sera proposée automatiquement au comptoir dès que la plaque sera saisie.
                    </p>
                </div>
                <button type="button" @click="fermerCreation()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" title="Fermer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('dashboard.lavage.vehicules.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label">Plaque *</label>
                        <input type="text" name="plaque" required maxlength="20" value="{{ \App\Support\PlaqueCiv::formater(old('plaque')) }}" data-plaque
                               autocomplete="off" spellcheck="false" placeholder="Ex : AB-123-CD"
                               class="form-input uppercase dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Catégorie de véhicule</label>
                        <select name="categorie_vehicule_id" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">— Non précisée —</option>
                            @foreach($categories as $categorie)
                                <option value="{{ $categorie->id }}" @selected(old('categorie_vehicule_id') === $categorie->id)>
                                    {{ $categorie->nom }}{{ $categorie->actif ? '' : ' (inactive)' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="relative" x-data="clientPicker(@js(old('client_id')), @js($clientInitialNom))">
                        <label class="form-label">Client</label>
                        <div class="relative">
                            <input type="text" x-model="query" @input.debounce.300ms="rechercher()"
                                   @focus="open = resultats.length > 0"
                                   placeholder="Nom ou téléphone…"
                                   class="form-input pr-10 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <button type="button" x-show="selected" x-cloak @click="effacer()"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600" title="Retirer le client">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                        <input type="hidden" name="client_id" :value="selected?.id ?? ''">

                        <div x-show="open && resultats.length > 0" x-cloak x-transition
                             class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 rounded-xl shadow-lg">
                            <template x-for="client in resultats" :key="client.id">
                                <button type="button" @click="choisir(client)"
                                        class="w-full text-left px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-slate-700 transition">
                                    <span class="block text-sm font-medium text-gray-900 dark:text-white" x-text="client.nom"></span>
                                    <span class="block text-xs text-gray-400" x-text="client.telephone || '—'"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div>
                        <label class="form-label">Marque</label>
                        <input type="text" name="marque" maxlength="50" value="{{ old('marque') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Modèle</label>
                        <input type="text" name="modele" maxlength="50" value="{{ old('modele') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Couleur</label>
                        <input type="text" name="couleur" maxlength="30" value="{{ old('couleur') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" maxlength="1000" value="{{ old('notes') }}"
                               placeholder="Rayures, consignes…"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="fermerCreation()" class="btn-ghost text-sm">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer le véhicule</button>
                </div>
            </form>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $cartes = [
                    ['label' => 'Véhicules suivis', 'valeur' => $stats['total']],
                    ['label' => 'Actifs', 'valeur' => $stats['actifs']],
                    ['label' => 'Avec carnet actif', 'valeur' => $stats['avec_carnet']],
                    ['label' => 'Sans client rattaché', 'valeur' => $stats['sans_client']],
                ];
            @endphp
            @foreach($cartes as $carte)
            <div class="card p-4">
                <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                <p class="text-xl font-bold text-gray-900 dark:text-white leading-tight mt-1">{{ $carte['valeur'] }}</p>
            </div>
            @endforeach
        </div>

        <form method="GET" action="{{ route('dashboard.lavage.vehicules.index') }}" class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                </svg>
                <input type="text" name="q" value="{{ $search }}" placeholder="Plaque, marque, modèle…"
                       class="form-input pl-9 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            </div>
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="">Tous</option>
                <option value="actif" @selected($statut === 'actif')>Actifs</option>
                <option value="inactif" @selected($statut === 'inactif')>Archivés</option>
            </select>
            <button type="submit" class="btn-primary">Filtrer</button>
            @if($search || $statut)
                <a href="{{ route('dashboard.lavage.vehicules.index') }}" class="btn-secondary">Réinitialiser</a>
            @endif
        </form>

        <div class="card overflow-hidden">
            {{-- Mobile --}}
            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($vehicules as $vehicule)
                    <div class="p-4 space-y-2 {{ $vehicule->actif ? '' : 'opacity-70' }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-sm text-gray-900 dark:text-white">{{ $vehicule->plaque_formatee }}</p>
                                <p class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                    {{ $vehicule->description }} · {{ $vehicule->client?->nom_affichage ?? 'Sans client' }}
                                </p>
                            </div>
                            @unless($vehicule->actif)
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400">Archivé</span>
                            @endunless
                        </div>
                        <p class="text-[11px] text-gray-400 dark:text-slate-500">
                            {{ $vehicule->passages_count }} lavage(s)
                            @if($vehicule->dernier_passage_le) · dernier {{ \Illuminate\Support\Carbon::parse($vehicule->dernier_passage_le)->format('d/m/Y') }} @endif
                            @if($vehicule->abonnements_count) · {{ $vehicule->abonnements_count }} carnet(s) @endif
                        </p>
                        @include('dashboard.lavage.partials.vehicule-actions', ['vehicule' => $vehicule])
                    </div>
                @empty
                    <div class="p-10 text-center">
                        <p class="text-sm text-gray-400 dark:text-slate-500">Aucun véhicule enregistré.</p>
                        <button type="button" @click="ouvrirCreation()" class="btn-secondary text-sm mt-3">Créer la première fiche</button>
                    </div>
                @endforelse
            </div>

            {{-- Desktop --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-800/60">
                        <tr class="text-left text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">
                            <th class="px-4 py-3">Véhicule</th>
                            <th class="px-4 py-3">Catégorie</th>
                            <th class="px-4 py-3">Client</th>
                            <th class="px-4 py-3 text-center">Lavages</th>
                            <th class="px-4 py-3">Dernier passage</th>
                            <th class="px-4 py-3 text-center">Carnets</th>
                            <th class="px-4 py-3">Statut</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($vehicules as $vehicule)
                        <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/40 transition {{ $vehicule->actif ? '' : 'opacity-70' }}">
                            <td class="px-4 py-3">
                                <p class="font-semibold text-gray-900 dark:text-white">{{ $vehicule->plaque_formatee }}</p>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $vehicule->description }}</p>
                            </td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $vehicule->categorie_label }}</td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $vehicule->client?->nom_affichage ?? '—' }}</td>
                            <td class="px-4 py-3 text-center font-medium text-gray-900 dark:text-white">{{ $vehicule->passages_count }}</td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">
                                {{ $vehicule->dernier_passage_le ? \Illuminate\Support\Carbon::parse($vehicule->dernier_passage_le)->format('d/m/Y') : '—' }}
                            </td>
                            <td class="px-4 py-3 text-center text-gray-600 dark:text-slate-300">{{ $vehicule->abonnements_count }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $vehicule->actif ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                    {{ $vehicule->actif ? 'Actif' : 'Archivé' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                @include('dashboard.lavage.partials.vehicule-actions', ['vehicule' => $vehicule, 'compact' => true])
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-sm text-gray-400 dark:text-slate-500">Aucun véhicule enregistré.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $vehicules->links() }}</div>

        {{-- Modale de modification --}}
        <div x-show="edition !== null" x-cloak x-transition.opacity
             class="fixed inset-0 z-50 flex items-start justify-center pt-[8vh] px-4 overflow-y-auto"
             style="background: rgba(0,0,0,0.5);" @keydown.escape.window="edition = null">
            <template x-if="edition !== null">
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden my-8" @click.stop>
                    <div class="flex items-start justify-between gap-3 px-5 py-4 border-b border-gray-100 dark:border-slate-700">
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Modifier la fiche</h2>
                            <p class="text-xs text-gray-400 dark:text-slate-500 mt-0.5">Le véhicule garde son historique de lavages.</p>
                        </div>
                        <button type="button" @click="edition = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" title="Fermer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" :action="baseUrl + '/' + edition.id" class="p-5 space-y-3">
                        @csrf
                        @method('PUT')

                        <div>
                            <label class="form-label">Plaque *</label>
                            <input type="text" name="plaque" required maxlength="20" x-model="edition.plaque" data-plaque
                                   autocomplete="off" spellcheck="false"
                                   class="form-input uppercase dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">Catégorie</label>
                                <select name="categorie_vehicule_id" x-model="edition.categorie_vehicule_id"
                                        class="form-select dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                                    <option value="">— Non précisée —</option>
                                    <template x-for="categorie in categories" :key="categorie.id">
                                        <option :value="categorie.id" x-text="categorie.nom + (categorie.actif ? '' : ' (inactive)')"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="relative" x-data="clientPicker(edition.client_id, edition.client_nom)">
                                <label class="form-label">Client</label>
                                <div class="relative">
                                    <input type="text" x-model="query" @input.debounce.300ms="rechercher()"
                                           @focus="open = resultats.length > 0"
                                           placeholder="Nom ou téléphone…"
                                           class="form-input pr-10 dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                                    <button type="button" x-show="selected" x-cloak @click="effacer()"
                                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600" title="Retirer le client">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>
                                <input type="hidden" name="client_id" :value="selected?.id ?? ''">

                                <div x-show="open && resultats.length > 0" x-cloak x-transition
                                     class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 rounded-xl shadow-lg">
                                    <template x-for="client in resultats" :key="client.id">
                                        <button type="button" @click="choisir(client)"
                                                class="w-full text-left px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-slate-700 transition">
                                            <span class="block text-sm font-medium text-gray-900 dark:text-white" x-text="client.nom"></span>
                                            <span class="block text-xs text-gray-400" x-text="client.telephone || '—'"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <div>
                                <label class="form-label">Marque</label>
                                <input type="text" name="marque" maxlength="50" x-model="edition.marque"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label">Modèle</label>
                                <input type="text" name="modele" maxlength="50" x-model="edition.modele"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label">Couleur</label>
                                <input type="text" name="couleur" maxlength="30" x-model="edition.couleur"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>

                        <div>
                            <label class="form-label">Notes</label>
                            <input type="text" name="notes" maxlength="1000" x-model="edition.notes"
                                   placeholder="Rayures, consignes…"
                                   class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                        </div>

                        <p class="text-[11px] text-gray-400 dark:text-slate-500">
                            Corriger la plaque ne détache pas les lavages déjà enregistrés : ils restent liés à ce véhicule.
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
        function clientPicker(initialId, initialNom) {
            return {
                query: initialNom || '',
                selected: initialId ? { id: initialId, nom: initialNom } : null,
                resultats: [],
                open: false,
                requete: 0,
                async rechercher() {
                    if (this.selected || this.query.trim().length < 2) {
                        this.resultats = [];
                        return;
                    }

                    const requete = ++this.requete;

                    const reponse = await fetch('{{ route('dashboard.lavage.clients.recherche') }}?q=' + encodeURIComponent(this.query), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    });

                    const resultats = reponse.ok ? await reponse.json() : [];

                    // Réponse obsolète ou client déjà choisi : ne pas rouvrir.
                    if (requete !== this.requete || this.selected) {
                        return;
                    }

                    this.resultats = resultats;
                    this.open = true;
                },
                choisir(client) {
                    this.selected = client;
                    this.query = client.nom;
                    this.open = false;
                    this.resultats = [];
                },
                effacer() {
                    this.selected = null;
                    this.query = '';
                    this.resultats = [];
                    this.open = false;
                },
            };
        }

        function vehiculesPage(baseUrl, categories) {
            return {
                baseUrl,
                categories,
                edition: null,
                creation: {{ $errors->any() ? 'true' : 'false' }},
                ouvrirCreation() {
                    this.creation = true;
                    this.$nextTick(() => {
                        this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        document.querySelectorAll('[data-plaque]').forEach(el => window.masquerPlaque && window.masquerPlaque(el));
                    });
                },
                fermerCreation() {
                    this.creation = false;
                },
                ouvrirEdition(vehicule) {
                    this.edition = { ...vehicule };
                    this.$nextTick(() => {
                        document.querySelectorAll('[data-plaque]').forEach(el => window.masquerPlaque && window.masquerPlaque(el));
                    });
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
