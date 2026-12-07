<x-dashboard-layout>
    @php
        $prestationsData = $prestations->map(fn ($p) => [
            'id'        => $p->id,
            'nom'       => $p->nom,
            'prix'      => (int) $p->prix,
            'categorie' => $p->categorie?->nom,
            'tarifs'    => $p->pressingPrix->mapWithKeys(fn ($l) => [$l->categorie_tarif_id => (int) $l->prix]),
        ])->values();

        // Catégories de prestation de l'établissement (prix par type de travail).
        $optionsData = $categoriesTarif->map(fn ($c) => [
            'id' => $c->id,
            'code' => $c->code,
            'label' => $c->nom,
            'prix' => (int) $c->prix,
        ])->values();

        if ($optionsData->isEmpty()) {
            $optionsData = collect([
                ['id' => null, 'code' => 'lavage', 'label' => 'Lavage', 'prix' => 0],
                ['id' => null, 'code' => 'sechage', 'label' => 'Séchage', 'prix' => 0],
                ['id' => null, 'code' => 'repassage', 'label' => 'Repassage', 'prix' => 0],
                ['id' => null, 'code' => 'detachage', 'label' => 'Détachage', 'prix' => 0],
            ]);
        }

        // Prix par défaut des services : sans aucun prix, la ligne reste libre.
        $servicesTarifes = $categoriesTarif->contains(fn ($c) => (int) $c->prix > 0);
    @endphp

    <div class="max-w-5xl mx-auto space-y-5"
         x-data="pressingDepotForm(@js($prestationsData), @js($optionsData))">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.pressing.depots.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Nouveau dépôt</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Enregistrez les pièces et la date de retrait promise.</p>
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

        <form method="POST" action="{{ route('dashboard.pressing.depots.store') }}" class="space-y-5">
            @csrf

            {{-- Client --}}
            <div class="card p-5 space-y-4 overflow-visible">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Client</h2>

                <div x-data="pressingClientPicker()" class="relative">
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

                    {{-- Client de passage : masqué dès qu'un client existant est sélectionné. --}}
                    <div x-show="!selected" x-cloak class="mt-3 space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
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
                        <p class="text-xs text-gray-400 dark:text-slate-500">
                            Laissez vide pour un dépôt anonyme. Un client existant est retrouvé automatiquement par son téléphone.
                        </p>
                    </div>
                </div>
            </div>

            {{-- Dates et notes --}}
            <div class="card p-5 space-y-4">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Dépôt</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="form-label">Date de retrait promise</label>
                        <input type="date" name="date_retrait_prevue" value="{{ old('date_retrait_prevue', now()->addDay()->toDateString()) }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" value="{{ old('notes') }}" maxlength="1000"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100"
                               placeholder="Instructions particulières…">
                    </div>
                </div>
            </div>

            {{-- Lignes --}}
            <div class="card p-5 space-y-4">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Pièces déposées</h2>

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

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="sm:col-span-2">
                                    <label class="form-label">Article du catalogue (facultatif)</label>
                                    <select :name="`lignes[${index}][prestation_id]`" x-model="ligne.prestation_id"
                                            @change="choisirPrestation(index, $event.target.value)"
                                            class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                        <option value="">— Saisie libre —</option>
                                        <template x-for="p in prestationsDisponibles(index)" :key="p.id">
                                            <option :value="p.id" x-text="p.nom + ' — ' + format(p.prix) + ' F'"></option>
                                        </template>
                                    </select>
                                    <p class="mt-1 text-xs text-gray-400 dark:text-slate-500">
                                        Laissez vide pour composer le prix à partir des services cochés.
                                    </p>
                                </div>
                                <div>
                                    <label class="form-label">Désignation *</label>
                                    <input type="text" :name="`lignes[${index}][designation]`" x-model="ligne.designation" required maxlength="150"
                                           placeholder="Ex : Chemise blanche"
                                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                                <div>
                                    <label class="form-label">Type de pièce</label>
                                    <input type="text" :name="`lignes[${index}][type_piece]`" x-model="ligne.type_piece" maxlength="50"
                                           placeholder="Chemise, costume, couette…"
                                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                                <div class="grid grid-cols-3 gap-2 sm:col-span-2">
                                    <div>
                                        <label class="form-label">Quantité *</label>
                                        <input type="number" :name="`lignes[${index}][quantite]`" x-model.number="ligne.quantite" min="1" max="999" required
                                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div>
                                        <label class="form-label">Prix unitaire *</label>
                                        <input type="number" :name="`lignes[${index}][prix_unitaire]`" x-model.number="ligne.prix_unitaire" min="0" required
                                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                    </div>
                                    <div>
                                        <label class="form-label">Sous-total</label>
                                        <div class="form-input bg-gray-100 dark:bg-slate-800 font-semibold text-gray-600 dark:text-slate-300"
                                             x-text="format((ligne.quantite || 0) * (ligne.prix_unitaire || 0)) + ' F'"></div>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label class="form-label">Services</label>
                                <div class="flex flex-wrap gap-x-5 gap-y-2">
                                    <template x-for="option in options" :key="option.code">
                                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-slate-300">
                                            <input type="checkbox" :name="`lignes[${index}][options][${option.code}]`" value="1" x-model="ligne.options[option.code]"
                                                   @change="recalculerPrix(index)"
                                                   class="rounded text-primary-600">
                                            <span x-text="option.label"></span>
                                            <span class="text-xs text-gray-400 dark:text-slate-500"
                                                  x-text="option.prix > 0 ? format(option.prix) + ' F' : ''"></span>
                                        </label>
                                    </template>
                                </div>
                                @unless($servicesTarifes)
                                    <p class="mt-1.5 text-xs text-amber-600 dark:text-amber-400">
                                        Aucun prix par service n'est défini : saisissez le prix unitaire, ou
                                        <a href="{{ route('dashboard.pressing.tarifs') }}" class="underline">renseignez les prix des services</a>.
                                    </p>
                                @endunless
                            </div>

                            <div>
                                <label class="form-label">Observations</label>
                                <input type="text" :name="`lignes[${index}][observations]`" x-model="ligne.observations" maxlength="500"
                                       placeholder="Tache, bouton manquant…"
                                       class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex justify-end">
                    <button type="button" @click="ajouterLigne()" class="btn-secondary text-xs py-1.5 px-3">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6"/></svg>
                        Ajouter une ligne
                    </button>
                </div>
            </div>

            {{-- Paiement --}}
            <div class="card p-5 space-y-4">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Encaissement</h2>

                {{-- Code de réduction / avoir --}}
                <div class="rounded-xl border border-gray-200 dark:border-slate-600 p-3 space-y-2">
                    <label class="form-label">Code de réduction ou avoir</label>
                    <div class="flex flex-wrap gap-2">
                        <input type="text" x-model="codeSaisi" @keydown.enter.prevent="appliquerCode()"
                               :disabled="codeApplique !== null"
                               maxlength="50" autocomplete="off"
                               placeholder="Ex : AVOIR-WJ5Y9UBU"
                               class="form-input flex-1 min-w-[12rem] uppercase dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <button type="button" @click="appliquerCode()"
                                x-show="codeApplique === null"
                                :disabled="!codeSaisi.trim() || chargementCode"
                                class="btn-secondary text-sm disabled:opacity-50">
                            <span x-text="chargementCode ? 'Vérification…' : 'Appliquer'"></span>
                        </button>
                        <button type="button" @click="retirerCode()" x-show="codeApplique !== null" class="btn-ghost text-sm">
                            Retirer
                        </button>
                    </div>

                    <p x-show="codeErreur" x-cloak x-text="codeErreur" class="text-xs text-red-600 dark:text-red-400"></p>

                    <p x-show="codeApplique" x-cloak class="text-xs text-emerald-600 dark:text-emerald-400">
                        Code <span class="font-semibold" x-text="codeApplique?.code"></span> appliqué
                        (<span x-text="codeApplique?.libelle"></span>) :
                        −<span x-text="format(remise)"></span> F
                    </p>

                    <p x-show="!codeApplique" class="text-xs text-gray-400 dark:text-slate-500">
                        Un avoir client ou un code promo est déduit du total du dépôt.
                    </p>

                    <input type="hidden" name="code_reduction" :value="codeApplique ? codeApplique.code : ''">
                </div>

                <div class="rounded-xl bg-primary-50 dark:bg-primary-900/20 px-4 py-3 space-y-1">
                    <template x-if="remise > 0">
                        <div class="flex items-center justify-between text-sm text-primary-800 dark:text-primary-300">
                            <span>Sous-total pièces</span>
                            <span x-text="format(brut) + ' FCFA'"></span>
                        </div>
                    </template>
                    <template x-if="remise > 0">
                        <div class="flex items-center justify-between text-sm text-emerald-700 dark:text-emerald-400">
                            <span>Remise</span>
                            <span x-text="'− ' + format(remise) + ' FCFA'"></span>
                        </div>
                    </template>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-primary-800 dark:text-primary-300">Total du dépôt</span>
                        <span class="text-xl font-bold text-primary-700 dark:text-primary-300" x-text="format(total) + ' FCFA'"></span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label">Montant encaissé maintenant</label>
                        <input type="number" name="montant_paye" x-model.number="montantPaye" min="0" :max="total"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                        <button type="button" @click="montantPaye = total" class="mt-1 text-xs text-primary-600 dark:text-primary-400 hover:underline">
                            Tout encaisser
                        </button>
                    </div>
                    <div>
                        <label class="form-label">Mode de paiement</label>
                        <select name="mode_paiement" x-model="modePaiement"
                                class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            <option value="cash">Espèces</option>
                            <option value="mobile_money">Mobile money</option>
                            <option value="carte">Carte bancaire</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Référence (facultatif)</label>
                        <input type="text" name="reference_paiement" value="{{ old('reference_paiement') }}" maxlength="100"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100"
                               placeholder="N° transaction…">
                    </div>
                </div>
                <p class="text-xs text-gray-400 dark:text-slate-500">
                    Laissez 0 pour encaisser au retrait. Le reste à payer sera suivi dans le dépôt.
                </p>
            </div>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('dashboard.pressing.depots.index') }}" class="btn-ghost">Annuler</a>
                <button type="submit" class="btn-primary">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Créer le dépôt
                </button>
            </div>
        </form>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('pressingDepotForm', (prestations, optionsData) => ({
                prestations: prestations || [],
                options: optionsData || [],
                lignes: [{
                    prestation_id: '',
                    designation: '',
                    type_piece: '',
                    quantite: 1,
                    prix_unitaire: 0,
                    options: {},
                    observations: '',
                }],
                montantPaye: 0,
                modePaiement: 'cash',
                codeSaisi: '',
                codeApplique: null,
                codeErreur: '',
                chargementCode: false,

                init() {
                    // Les catégories de prestation viennent de la base : la
                    // première est cochée par défaut sur chaque ligne.
                    this.lignes.forEach((ligne) => {
                        ligne.options = this.optionsParDefaut();
                    });

                    this.lignes.forEach((ligne, index) => this.recalculerPrix(index));
                },

                get brut() {
                    return this.lignes.reduce((total, ligne) => {
                        return total + ((parseInt(ligne.quantite) || 0) * (parseInt(ligne.prix_unitaire) || 0));
                    }, 0);
                },

                /**
                 * Remise du code appliqué, recalculée sur le total courant :
                 * un pourcentage suit l'évolution des lignes.
                 */
                get remise() {
                    const code = this.codeApplique;

                    if (!code) return 0;

                    const brut = this.brut;
                    let remise = code.type === 'pourcentage'
                        ? Math.round(brut * Number(code.valeur) / 100)
                        : Math.min(Number(code.valeur) || 0, brut);

                    if (code.plafond !== null && code.plafond !== undefined) {
                        remise = Math.min(remise, Number(code.plafond));
                    }

                    return Math.max(0, Math.min(remise, brut));
                },

                get total() {
                    return Math.max(0, this.brut - this.remise);
                },

                async appliquerCode() {
                    const code = this.codeSaisi.trim();

                    if (code === '') return;

                    this.chargementCode = true;
                    this.codeErreur = '';

                    const client = this.$el.querySelector('input[name="client_id"]');

                    try {
                        const response = await fetch('{{ route('dashboard.pressing.depots.code-reduction') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                            },
                            body: JSON.stringify({
                                code,
                                total: this.brut,
                                client_id: client && client.value ? client.value : null,
                            }),
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            this.codeErreur = data.error || 'Code de réduction invalide.';
                            return;
                        }

                        this.codeApplique = data;
                        this.codeSaisi = data.code;
                        this.montantPaye = Math.min(this.montantPaye, this.total);
                    } catch (e) {
                        this.codeErreur = 'Vérification impossible. Réessayez.';
                    } finally {
                        this.chargementCode = false;
                    }
                },

                retirerCode() {
                    this.codeApplique = null;
                    this.codeSaisi = '';
                    this.codeErreur = '';
                },

                ajouterLigne() {
                    this.lignes.push({
                        prestation_id: '',
                        designation: '',
                        type_piece: '',
                        quantite: 1,
                        prix_unitaire: 0,
                        options: this.optionsParDefaut(),
                        observations: '',
                    });

                    this.recalculerPrix(this.lignes.length - 1);
                },

                supprimerLigne(index) {
                    if (this.lignes.length > 1) {
                        this.lignes.splice(index, 1);
                    }
                },

                optionsParDefaut() {
                    const options = {};

                    this.options.forEach((option, index) => {
                        options[option.code] = index === 0;
                    });

                    return options;
                },

                choisirPrestation(index, id) {
                    const prestation = this.prestations.find((p) => p.id === id);
                    if (!prestation) return;

                    this.lignes[index].designation = prestation.nom;
                    this.recalculerPrix(index);
                },

                /**
                 * Prix de la ligne : somme des services cochés. Pour chaque
                 * service, le prix de la grille de l'article s'il existe, sinon
                 * le prix par défaut du service. À défaut de service valorisé,
                 * le prix de base de l'article s'applique.
                 */
                prixLigne(ligne) {
                    const prestation = this.prestations.find((p) => p.id === ligne.prestation_id);
                    const tarifs = (prestation && prestation.tarifs) || {};
                    let total = 0;
                    let valorise = false;

                    this.options.forEach((option) => {
                        if (!ligne.options[option.code]) return;

                        if (option.id && tarifs[option.id] !== undefined) {
                            total += Number(tarifs[option.id]) || 0;
                            valorise = true;
                        } else if (Number(option.prix) > 0) {
                            total += Number(option.prix);
                            valorise = true;
                        }
                    });

                    if (valorise) return total;

                    return prestation ? Number(prestation.prix) || 0 : (parseInt(ligne.prix_unitaire) || 0);
                },

                recalculerPrix(index) {
                    const ligne = this.lignes[index];
                    if (!ligne) return;

                    ligne.prix_unitaire = this.prixLigne(ligne);
                },

                /**
                 * Une prestation déjà choisie sur une autre ligne ne doit pas
                 * être proposée à nouveau : on évite les doublons de tarif.
                 */
                prestationsDisponibles(index) {
                    const dejaChoisies = this.lignes
                        .filter((ligne, i) => i !== index && ligne.prestation_id)
                        .map((ligne) => ligne.prestation_id);

                    return this.prestations.filter((prestation) => !dejaChoisies.includes(prestation.id));
                },

                format(montant) {
                    return new Intl.NumberFormat('fr-FR').format(parseInt(montant) || 0);
                },
            }));

            Alpine.data('pressingClientPicker', () => ({
                query: '',
                results: [],
                open: false,
                selected: null,
                loading: false,

                async search() {
                    if (this.query.trim().length < 2) {
                        this.results = [];
                        return;
                    }

                    this.loading = true;

                    // Numéro de requête : ignore les réponses obsolètes et ne
                    // rouvre pas la liste après une sélection.
                    const requete = (this.requeteClient = (this.requeteClient || 0) + 1);

                    try {
                        const response = await fetch(
                            `{{ route('dashboard.pressing.clients.recherche') }}?q=${encodeURIComponent(this.query)}`,
                            { headers: { 'Accept': 'application/json' } }
                        );

                        const resultats = response.ok ? await response.json() : [];

                        if (requete === this.requeteClient && !this.selected) {
                            this.results = resultats;
                            this.open = true;
                        }
                    } catch (error) {
                        this.results = [];
                    } finally {
                        this.loading = false;
                    }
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
                    this.open = false;
                },
            }));
        });
    </script>
    @endpush
</x-dashboard-layout>
