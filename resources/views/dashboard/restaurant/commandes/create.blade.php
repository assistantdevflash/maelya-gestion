<x-dashboard-layout>
    <div class="max-w-6xl mx-auto space-y-5"
         x-data="restaurantCommandeForm(@js($menuData), @js($produitsData), @js($tablesData), @js($tablePreselectionnee), @js($typeServiceOld ?? 'sur_place'), @js($lignesOld ?? []), @js($codeInitial ?? null))"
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

        @if(session('error'))
            <div class="alert-error">{{ session('error') }}</div>
        @endif

        {{-- `submit` intercepté : une touche Entrée dans un champ passe aussi par
             la vérification, sinon elle contournerait le contrôle de la table. --}}
        <form method="POST" action="{{ route('dashboard.restaurant.commandes.store') }}"
              x-ref="formulaire" @submit.prevent="soumettre()" class="space-y-5">
            @csrf

            {{-- Service --}}
            <div class="card p-5 space-y-4 overflow-visible">
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Service</h2>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                    @foreach(\App\Models\RestaurantCommande::TYPES_SERVICE as $code => $label)
                        <label class="cursor-pointer">
                            <input type="radio" name="type_service" value="{{ $code }}" x-model="typeService"
                                   @change="tableErreur = ''" class="peer sr-only">
                            <span class="block cursor-pointer rounded-xl border border-gray-200 dark:border-slate-600 px-3 py-2 text-center text-sm
                                         text-gray-700 dark:text-slate-300
                                         peer-checked:border-primary-600 peer-checked:bg-primary-600 peer-checked:text-white
                                         peer-checked:font-semibold">
                                {{ $label }}
                            </span>
                        </label>
                    @endforeach
                </div>

                <div x-show="typeService === 'sur_place'" x-cloak x-ref="blocTable"
                     :class="tableErreur ? 'ring-2 ring-red-200 dark:ring-red-900/40 rounded-xl p-2 -m-2' : ''"
                     class="space-y-2">
                    <label class="form-label">Table *</label>
                    <input type="hidden" name="table_id" :value="tableId">
                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
                        <template x-for="table in tables" :key="table.id">
                            <button type="button" @click="!table.occupee && (tableId = table.id, tableErreur = '')"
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
                    {{-- Erreur détectée dans le navigateur : affichée sans attendre
                         un aller-retour serveur (une seconde de latence sur mobile). --}}
                    <p x-show="tableErreur !== ''" x-cloak x-text="tableErreur"
                       class="text-xs font-medium text-red-600 dark:text-red-400"></p>
                    @error('table_id')
                        <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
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

                <div x-data="restaurantClientPicker(@js($clientOld ?? null))" class="relative">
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

            {{-- Poste de prise de commande : catalogue à gauche, commande à droite --}}
            <div class="grid grid-cols-1 lg:grid-cols-5 gap-5 items-start">
                <div class="lg:col-span-3 space-y-3">
                    <div class="card p-4 space-y-3">
                        <div class="relative">
                            <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                            <input type="text" x-model="recherche" @keydown.enter.prevent="ajouterPremier()"
                                   placeholder="Rechercher un plat, une boisson…"
                                   class="form-input pl-10 dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100"
                                   autocomplete="off">
                        </div>

                        <div class="flex gap-1.5 p-1 bg-gray-100/80 dark:bg-slate-700/50 rounded-xl">
                            <button type="button" @click="changerOnglet('carte')"
                                    :class="onglet === 'carte' ? 'bg-white dark:bg-slate-800 text-primary-700 dark:text-primary-300 shadow-sm' : 'text-gray-500 hover:text-gray-700 dark:text-slate-400'"
                                    class="flex-1 py-2 rounded-lg text-sm font-semibold transition">
                                Carte <span class="text-[11px] opacity-70" x-text="'(' + carte.length + ')'"></span>
                            </button>
                            <button type="button" @click="changerOnglet('bar')" x-show="bar.length > 0"
                                    :class="onglet === 'bar' ? 'bg-white dark:bg-slate-800 text-primary-700 dark:text-primary-300 shadow-sm' : 'text-gray-500 hover:text-gray-700 dark:text-slate-400'"
                                    class="flex-1 py-2 rounded-lg text-sm font-semibold transition">
                                Bar <span class="text-[11px] opacity-70" x-text="'(' + bar.length + ')'"></span>
                            </button>
                        </div>

                        <div class="flex gap-1.5 overflow-x-auto pb-1" x-show="sections.length > 1">
                            <button type="button" @click="sectionActive = ''"
                                    :class="sectionActive === '' ? 'text-white shadow-sm' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-slate-300 hover:bg-gray-200 dark:hover:bg-slate-600'"
                                    :style="sectionActive === '' ? 'background: linear-gradient(135deg, #9333ea, #ec4899);' : ''"
                                    class="px-3 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition">Tout</button>
                            <template x-for="section in sections" :key="section">
                                <button type="button" @click="sectionActive = section"
                                        :class="sectionActive === section ? 'text-white shadow-sm' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-slate-300 hover:bg-gray-200 dark:hover:bg-slate-600'"
                                        :style="sectionActive === section ? 'background: linear-gradient(135deg, #9333ea, #ec4899);' : ''"
                                        class="px-3 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition"
                                        x-text="section"></button>
                            </template>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        <template x-for="article in articlesAffiches" :key="article.cle">
                            <button type="button" @click="ajouter(article)" :disabled="article.rupture"
                                    :class="[
                                        quantiteDe(article) > 0 ? 'ring-2 ring-primary-400 bg-primary-50/30' : '',
                                        article.rupture ? 'opacity-50 cursor-not-allowed grayscale' : 'hover:ring-1 hover:ring-primary-300 active:scale-[0.97]'
                                    ]"
                                    :title="article.rupture ? 'Produit en rupture de stock' : ''"
                                    class="card p-3 text-left transition-all duration-200 min-w-0 overflow-hidden">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-sm font-semibold text-gray-900 dark:text-white leading-tight line-clamp-2" x-text="article.nom"></p>
                                    <span x-show="quantiteDe(article) > 0" x-text="quantiteDe(article)"
                                          class="min-w-[20px] h-5 px-1 rounded-full text-[10px] font-bold text-white flex items-center justify-center flex-shrink-0"
                                          style="background: linear-gradient(135deg, #9333ea, #ec4899);"></span>
                                </div>
                                <p class="text-[11px] text-gray-400 dark:text-slate-500 mt-0.5 truncate" x-text="article.section"></p>
                                <div class="flex items-center justify-between gap-1 mt-2">
                                    <span class="text-sm font-bold text-primary-600 dark:text-primary-400 whitespace-nowrap" x-text="format(article.prix) + ' F'"></span>
                                    <span x-show="article.type === 'bar'" x-text="article.rupture ? 'rupture' : article.stock + ' stk'"
                                          :class="article.rupture ? 'text-red-500' : 'text-gray-400 dark:text-slate-500'"
                                          class="text-[10px] whitespace-nowrap"></span>
                                </div>
                            </button>
                        </template>
                    </div>

                    <div x-show="articlesAffiches.length === 0" class="card p-6 text-center space-y-1">
                        {{-- Filtre sans résultat --}}
                        <p x-show="recherche.trim() !== '' || sectionActive !== ''" class="text-sm text-gray-500 dark:text-slate-400">
                            Aucun article ne correspond à « <span class="font-semibold" x-text="recherche"></span> ».
                        </p>
                        {{-- Onglet réellement vide --}}
                        <p x-show="recherche.trim() === '' && sectionActive === '' && articles.length === 0"
                           class="text-sm text-gray-500 dark:text-slate-400">
                            <span x-show="onglet === 'carte'">La carte est vide : créez vos plats dans</span>
                            <span x-show="onglet === 'bar'">Aucun produit n'est proposé au bar. Vérifiez</span>
                            <a href="{{ route('dashboard.restaurant.menu') }}" x-show="onglet === 'carte'" class="underline">Menu</a>
                            <a href="{{ route('dashboard.produits.index') }}" x-show="onglet === 'bar'" class="underline">Produits</a>.
                        </p>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="card p-4 space-y-3 lg:sticky lg:top-4">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider">Commande</h2>
                            <span class="text-sm font-bold text-primary-600 dark:text-primary-400" x-text="format(totalNet) + ' FCFA'"></span>
                        </div>

                        <div class="space-y-2">
                            <template x-for="(ligne, index) in lignes" :key="ligne.cle">
                                <div class="rounded-xl border border-gray-200 dark:border-slate-600 p-2.5 space-y-2 bg-gray-50/40 dark:bg-slate-800/30">
                                    <input type="hidden" :name="`lignes[${index}][prestation_id]`" :value="ligne.prestation_id">
                                    <input type="hidden" :name="`lignes[${index}][produit_id]`" :value="ligne.produit_id">
                                    <input type="hidden" :name="`lignes[${index}][quantite]`" :value="ligne.quantite">

                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-sm font-medium text-gray-900 dark:text-white truncate">
                                                <span x-text="ligne.nom"></span>
                                                <span x-show="ligne.produit_id" class="ml-1 text-[10px] font-semibold uppercase tracking-wide text-amber-600 dark:text-amber-400">Bar</span>
                                            </p>
                                            <p class="text-[11px] text-gray-400 dark:text-slate-500" x-text="format(ligne.prix_unitaire) + ' F l’unité'"></p>
                                        </div>
                                        <span class="text-sm font-semibold text-gray-900 dark:text-white whitespace-nowrap"
                                              x-text="format(ligne.prix_unitaire * ligne.quantite) + ' F'"></span>
                                    </div>

                                    <div class="flex items-center gap-1.5">
                                        <button type="button" @click="decrementer(index)" class="w-7 h-7 rounded-lg border border-gray-200 dark:border-slate-600 text-gray-500 hover:text-gray-800 dark:hover:text-gray-200 flex items-center justify-center" title="Retirer un">−</button>
                                        <span class="min-w-[24px] text-center text-sm font-semibold text-gray-900 dark:text-white" x-text="ligne.quantite"></span>
                                        <button type="button" @click="incrementer(index)" class="w-7 h-7 rounded-lg border border-gray-200 dark:border-slate-600 text-gray-500 hover:text-gray-800 dark:hover:text-gray-200 flex items-center justify-center" title="Ajouter un">+</button>
                                        <button type="button" @click="retirer(index)" class="ml-auto text-gray-300 hover:text-red-500" title="Retirer la ligne">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>

                                    <input type="text" x-show="!ligne.produit_id" :name="`lignes[${index}][notes]`" x-model="ligne.notes"
                                           maxlength="255" placeholder="Note pour la cuisine…"
                                           class="form-input text-xs dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
                                </div>
                            </template>
                        </div>

                        <p x-show="lignes.length === 0" class="text-xs text-gray-400 dark:text-slate-500">
                            Touchez une tuile pour composer la commande.
                        </p>

                        {{-- Code de réduction / avoir --}}
                        <div class="pt-3 border-t border-gray-100 dark:border-slate-700 space-y-2">
                            <label class="form-label text-xs">Code de réduction ou avoir</label>
                            <div class="flex flex-wrap gap-2">
                                <input type="text" x-model="codeSaisi" @keydown.enter.prevent="appliquerCode()"
                                       :disabled="codeApplique !== null"
                                       maxlength="50" autocomplete="off"
                                       placeholder="Ex : PROMO10"
                                       class="form-input flex-1 min-w-[9rem] uppercase dark:bg-slate-800 dark:border-slate-600 dark:text-gray-100">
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
                                Code <span class="font-semibold" x-text="codeApplique?.code"></span>
                                (<span x-text="codeApplique?.libelle"></span>) — remise recalculée sur l’addition.
                            </p>

                            <p x-show="! codeApplique" class="text-xs text-gray-400 dark:text-slate-500">
                                Un avoir client ou un code promo est déduit de l’addition.
                            </p>

                            <input type="hidden" name="code_reduction" :value="codeApplique ? codeApplique.code : ''">
                        </div>

                        {{-- Totaux --}}
                        <div class="pt-3 border-t border-gray-100 dark:border-slate-700 space-y-1.5 text-sm">
                            <div class="flex items-center justify-between text-gray-500 dark:text-slate-400">
                                <span>Sous-total</span>
                                <span class="font-semibold text-gray-900 dark:text-white" x-text="format(total) + ' F'"></span>
                            </div>
                            <div x-show="remise > 0" x-cloak class="flex items-center justify-between text-emerald-600 dark:text-emerald-400">
                                <span>Remise</span>
                                <span class="font-semibold" x-text="'− ' + format(remise) + ' F'"></span>
                            </div>
                            <div class="flex items-center justify-between pt-1.5 border-t border-gray-100 dark:border-slate-700">
                                <span class="font-semibold text-gray-900 dark:text-white">Total à payer</span>
                                <span class="text-lg font-bold text-primary-600 dark:text-primary-400" x-text="format(totalNet) + ' FCFA'"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('dashboard.restaurant.commandes.index') }}" class="btn-ghost">Annuler</a>
                <button type="submit"
                        :disabled="lignes.length === 0 || envoi"
                        :class="lignes.length === 0 || envoi ? 'opacity-50 cursor-not-allowed' : ''"
                        class="btn-primary">
                    <svg x-show="! envoi" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <svg x-show="envoi" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span x-text="envoi ? 'Ouverture…' : 'Ouvrir la commande'"></span>
                </button>
            </div>
        </form>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('restaurantCommandeForm', (menu, produits, tables, tablePreselectionnee, typeServiceOld, lignesOld, codeInitial) => ({
                menu: menu || [],
                produits: produits || [],
                tables: tables || [],
                typeService: typeServiceOld || 'sur_place',
                tableId: tablePreselectionnee || '',
                recherche: '',
                onglet: 'carte',
                sectionActive: '',
                codeSaisi: codeInitial?.code ?? '',
                codeApplique: codeInitial || null,
                codeErreur: '',
                chargementCode: false,
                tableErreur: '',
                envoi: false,
                // Le panier est la source de vérité : les champs soumis en
                // découlent (mêmes noms qu'avant, validation serveur inchangée).
                lignes: [],

                init() {
                    // Une table cliquée depuis la salle arrive par l'URL.
                    if (this.tableId) {
                        const table = this.tables.find((t) => t.id === this.tableId);
                        if (! table || table.occupee) {
                            this.tableId = '';
                        }
                    }

                    this.restaurerLignes(lignesOld || []);
                },

                /**
                 * Recharge la composition après une erreur de validation
                 * (table oubliée, table occupée, code refusé…).
                 *
                 * Prix et libellés sont relus dans le catalogue transmis :
                 * seuls identifiants, quantités et notes viennent du formulaire.
                 */
                restaurerLignes(lignes) {
                    this.lignes = lignes.map((ligne) => {
                        const quantite = parseInt(ligne.quantite) || 1;
                        const notes = ligne.notes || '';

                        if (ligne.produit_id) {
                            const produit = this.produits.find((p) => p.id === ligne.produit_id);
                            if (! produit) return null;

                            return {
                                cle: 'bar:' + produit.id,
                                prestation_id: '',
                                produit_id: produit.id,
                                nom: produit.nom,
                                prix_unitaire: produit.prix,
                                quantite,
                                notes,
                            };
                        }

                        if (ligne.prestation_id) {
                            const plat = this.menu.find((p) => p.id === ligne.prestation_id);
                            if (! plat) return null;

                            return {
                                cle: 'plat:' + plat.id,
                                prestation_id: plat.id,
                                produit_id: '',
                                nom: plat.nom,
                                prix_unitaire: plat.prix,
                                quantite,
                                notes,
                            };
                        }

                        // Ligne dont l'article a disparu du catalogue : ignorée.
                        return null;
                    }).filter(Boolean);

                    // Un onglet vide cacherait la composition restaurée.
                    if (this.onglet === 'carte' && this.carte.length === 0 && this.bar.length > 0) {
                        this.onglet = 'bar';
                    }
                },

                get carte() {
                    return this.menu.map((plat) => ({
                        ...plat,
                        type: 'carte',
                        cle: 'plat:' + plat.id,
                        stock: null,
                        rupture: false,
                    }));
                },

                get bar() {
                    return this.produits.map((produit) => ({
                        ...produit,
                        type: 'bar',
                        cle: 'bar:' + produit.id,
                        rupture: produit.stock <= 0,
                    }));
                },

                get articles() {
                    return this.onglet === 'bar' ? this.bar : this.carte;
                },

                get sections() {
                    return [...new Set(this.articles.map((article) => article.section))];
                },

                get articlesAffiches() {
                    const q = this.recherche.trim().toLowerCase();

                    const correspond = (article) => q === ''
                        || article.nom.toLowerCase().includes(q)
                        || article.section.toLowerCase().includes(q);

                    const dansLOnglet = this.articles.filter(
                        (article) => (this.sectionActive === '' || article.section === this.sectionActive) && correspond(article)
                    );

                    // Une recherche sans résultat dans l'onglet courant ne doit
                    // pas être une impasse : on cherche alors aussi dans l'autre.
                    if (q !== '' && dansLOnglet.length === 0) {
                        return [...this.carte, ...this.bar].filter(correspond);
                    }

                    return dansLOnglet;
                },

                /** Total des articles, avant remise. */
                get total() {
                    return this.lignes.reduce(
                        (total, ligne) => total + ((parseInt(ligne.quantite) || 0) * (parseInt(ligne.prix_unitaire) || 0)),
                        0
                    );
                },

                /**
                 * Remise du code appliqué, recalculée sur l'addition courante :
                 * un pourcentage suit les lignes ajoutées, un montant fixe
                 * reste acquis. Le plafond éventuel est respecté.
                 */
                get remise() {
                    const code = this.codeApplique;

                    if (! code) return 0;

                    const brut = this.total;
                    let remise = code.type === 'pourcentage'
                        ? Math.round(brut * Number(code.valeur) / 100)
                        : Math.min(Number(code.valeur) || 0, brut);

                    if (code.plafond !== null && code.plafond !== undefined) {
                        remise = Math.min(remise, Number(code.plafond));
                    }

                    return Math.max(0, Math.min(remise, brut));
                },

                get totalNet() {
                    return Math.max(0, this.total - this.remise);
                },

                async appliquerCode() {
                    const code = this.codeSaisi.trim();

                    if (code === '') return;

                    if (this.total <= 0) {
                        this.codeErreur = 'Ajoutez d’abord un article : la remise se calcule sur l’addition.';
                        return;
                    }

                    this.chargementCode = true;
                    this.codeErreur = '';

                    const champClient = this.$el.querySelector('input[name="client_id"]');

                    try {
                        const response = await fetch('{{ route('dashboard.restaurant.commandes.code-reduction') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                            },
                            body: JSON.stringify({
                                code,
                                total: this.total,
                                client_id: champClient && champClient.value ? champClient.value : null,
                            }),
                        });

                        const data = await response.json();

                        if (! response.ok) {
                            this.codeErreur = data.error || 'Code de réduction invalide.';
                            return;
                        }

                        this.codeApplique = data;
                        this.codeSaisi = data.code;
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

                quantiteDe(article) {
                    const ligne = this.lignes.find((l) => l.cle === article.cle);

                    return ligne ? ligne.quantite : 0;
                },

                /* Un clic = une unité ; recliquer incrémente au lieu de dupliquer. */
                ajouter(article) {
                    if (article.rupture) return;

                    const ligne = this.lignes.find((l) => l.cle === article.cle);

                    if (ligne) {
                        ligne.quantite++;
                        return;
                    }

                    this.lignes.push({
                        cle: article.cle,
                        prestation_id: article.type === 'carte' ? article.id : '',
                        produit_id: article.type === 'bar' ? article.id : '',
                        nom: article.nom,
                        prix_unitaire: article.prix,
                        quantite: 1,
                        notes: '',
                    });
                },

                /* Entrée dans la recherche = premier résultat disponible. */
                ajouterPremier() {
                    const premier = this.articlesAffiches.find((article) => ! article.rupture);

                    if (premier) this.ajouter(premier);
                },

                incrementer(index) {
                    this.lignes[index].quantite++;
                },

                decrementer(index) {
                    if (this.lignes[index].quantite > 1) {
                        this.lignes[index].quantite--;
                    } else {
                        this.retirer(index);
                    }
                },

                retirer(index) {
                    this.lignes.splice(index, 1);
                },

                changerOnglet(onglet) {
                    this.onglet = onglet;
                    this.sectionActive = '';
                },

                /**
                 * Soumission contrôlée.
                 *
                 * Le cas le plus fréquent — table oubliée pour un service sur
                 * place — est tranché ici : le message s'affiche immédiatement,
                 * sans l'aller-retour serveur qui donnait l'impression que rien
                 * ne se passait. Le serveur revalide de toute façon.
                 */
                soumettre() {
                    this.tableErreur = '';

                    if (this.typeService === 'sur_place' && ! this.tableId) {
                        this.tableErreur = this.tables.length === 0
                            ? 'Aucune table active : créez la salle avant d\'ouvrir une commande sur place.'
                            : 'Choisissez une table pour un service sur place.';

                        this.$nextTick(() => this.$refs.blocTable?.scrollIntoView({ behavior: 'smooth', block: 'center' }));

                        return;
                    }

                    // `submit()` natif : on a déjà tout vérifié, et cela évite
                    // de repasser par ce gestionnaire (boucle infinie).
                    this.envoi = true;
                    this.$refs.formulaire.submit();
                },

                format(montant) {
                    return new Intl.NumberFormat('fr-FR').format(parseInt(montant) || 0);
                },
            }));

            Alpine.data('restaurantClientPicker', (clientInitial) => ({
                query: '',
                results: [],
                open: false,
                selected: clientInitial || null,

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
