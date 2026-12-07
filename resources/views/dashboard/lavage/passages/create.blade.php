<x-dashboard-layout>
    @php
        $prestationsData = $prestations->map(fn ($p) => [
            'id'     => $p->id,
            'nom'    => $p->nom,
            'prix'   => (int) $p->prix,
            'tarifs' => $p->lavagePrix->mapWithKeys(fn ($l) => [$l->categorie_vehicule_id => (int) $l->prix]),
        ])->values();
    @endphp

    <div class="max-w-5xl mx-auto space-y-5"
         x-data="lavagePassageForm(
             @js($prestationsData),
             @js(\App\Support\PlaqueCiv::formater(old('vehicule_plaque'))),
             @js(old('vehicule_marque')),
             @js(old('vehicule_modele')),
             @js(old('vehicule_couleur')),
             @js(old('vehicule_type', 'citadine')),
             @js(old('categorie_vehicule_id')),
             @js($prixLibre)
         )">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.lavage.passages.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Nouveau lavage</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Enregistrez le véhicule, les formules et l'encaissement.</p>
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

        <form method="POST" action="{{ route('dashboard.lavage.passages.store') }}" class="space-y-5">
            @csrf

            {{-- Véhicule --}}
            <div class="card p-5 space-y-4 overflow-visible">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Véhicule</h2>
                    <span class="text-xs text-gray-400 dark:text-slate-500" x-text="selection ? 'Véhicule reconnu' : 'La plaque crée la fiche automatiquement'"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="relative">
                        <label class="form-label">Plaque *</label>
                        <input type="text" name="vehicule_plaque" x-model="plaque" data-plaque
                               @input.debounce.300ms="rechercherVehicule()" @change="rechercherVehicule()"
                               maxlength="20" required placeholder="Ex : AB-123-CD" autocomplete="off" spellcheck="false"
                               class="form-input uppercase dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <input type="hidden" name="vehicule_id" :value="selection?.id ?? ''">

                        <p class="text-[11px] text-gray-400 dark:text-slate-500 mt-1">
                            Saisissez la plaque complète : le véhicule et son carnet éventuel sont reconnus automatiquement.
                        </p>

                        <div x-show="resultats.length > 0" x-cloak x-transition
                             class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 rounded-xl shadow-lg">
                            <template x-for="vehicule in resultats" :key="vehicule.id">
                                <button type="button" @click="choisirVehicule(vehicule)"
                                        class="w-full text-left px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-slate-700 transition">
                                    <span class="block text-sm font-semibold text-gray-900 dark:text-white" x-text="vehicule.plaque_formatee || vehicule.plaque"></span>
                                    <span class="block text-xs text-gray-400" x-text="vehicule.description + (vehicule.client ? ' · ' + vehicule.client : '')"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    {{-- Catégorie : même valeur dans les deux modes, transmise par un champ caché --}}
                    <input type="hidden" name="categorie_vehicule_id" :value="categorieId">

                    {{-- Véhicule existant : ses informations remplacent la fiche --}}
                    <template x-if="selection">
                        <div class="sm:col-span-2 rounded-xl border border-primary-200 bg-primary-50/70 dark:border-primary-500/30 dark:bg-primary-500/10 p-4 space-y-2">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-lg font-bold tracking-wide text-gray-900 dark:text-white"
                                       x-text="selection.plaque_formatee || selection.plaque"></p>
                                    <p class="text-xs text-gray-500 dark:text-slate-400"
                                       x-text="[selection.description, selection.couleur].filter(Boolean).join(' · ') || 'Véhicule enregistré'"></p>
                                </div>
                                <button type="button" @click="effacerVehicule()" class="btn-ghost text-xs flex-shrink-0">
                                    Changer
                                </button>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-xs text-gray-600 dark:text-slate-300">
                                <p>Catégorie : <strong class="text-gray-900 dark:text-white" x-text="selection.categorie || 'Non précisée'"></strong></p>
                                <p>Client : <strong class="text-gray-900 dark:text-white" x-text="selection.client || '—'"></strong></p>
                            </div>
                        </div>
                    </template>

                    {{-- Nouveau véhicule : fiche à compléter --}}
                    <template x-if="!selection">
                        <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @if($categoriesVehicule->isNotEmpty())
                            <div>
                                <label class="form-label">Catégorie de véhicule</label>
                                <select x-model="categorieId" @change="recalculerPrix()"
                                        class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <option value="">— Non précisée —</option>
                                    @foreach($categoriesVehicule as $categorie)
                                        <option value="{{ $categorie->id }}">{{ $categorie->nom }}</option>
                                    @endforeach
                                </select>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500 mt-1">
                                    Le prix des formules s'adapte à la catégorie.
                                </p>
                            </div>
                            @else
                            <div>
                                <label class="form-label">Type de véhicule</label>
                                <select name="vehicule_type" x-model="type" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    @foreach(\App\Models\LavageVehicule::TYPES as $code => $label)
                                        <option value="{{ $code }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @endif
                            <div>
                                <label class="form-label">Marque</label>
                                <input type="text" name="vehicule_marque" x-model="marque" maxlength="50"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label">Modèle</label>
                                <input type="text" name="vehicule_modele" x-model="modele" maxlength="50"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label">Couleur</label>
                                <input type="text" name="vehicule_couleur" x-model="couleur" maxlength="30"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Carnet utilisable --}}
                <template x-if="selection && !carnet">
                    <p class="text-[11px] text-gray-400 dark:text-slate-500">
                        Aucun carnet actif pour ce véhicule : le lavage sera facturé normalement.
                    </p>
                </template>

                <template x-if="carnet">
                    <label class="flex items-start gap-3 rounded-xl border border-emerald-200 dark:border-emerald-800/40 bg-emerald-50/60 dark:bg-emerald-950/20 p-3 cursor-pointer">
                        <input type="checkbox" x-model="utiliserCarnet" class="mt-0.5 rounded border-gray-300 text-emerald-600">
                        <span class="text-sm text-emerald-800 dark:text-emerald-300">
                            Utiliser le carnet <strong x-text="carnet.libelle"></strong>
                            (<span x-text="carnet.solde"></span> lavage(s) restant(s))
                        </span>
                    </label>
                </template>
                <input type="hidden" name="abonnement_id" :value="carnetActif ? carnet.id : ''">
            </div>

            {{-- Client --}}
            <div class="card p-5 space-y-4 overflow-visible" x-data="lavageClientPicker()">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Client</h2>

                <div class="relative">
                    <label class="form-label">Rechercher un client existant</label>
                    <div class="relative">
                        <input type="text" x-model="query" @input.debounce.300ms="search()" @focus="open = results.length > 0"
                               placeholder="Nom ou téléphone…"
                               class="form-input pr-10 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <button type="button" x-show="selected" @click="effacer()" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600" title="Retirer la sélection">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <input type="hidden" name="client_id" :value="selected?.id ?? ''">

                    <div x-show="open && results.length > 0" x-transition x-cloak
                         class="absolute z-20 mt-1 w-full max-h-64 overflow-y-auto bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-600 rounded-xl shadow-lg">
                        <template x-for="client in results" :key="client.id">
                            <button type="button" @click="choisir(client)"
                                    class="w-full text-left px-4 py-2.5 hover:bg-gray-50 dark:hover:bg-slate-700 transition">
                                <span class="block text-sm font-medium text-gray-900 dark:text-white" x-text="client.nom"></span>
                                <span class="block text-xs text-gray-400" x-text="client.telephone || '—'"></span>
                            </button>
                        </template>
                    </div>

                    <p x-show="selected" x-cloak class="mt-2 text-xs text-emerald-600 dark:text-emerald-400">
                        Client sélectionné : <span class="font-semibold" x-text="selected?.nom"></span>
                    </p>

                    <div x-show="!selected" x-cloak class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">Ou nom du client de passage</label>
                            <input type="text" name="client_nom" value="{{ old('client_nom') }}" maxlength="100"
                                   :disabled="selected"
                                   class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100"
                                   placeholder="Ex : Awa Traoré">
                        </div>
                        <div>
                            <label class="form-label">Téléphone</label>
                            <input type="text" name="client_telephone" value="{{ old('client_telephone') }}" maxlength="30"
                                   :disabled="selected"
                                   class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100"
                                   placeholder="Ex : 0701020304">
                        </div>
                    </div>
                </div>
            </div>

            {{-- Formules : inutiles quand le lavage est réglé par un carnet --}}
            <template x-if="!carnetActif">
            <div class="card p-5 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Formules</h2>
                    <span class="text-xs text-gray-400 dark:text-slate-500" x-text="lignes.length + ' ligne(s)'"></span>
                </div>

                <div class="space-y-3">
                    <template x-for="(ligne, index) in lignes" :key="index">
                        <div class="rounded-xl border border-gray-200 dark:border-slate-600 p-4 space-y-3 bg-gray-50/40 dark:bg-slate-800/30">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-gray-500 dark:text-slate-400" x-text="'Ligne ' + (index + 1)"></span>
                                <button type="button" @click="supprimerLigne(index)" x-show="lignes.length > 1"
                                        class="text-red-500 hover:text-red-600 text-xs font-medium">
                                    Supprimer
                                </button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div class="sm:col-span-2">
                                    <label class="form-label">Formule *</label>
                                    <select :name="'lignes[' + index + '][prestation_id]'" x-model="ligne.prestation_id"
                                            @change="ligne.prix_unitaire = prixPour(ligne.prestation_id)" required
                                            class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                        <option value="">Choisir une formule…</option>
                                        <template x-for="prestation in prestationsDisponibles(index)" :key="prestation.id">
                                            <option :value="prestation.id" x-text="prestation.nom + ' — ' + formatPrix(prestation.prix) + ' F'"></option>
                                        </template>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Quantité</label>
                                    <input type="number" min="1" max="99" :name="'lignes[' + index + '][quantite]'"
                                           x-model.number="ligne.quantite"
                                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                            </div>

                            <div class="flex items-end justify-between gap-3">
                                <div x-show="prixLibre" x-cloak class="w-40">
                                    <label class="form-label text-xs">Prix appliqué (FCFA)</label>
                                    <input type="number" min="0" :name="'lignes[' + index + '][prix_unitaire]'"
                                           x-model.number="ligne.prix_unitaire"
                                           class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                                <p class="text-sm font-semibold text-gray-700 dark:text-slate-200 ml-auto"
                                   x-text="'Total ligne : ' + formatPrix(sousTotal(ligne)) + ' F'"></p>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex justify-end">
                    <button type="button" @click="ajouterLigne()" class="btn-secondary text-sm">+ Ajouter une ligne</button>
                </div>
            </div>
            </template>

            {{-- Laveur et encaissement --}}
            <div class="card p-5 space-y-4">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Laveur et encaissement</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="form-label">Laveur affecté</label>
                        <select name="employe_id" class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="">— Non affecté —</option>
                            @foreach($employes as $employe)
                                <option value="{{ $employe->id }}" @selected(old('employe_id') === $employe->id)>
                                    {{ $employe->nom_complet }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" maxlength="1000" value="{{ old('notes') }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100"
                               placeholder="Consignes, rayures…">
                    </div>
                    <template x-if="!carnetActif">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">Montant encaissé (FCFA)</label>
                                <input type="number" name="montant_paye" min="0" value="{{ old('montant_paye', 0) }}"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                            <div>
                                <label class="form-label">Mode de paiement</label>
                                <select name="mode_paiement"
                                        class="form-select dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    <option value="cash">Espèces</option>
                                    <option value="mobile_money">Mobile Money</option>
                                    <option value="carte">Carte</option>
                                </select>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-between gap-3 pt-2 border-t border-gray-100 dark:border-slate-700">
                    <p class="text-sm text-gray-500 dark:text-slate-400" x-show="!carnetActif">
                        Total : <span class="font-bold text-gray-900 dark:text-white" x-text="formatPrix(total()) + ' FCFA'"></span>
                    </p>
                    <p class="text-sm text-emerald-700 dark:text-emerald-300 font-medium" x-show="carnetActif" x-cloak>
                        Réglé par le carnet
                        (<span x-text="carnetActif ? carnetActif.solde : 0"></span> lavage(s) restant(s))
                    </p>
                    <button type="submit" class="btn-primary">Enregistrer le lavage</button>
                </div>
            </div>
        </form>
    </div>

    @push('scripts')
    <script>
        function lavageClientPicker() {
            return {
                query: '',
                results: [],
                open: false,
                selected: null,
                async search() {
                    if (this.selected || this.query.length < 2) {
                        this.results = [];
                        return;
                    }

                    const requete = (this.requeteClient = (this.requeteClient || 0) + 1);

                    const reponse = await fetch('{{ route('dashboard.lavage.clients.recherche') }}?q=' + encodeURIComponent(this.query), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    });

                    const resultats = reponse.ok ? await reponse.json() : [];

                    // Réponse obsolète ou client déjà choisi : ne pas rouvrir.
                    if (requete !== this.requeteClient || this.selected) {
                        return;
                    }

                    this.results = resultats;
                    this.open = true;
                },
                choisir(client) {
                    this.selected = client;
                    this.query = client.nom;
                    this.open = false;
                },
                effacer() {
                    this.selected = null;
                    this.query = '';
                    this.results = [];
                },
            };
        }

        function lavagePassageForm(prestations, plaque, marque, modele, couleur, type, categorieId, prixLibre) {
            return {
                prestations,
                prixLibre: !!prixLibre,
                categorieId: categorieId || '',
                lignes: [{ prestation_id: '', quantite: 1, prix_unitaire: null }],
                plaque: plaque || '',
                marque: marque || '',
                modele: modele || '',
                couleur: couleur || '',
                type: type || 'citadine',
                selection: null,
                carnet: null,
                utiliserCarnet: false,
                resultats: [],
                async rechercherVehicule() {
                    const terme = (this.plaque || '').trim();
                    const saisie = terme.toUpperCase().replace(/[^A-Z0-9]/g, '');

                    // Véhicule déjà sélectionné et plaque inchangée : on garde le
                    // récapitulatif et on referme la liste (le `change` du champ
                    // relançait sinon une recherche après le clic).
                    if (this.selection && this.selection.plaque === saisie) {
                        this.resultats = [];
                        return;
                    }

                    // Toute modification de la plaque invalide la sélection
                    this.selection = null;
                    this.carnet = null;
                    this.utiliserCarnet = false;

                    if (terme.length < 2) {
                        this.resultats = [];
                        return;
                    }

                    // Numéro de requête : ignore les réponses obsolètes (frappe
                    // rapide, ou sélection effectuée pendant le chargement).
                    const requete = (this.requeteVehicule = (this.requeteVehicule || 0) + 1);

                    const reponse = await fetch('{{ route('dashboard.lavage.vehicules.recherche') }}?q=' + encodeURIComponent(terme), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    });

                    const resultats = reponse.ok ? await reponse.json() : [];

                    if (requete !== this.requeteVehicule || this.selection) {
                        return;
                    }

                    this.resultats = resultats;

                    // Plaque reconnue à l'identique : on sélectionne la fiche
                    // pour que le carnet du véhicule soit proposé sans clic.
                    const exact = resultats.find(v => v.plaque === saisie);

                    if (exact) {
                        this.choisirVehicule(exact);
                    }
                },
                choisirVehicule(vehicule) {
                    this.selection = vehicule;
                    this.plaque = vehicule.plaque_formatee || vehicule.plaque;
                    this.marque = vehicule.marque || '';
                    this.modele = vehicule.modele || '';
                    this.couleur = vehicule.couleur || '';
                    this.type = vehicule.type_vehicule || 'citadine';
                    this.carnet = vehicule.abonnement || null;
                    this.utiliserCarnet = !!vehicule.abonnement;

                    if (vehicule.categorie_vehicule_id) {
                        this.categorieId = vehicule.categorie_vehicule_id;
                    }

                    this.recalculerPrix();
                    this.resultats = [];
                },
                get carnetActif() {
                    return this.utiliserCarnet ? this.carnet : null;
                },
                effacerVehicule() {
                    this.selection = null;
                    this.carnet = null;
                    this.utiliserCarnet = false;
                    this.plaque = '';
                    this.marque = '';
                    this.modele = '';
                    this.couleur = '';
                    this.resultats = [];
                },
                ajouterLigne() {
                    this.lignes.push({ prestation_id: '', quantite: 1, prix_unitaire: null });
                },
                supprimerLigne(index) {
                    this.lignes.splice(index, 1);
                },
                prestationsDisponibles(index) {
                    const choisies = this.lignes
                        .filter((ligne, i) => i !== index && ligne.prestation_id)
                        .map(ligne => ligne.prestation_id);

                    return this.prestations.filter(p => !choisies.includes(p.id));
                },
                prixPour(prestationId) {
                    const prestation = this.prestations.find(p => p.id === prestationId);
                    if (!prestation) return 0;

                    const tarif = this.categorieId && prestation.tarifs
                        ? prestation.tarifs[this.categorieId]
                        : undefined;

                    return tarif !== undefined && tarif !== null ? Number(tarif) : prestation.prix;
                },
                prixUnitaire(ligne) {
                    if (ligne.prix_unitaire === null || ligne.prix_unitaire === undefined || ligne.prix_unitaire === '') {
                        return this.prixPour(ligne.prestation_id);
                    }

                    return Number(ligne.prix_unitaire) || 0;
                },
                recalculerPrix() {
                    this.lignes.forEach(ligne => {
                        if (ligne.prestation_id) {
                            ligne.prix_unitaire = this.prixPour(ligne.prestation_id);
                        }
                    });
                },
                sousTotal(ligne) {
                    return this.prixUnitaire(ligne) * (parseInt(ligne.quantite) || 0);
                },
                total() {
                    return this.lignes.reduce((somme, ligne) => somme + this.sousTotal(ligne), 0);
                },
                formatPrix(valeur) {
                    return new Intl.NumberFormat('fr-FR').format(valeur || 0);
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
