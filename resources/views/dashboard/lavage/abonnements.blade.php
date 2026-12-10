<x-dashboard-layout>
    @php
        $baseUrl = url('dashboard/lavage/carnets');
    @endphp

    <div class="space-y-5" x-data="carnetsPage(@js($baseUrl), @js($prestations->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom, 'prix' => (int) $p->prix])->values()))">
        {{-- En-tête --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Carnets de lavages</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-1">Abonnements payés d'avance et solde restant par véhicule.</p>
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
                        title="Nouveau carnet" aria-label="Nouveau carnet"
                        class="btn-primary group !px-3 sm:!px-4 min-w-[2.5rem] min-h-[2.5rem]">
                    <svg class="w-4 h-4 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                    </svg>
                    <span class="hidden sm:inline">Nouveau carnet</span>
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

        {{-- Indicateurs --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @php
                $cartes = [
                    ['label' => 'Carnets actifs', 'valeur' => $stats['actifs'], 'icone' => 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z', 'couleur' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'],
                    ['label' => 'Lavages restants', 'valeur' => $stats['solde_total'], 'icone' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z', 'couleur' => 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300'],
                    ['label' => 'Vendus ce mois', 'valeur' => $stats['vendus_mois'], 'icone' => 'M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', 'couleur' => 'bg-sky-100 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300'],
                    ['label' => 'CA carnets (mois)', 'valeur' => number_format($stats['ca_mois'], 0, ',', ' ').' F', 'icone' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 1v8m0 0v1', 'couleur' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300'],
                ];
            @endphp
            @foreach($cartes as $carte)
            <div class="card p-4 flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl {{ $carte['couleur'] }} flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $carte['icone'] }}"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-medium text-gray-500 dark:text-slate-400 truncate">{{ $carte['label'] }}</p>
                    <p class="text-xl font-bold text-gray-900 dark:text-white leading-tight">{{ $carte['valeur'] }}</p>
                </div>
            </div>
            @endforeach
        </div>

        {{-- Formulaire de création (masqué par défaut) --}}
        <div x-show="creation" x-cloak x-transition.origin.top
             class="card p-5 space-y-4 ring-2 ring-primary-200 dark:ring-primary-500/30">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Nouveau carnet</h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                        La plaque identifie le véhicule : le carnet sera automatiquement proposé lors d'un lavage de ce véhicule.
                    </p>
                </div>
                <button type="button" @click="fermerCreation()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" title="Fermer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form method="POST" action="{{ route('dashboard.lavage.abonnements.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label">Plaque du véhicule *</label>
                        <input type="text" name="vehicule_plaque" required maxlength="20" value="{{ \App\Support\PlaqueCiv::formater(old('vehicule_plaque')) }}" data-plaque
                               placeholder="Ex : AB-123-CD" autocomplete="off" spellcheck="false"
                               class="form-input uppercase dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Marque</label>
                        <input type="text" name="vehicule_marque" maxlength="50" value="{{ old('vehicule_marque') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Modèle</label>
                        <input type="text" name="vehicule_modele" maxlength="50" value="{{ old('vehicule_modele') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    @if($categoriesVehicule->isNotEmpty())
                    <div>
                        <label class="form-label">Catégorie de véhicule</label>
                        <select name="categorie_vehicule_id" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">— Non précisée —</option>
                            @foreach($categoriesVehicule as $categorie)
                                <option value="{{ $categorie->id }}" @selected(old('categorie_vehicule_id') === $categorie->id)>
                                    {{ $categorie->nom }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div>
                        <label class="form-label">Client (nom)</label>
                        <input type="text" name="client_nom" maxlength="100" value="{{ old('client_nom') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Téléphone</label>
                        <input type="text" name="client_telephone" maxlength="30" value="{{ old('client_telephone') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Formule</label>
                        <select name="prestation_id" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">— Toutes formules —</option>
                            @foreach($prestations as $prestation)
                                <option value="{{ $prestation->id }}" @selected(old('prestation_id') === $prestation->id)>
                                    {{ $prestation->nom }} ({{ number_format($prestation->prix, 0, ',', ' ') }} F)
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Libellé *</label>
                        <input type="text" name="libelle" required maxlength="150"
                               value="{{ old('libelle', 'Carnet de 10 lavages') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Nombre de lavages *</label>
                        <input type="number" name="nb_lavages" required min="1" max="200" value="{{ old('nb_lavages', 10) }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Prix total (FCFA) *</label>
                        <input type="number" name="prix_total" required min="0" value="{{ old('prix_total', 0) }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Mode de paiement</label>
                        <select name="mode_paiement" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="cash">Espèces</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="carte">Carte</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Référence paiement</label>
                        <input type="text" name="reference_paiement" maxlength="100" value="{{ old('reference_paiement') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Expire le</label>
                        <input type="date" name="expire_le" value="{{ old('expire_le') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="fermerCreation()" class="btn-ghost text-sm">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer le carnet</button>
                </div>
            </form>
        </div>

        {{-- Filtres --}}
        <form method="GET" action="{{ route('dashboard.lavage.abonnements.index') }}" class="flex flex-wrap gap-3 items-center">
            <div class="relative flex-1 min-w-[220px]">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
                </svg>
                <input type="text" name="q" value="{{ $search }}" placeholder="Plaque, client, libellé…"
                       class="form-input pl-9 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
            </div>
            <select name="statut" class="form-select w-auto dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                <option value="">Tous les statuts</option>
                @foreach(\App\Models\LavageAbonnement::STATUTS as $code => $label)
                    <option value="{{ $code }}" @selected($statut === $code)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-primary">Filtrer</button>
            @if($search || $statut)
                <a href="{{ route('dashboard.lavage.abonnements.index') }}" class="btn-secondary">Réinitialiser</a>
            @endif
        </form>

        {{-- Liste --}}
        <div class="card overflow-hidden">
            {{-- Mobile --}}
            <div class="sm:hidden divide-y divide-gray-100 dark:divide-slate-700">
                @forelse($abonnements as $abonnement)
                    @php
                        $badge = match($abonnement->statut) {
                            'actif' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                            'suspendu' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                            'epuise' => 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400',
                            'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                            default => 'bg-gray-100 text-gray-600',
                        };
                    @endphp
                    <div class="p-4 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <a href="{{ route('dashboard.lavage.abonnements.show', $abonnement) }}" class="font-semibold text-sm text-gray-900 dark:text-white">
                                    {{ $abonnement->libelle }}
                                </a>
                                <p class="text-xs text-gray-500 dark:text-slate-400 truncate">
                                    {{ $abonnement->vehicule?->plaque_formatee ?? '—' }} · {{ $abonnement->client?->nom_affichage ?? 'Sans client' }}
                                </p>
                            </div>
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badge }}">{{ $abonnement->statut_label }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-gray-500 dark:text-slate-400">
                            <span>Solde <strong class="text-gray-900 dark:text-white">{{ $abonnement->solde }}</strong>/{{ $abonnement->nb_lavages }}</span>
                            <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($abonnement->prix_total, 0, ',', ' ') }} F</span>
                        </div>
                        @include('dashboard.lavage.partials.carnet-actions', ['abonnement' => $abonnement])
                    </div>
                @empty
                    <div class="p-10 text-center text-sm text-gray-400 dark:text-slate-500">Aucun carnet enregistré.</div>
                @endforelse
            </div>

            {{-- Desktop --}}
            <div class="hidden sm:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 dark:bg-slate-800/60">
                        <tr class="text-left text-[11px] uppercase tracking-wider text-gray-500 dark:text-slate-400">
                            <th class="px-4 py-3">Carnet</th>
                            <th class="px-4 py-3">Véhicule</th>
                            <th class="px-4 py-3">Client</th>
                            <th class="px-4 py-3 text-center">Solde</th>
                            <th class="px-4 py-3 text-right">Prix</th>
                            <th class="px-4 py-3">Statut</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        @forelse($abonnements as $abonnement)
                        @php
                            $badge = match($abonnement->statut) {
                                'actif' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                                'suspendu' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                                'epuise' => 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-400',
                                'annule' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
                                default => 'bg-gray-100 text-gray-600',
                            };
                            $pourcentage = $abonnement->nb_lavages > 0
                                ? max(0, min(100, round(($abonnement->solde / $abonnement->nb_lavages) * 100)))
                                : 0;
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-slate-800/40 transition">
                            <td class="px-4 py-3">
                                <a href="{{ route('dashboard.lavage.abonnements.show', $abonnement) }}" class="font-semibold text-gray-900 dark:text-white hover:text-primary-600">
                                    {{ $abonnement->libelle }}
                                </a>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $abonnement->achete_le?->format('d/m/Y') }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-800 dark:text-slate-200">{{ $abonnement->vehicule?->plaque_formatee ?? '—' }}</p>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500">{{ $abonnement->vehicule?->description }}</p>
                            </td>
                            <td class="px-4 py-3 text-gray-600 dark:text-slate-300">{{ $abonnement->client?->nom_affichage ?? 'Sans client' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-center gap-1.5">
                                    <span class="font-bold text-gray-900 dark:text-white">{{ $abonnement->solde }}</span>
                                    <span class="text-xs text-gray-400 dark:text-slate-500">/{{ $abonnement->nb_lavages }}</span>
                                </div>
                                <div class="mt-1 h-1.5 w-24 mx-auto rounded-full bg-gray-100 dark:bg-slate-700 overflow-hidden">
                                    <div class="h-1.5 rounded-full bg-emerald-500" style="width: {{ $pourcentage }}%"></div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right text-gray-600 dark:text-slate-300">{{ number_format($abonnement->prix_total, 0, ',', ' ') }} F</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $badge }}">{{ $abonnement->statut_label }}</span>
                            </td>
                            <td class="px-4 py-3">
                                @include('dashboard.lavage.partials.carnet-actions', ['abonnement' => $abonnement, 'compact' => true])
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-gray-400 dark:text-slate-500">Aucun carnet enregistré.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $abonnements->links() }}</div>

        {{-- Modale de modification --}}
        <div x-show="edition !== null" x-cloak x-transition.opacity
             class="fixed inset-0 z-50 flex items-start justify-center pt-[12vh] px-4"
             style="background: rgba(0,0,0,0.5);" @keydown.escape.window="edition = null">
            <template x-if="edition !== null">
                <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden" @click.stop>
                    <div class="flex items-start justify-between gap-3 px-5 py-4 border-b border-gray-100 dark:border-slate-700">
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Modifier le carnet</h2>
                            <p class="text-xs text-gray-400 dark:text-slate-500 mt-0.5" x-text="edition.plaque"></p>
                        </div>
                        <button type="button" @click="edition = null" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" title="Fermer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form method="POST" :action="base + '/' + edition.id" class="p-5 space-y-3">
                        @csrf
                        @method('PUT')

                        <div>
                            <label class="form-label">Libellé *</label>
                            <input type="text" name="libelle" required maxlength="150" x-model="edition.libelle"
                                   class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">Nombre de lavages *</label>
                                <input type="number" name="nb_lavages" required min="1" max="200" x-model.number="edition.nb_lavages"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                                <p class="text-[11px] text-gray-400 dark:text-slate-500 mt-1" x-text="'Déjà utilisés : ' + edition.utilises"></p>
                            </div>
                            <div>
                                <label class="form-label">Expire le</label>
                                <input type="date" name="expire_le" x-model="edition.expire_le"
                                       class="form-input dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>
                        <div>
                            <label class="form-label">Formule</label>
                            <select name="prestation_id" x-model="edition.prestation_id"
                                    class="form-select dark:bg-slate-700 dark:border-slate-600 dark:text-gray-100">
                                <option value="">— Toutes formules —</option>
                                <template x-for="prestation in prestations" :key="prestation.id">
                                    <option :value="prestation.id" x-text="prestation.nom"></option>
                                </template>
                            </select>
                        </div>

                        <p class="text-[11px] text-gray-400 dark:text-slate-500">
                            Le véhicule, le client et le prix d'achat ne sont pas modifiables : ils sont déjà engagés.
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
        function carnetsPage(base, prestations) {
            return {
                base,
                prestations,
                creation: {{ $errors->any() ? 'true' : 'false' }},
                edition: null,
                ouvrirCreation() {
                    this.creation = true;
                    this.$nextTick(() => this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },
                fermerCreation() {
                    this.creation = false;
                },
                ouvrirEdition(carnet) {
                    this.edition = { ...carnet };
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
