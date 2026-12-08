<x-dashboard-layout>
    <div class="max-w-4xl mx-auto space-y-5"
         x-data="restaurantCommandeForm(@js($menuData), @js($produitsData), @js($tablesData), @js($tablePreselectionnee))"
         x-init="init()">
        <div class="flex items-center gap-3">
            <a href="{{ route('dashboard.restaurant.commandes.index') }}" class="btn-icon text-gray-400 hover:text-gray-600" title="Retour">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-display font-bold text-gray-900 dark:text-white tracking-tight">Nouvelle commande</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400 mt-0.5">Choisissez une table, composez la commande, envoyez en cuisine.</p>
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

        <form method="POST" action="{{ route('dashboard.restaurant.commandes.store') }}" class="space-y-5">
            @csrf

            {{-- Service --}}
            <div class="card p-5 space-y-4 overflow-visible">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Service</h2>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                    @foreach(\App\Models\RestaurantCommande::TYPES_SERVICE as $code => $label)
                        <label class="cursor-pointer">
                            <input type="radio" name="type_service" value="{{ $code }}" x-model="typeService" class="peer sr-only">
                            <span class="block cursor-pointer rounded-xl border border-gray-200 dark:border-slate-600 px-3 py-2 text-center text-sm
                                         text-gray-700 dark:text-slate-300
                                         peer-checked:border-primary-600 peer-checked:bg-primary-600 peer-checked:text-white
                                         peer-checked:font-semibold">
                                {{ $label }}
                            </span>
                        </label>
                    @endforeach
                </div>

                <div x-show="typeService === 'sur_place'" x-cloak class="space-y-2">
                    <label class="form-label">Table *</label>
                    <input type="hidden" name="table_id" :value="tableId">
                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                        <template x-for="table in tables" :key="table.id">
                            <button type="button" @click="!table.occupee && (tableId = table.id)"
                                    :disabled="table.occupee"
                                    :class="tableId === table.id
                                        ? 'border-primary-500 bg-primary-50 text-primary-700 dark:bg-primary-500/15 dark:text-primary-300'
                                        : (table.occupee
                                            ? 'border-gray-200 dark:border-slate-700 text-gray-300 dark:text-slate-600 cursor-not-allowed'
                                            : 'border-gray-200 dark:border-slate-600 text-gray-700 dark:text-slate-300 hover:border-primary-400')"
                                    class="rounded-xl border px-2 py-2 text-center transition">
                                <span class="block text-sm font-semibold" x-text="table.nom"></span>
                                <span class="block text-[10px] opacity-70" x-text="table.occupee ? 'occupée' : table.zone"></span>
                            </button>
                        </template>
                    </div>
                    <p x-show="tables.length === 0" class="text-xs text-amber-600 dark:text-amber-400">
                        Aucune table active : créez la salle d'abord.
                        <a href="{{ route('dashboard.restaurant.salle') }}" class="underline">Gérer la salle</a>.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="form-label">Couverts</label>
                        <input type="number" name="couverts" min="1" max="99" value="{{ old('couverts', 1) }}"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                    <div>
                        <label class="form-label">Notes de service</label>
                        <input type="text" name="notes" value="{{ old('notes') }}" maxlength="1000"
                               placeholder="Anniversaire, allergie, urgence…"
                               class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                    </div>
                </div>
            </div>

            {{-- Client --}}
            <div class="card p-5 space-y-4 overflow-visible">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Client (facultatif)</h2>

                <div x-data="restaurantClientPicker()" class="relative">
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
                            <label class="form-label">Ou nom du client</label>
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

            {{-- Lignes --}}
            <div class="card p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Commande</h2>
                    <span class="text-sm font-bold text-primary-600 dark:text-primary-400" x-text="format(total) + ' FCFA'"></span>
                </div>

                <div class="space-y-3">
                    <template x-for="(ligne, index) in lignes" :key="index">
                        <div class="rounded-xl border border-gray-200 dark:border-slate-600 p-3 space-y-3 bg-gray-50/40 dark:bg-slate-800/30">
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                                <div class="sm:col-span-6">
                                    <label class="form-label text-xs">Article</label>
                                    <select x-model="ligne.selection" @change="choisirArticle(index)"
                                            class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                        <option value="">— Choisir dans la carte ou au bar —</option>
                                        <template x-for="section in sections" :key="'carte-'+section">
                                            <optgroup :label="section">
                                                <template x-for="plat in platsDe(section)" :key="plat.id">
                                                    <option :value="'plat:'+plat.id" x-text="plat.nom + ' — ' + format(plat.prix) + ' F'"></option>
                                                </template>
                                            </optgroup>
                                        </template>
                                        <template x-for="section in barSections" :key="'bar-'+section">
                                            <optgroup :label="'Bar — ' + section">
                                                <template x-for="produit in produitsDe(section)" :key="produit.id">
                                                    <option :value="'bar:'+produit.id" :disabled="produit.stock <= 0"
                                                            x-text="produit.nom + ' — ' + format(produit.prix) + ' F · ' + (produit.stock > 0 ? produit.stock + ' en stock' : 'rupture')"></option>
                                                </template>
                                            </optgroup>
                                        </template>
                                    </select>
                                    {{-- Le serveur reçoit le type et l'identifiant séparément. --}}
                                    <input type="hidden" :name="`lignes[${index}][prestation_id]`" :value="ligne.prestation_id">
                                    <input type="hidden" :name="`lignes[${index}][produit_id]`" :value="ligne.produit_id">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="form-label text-xs">Quantité</label>
                                    <input type="number" :name="`lignes[${index}][quantite]`" x-model.number="ligne.quantite"
                                           min="1" max="99" required @input="recalculer(index)"
                                           class="form-input dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="form-label text-xs">Sous-total</label>
                                    <div class="form-input bg-gray-100 dark:bg-slate-800 font-semibold text-gray-600 dark:text-slate-300"
                                         x-text="format((ligne.quantite || 0) * (ligne.prix_unitaire || 0)) + ' F'"></div>
                                </div>
                                <div class="sm:col-span-2 flex justify-end">
                                    <button type="button" @click="supprimerLigne(index)" x-show="lignes.length > 1"
                                            class="text-red-500 hover:text-red-600 text-xs font-medium">Supprimer</button>
                                </div>
                            </div>
                            <div x-show="!ligne.produit_id">
                                <label class="form-label text-xs">Note pour la cuisine</label>
                                <input type="text" :name="`lignes[${index}][notes]`" x-model="ligne.notes" maxlength="255"
                                       placeholder="Sans oignon, bien cuit, à partager…"
                                       class="form-input text-sm dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-between">
                    <p class="text-xs text-gray-400 dark:text-slate-500">Les prix sont relus en base à l'enregistrement ; un produit vendu sort du stock immédiatement.</p>
                    <button type="button" @click="ajouterLigne()" class="btn-secondary text-xs py-1.5 px-3">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6"/></svg>
                        Ajouter un article
                    </button>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('dashboard.restaurant.commandes.index') }}" class="btn-ghost">Annuler</a>
                <button type="submit" class="btn-primary">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Ouvrir la commande
                </button>
            </div>
        </form>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('restaurantCommandeForm', (menu, produits, tables, tablePreselectionnee) => ({
                menu: menu || [],
                produits: produits || [],
                tables: tables || [],
                typeService: 'sur_place',
                tableId: tablePreselectionnee || '',
                lignes: [{
                    selection: '',
                    prestation_id: '',
                    produit_id: '',
                    quantite: 1,
                    prix_unitaire: 0,
                    notes: '',
                }],

                init() {
                    // Une table cliquée depuis la salle arrive par l'URL.
                    if (this.tableId) {
                        const table = this.tables.find((t) => t.id === this.tableId);
                        if (! table || table.occupee) {
                            this.tableId = '';
                        }
                    }
                },

                get sections() {
                    return [...new Set(this.menu.map((plat) => plat.section))];
                },

                platsDe(section) {
                    return this.menu.filter((plat) => plat.section === section);
                },

                get barSections() {
                    return [...new Set(this.produits.map((produit) => produit.section))];
                },

                produitsDe(section) {
                    return this.produits.filter((produit) => produit.section === section);
                },

                get total() {
                    return this.lignes.reduce(
                        (total, ligne) => total + ((parseInt(ligne.quantite) || 0) * (parseInt(ligne.prix_unitaire) || 0)),
                        0
                    );
                },

                /* La sélection porte le type : « plat:<id> » ou « bar:<id> ». */
                choisirArticle(index) {
                    const ligne = this.lignes[index];
                    const [type, id] = (ligne.selection || '').split(':');

                    ligne.prestation_id = type === 'plat' ? id : '';
                    ligne.produit_id = type === 'bar' ? id : '';
                    ligne.prix_unitaire = this.prixDe(type, id);

                    // Une note pour la cuisine n'a pas de sens sur une bouteille.
                    if (ligne.produit_id) {
                        ligne.notes = '';
                    }
                },

                prixDe(type, id) {
                    const liste = type === 'bar' ? this.produits : this.menu;
                    const article = liste.find((a) => a.id === id);

                    return article ? article.prix : 0;
                },

                recalculer(index) {
                    const ligne = this.lignes[index];
                    const type = ligne.produit_id ? 'bar' : 'plat';
                    const id = ligne.produit_id || ligne.prestation_id;
                    const prix = this.prixDe(type, id);
                    if (prix) ligne.prix_unitaire = prix;
                },

                ajouterLigne() {
                    this.lignes.push({
                        selection: '',
                        prestation_id: '',
                        produit_id: '',
                        quantite: 1,
                        prix_unitaire: 0,
                        notes: '',
                    });
                },

                supprimerLigne(index) {
                    if (this.lignes.length > 1) {
                        this.lignes.splice(index, 1);
                    }
                },

                format(montant) {
                    return new Intl.NumberFormat('fr-FR').format(parseInt(montant) || 0);
                },
            }));

            Alpine.data('restaurantClientPicker', () => ({
                query: '',
                results: [],
                open: false,
                selected: null,

                async search() {
                    if (this.query.trim().length < 2) {
                        this.results = [];
                        return;
                    }

                    // Ignore les réponses obsolètes : la sélection reste stable.
                    const requete = (this.requeteClient = (this.requeteClient || 0) + 1);

                    try {
                        const response = await fetch(
                            `{{ route('dashboard.restaurant.clients.recherche') }}?q=${encodeURIComponent(this.query)}`,
                            { headers: { 'Accept': 'application/json' } }
                        );
                        const data = await response.json();

                        if (requete !== this.requeteClient) return;

                        this.results = data;
                        this.open = data.length > 0;
                    } catch (e) {
                        this.results = [];
                    }
                },

                choisir(client) {
                    this.selected = client;
                    this.results = [];
                    this.open = false;
                    this.query = '';
                },

                effacer() {
                    this.selected = null;
                    this.results = [];
                },
            }));
        });
    </script>
    @endpush
</x-dashboard-layout>
