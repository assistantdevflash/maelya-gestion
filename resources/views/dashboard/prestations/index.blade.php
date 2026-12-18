<x-dashboard-layout>
    <div x-data="prestationsPage"
         @open-prestation.window="ouvrirCreation()"
         @open-prestation-with-cat.window="ouvrirCreationDansCategorie($event.detail.categorieId)"
         @edit-prestation.window="ouvrirEdition($event.detail)">
        {{-- Message d'action (succès / erreur) : reste hors de la zone, sinon il disparaîtrait au re-rendu.
             Replié à 0 (`maelya-retour`), il pousse la page en douceur quand il s'affiche. --}}
        <div data-prestations-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>
        {{-- La zone porte elle-même l'espacement des sections : ses enfants sont
             remplacés en bloc à chaque mutation. --}}
        <div data-prestations-zone class="space-y-5">
            @include('dashboard.prestations._contenu')
        </div>

        {{-- Modal Prestation (création / édition) --}}
        <div x-show="show"
             x-cloak
             class="modal-backdrop"
             @keydown.escape.window="showNewCat ? showNewCat = false : fermer()">
            <div class="modal max-w-lg" x-transition @click.stop>
                <div class="modal-header">
                    <h3 class="modal-title" x-text="isEdit ? 'Modifier la prestation' : 'Nouvelle prestation'"></h3>
                    <button type="button" @click="fermer()" class="btn-icon" aria-label="Fermer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
                <div class="modal-body">
                    <form x-ref="formulaire" :action="formAction" method="POST" data-ajax
                          @submit.prevent="soumettre()" class="space-y-4">
                        @csrf
                        <template x-if="isEdit">
                            <input type="hidden" name="_method" value="PUT">
                        </template>

                        {{-- Erreur sans champ associé (session expirée, réseau, serveur…) --}}
                        <div x-show="erreurGlobale" class="alert-error text-sm" role="alert">
                            <span x-text="erreurGlobale"></span>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Catégorie *</label>
                            <template x-if="catFixe">
                                <input type="hidden" name="categorie_prestation_id" :value="form.categorie_prestation_id">
                            </template>
                            <select name="categorie_prestation_id" required x-model="form.categorie_prestation_id" :disabled="catFixe" class="form-select"
                                    :class="[catFixe ? 'opacity-60 cursor-not-allowed bg-gray-50' : '', erreurs.categorie_prestation_id ? 'border-red-400' : '']">
                                <option value="">Choisir une catégorie...</option>
                                <template x-for="cat in categories" :key="cat.id">
                                    <option :value="cat.id" x-text="cat.nom"></option>
                                </template>
                            </select>
                            <button type="button" x-show="!catFixe"
                                    @click="showNewCat = true; newCatNom = ''; newCatErreur = ''; $nextTick(() => $refs.newCatInput && $refs.newCatInput.focus())"
                                    class="mt-1.5 text-xs text-primary-600 hover:text-primary-700 dark:text-primary-400 dark:hover:text-primary-300 font-medium flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                                </svg>
                                Créer une catégorie
                            </button>
                            <p x-show="erreurs.categorie_prestation_id" x-text="erreurs.categorie_prestation_id?.[0]" class="form-error"></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Nom de la prestation *</label>
                            <input type="text" name="nom" required maxlength="150"
                                   x-model="form.nom" class="form-input"
                                   :class="erreurs.nom ? 'border-red-400' : ''"
                                   placeholder="Ex: Soin hydratant visage">
                            <p x-show="erreurs.nom" x-text="erreurs.nom?.[0]" class="form-error"></p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="form-group">
                                <label class="form-label">Prix (FCFA) *</label>
                                <input type="number" name="prix" required min="0" step="100"
                                       x-model="form.prix" class="form-input"
                                       :class="erreurs.prix ? 'border-red-400' : ''" placeholder="15000">
                                <p x-show="erreurs.prix" x-text="erreurs.prix?.[0]" class="form-error"></p>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Durée (minutes)</label>
                                <input type="number" name="duree" min="5" max="480"
                                       x-model="form.duree" class="form-input"
                                       :class="erreurs.duree ? 'border-red-400' : ''" placeholder="60">
                                <p x-show="erreurs.duree" x-text="erreurs.duree?.[0]" class="form-error"></p>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Description</label>
                            <textarea name="description" rows="2" maxlength="500"
                                      x-model="form.description" class="form-textarea"
                                      :class="erreurs.description ? 'border-red-400' : ''"
                                      placeholder="Décrivez cette prestation..."></textarea>
                            <p x-show="erreurs.description" x-text="erreurs.description?.[0]" class="form-error"></p>
                        </div>

                        <template x-if="isEdit">
                            <div class="flex items-center gap-2">
                                <input type="hidden" name="actif" value="0">
                                <input type="checkbox" id="modal-actif" name="actif" value="1"
                                       x-bind:checked="form.actif"
                                       class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                <label for="modal-actif" class="text-sm text-gray-700">Prestation active (visible en caisse)</label>
                            </div>
                        </template>

                        <div class="flex gap-3 pt-2">
                            <button type="button" @click="fermer()" :disabled="enCours" class="btn btn-outline flex-1 justify-center">Annuler</button>
                            <button type="submit" :disabled="enCours" class="btn-primary flex-1 justify-center disabled:opacity-60 disabled:cursor-wait">
                                <span x-show="enCours" class="spinner spinner-sm" aria-hidden="true"></span>
                                <span x-text="enCours ? 'Enregistrement…' : 'Enregistrer'"></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Sous-modal : Créer une catégorie --}}
            <div x-show="showNewCat"
                 x-cloak
                 class="fixed inset-0 z-[70] flex items-center justify-center px-4"
                 x-transition:enter="transition ease-out duration-150"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="transition ease-in duration-100"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0">
                <div class="absolute inset-0 bg-black/40" @click="showNewCat = false"></div>
                <div class="relative bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-sm p-6 space-y-4"
                     @click.stop
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 scale-95"
                     x-transition:enter-end="opacity-100 scale-100">
                    <div class="flex items-center justify-between">
                        <h4 class="font-semibold text-gray-900 dark:text-gray-100">Nouvelle catégorie</h4>
                        <button type="button" @click="showNewCat = false" class="btn-icon text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nom de la catégorie *</label>
                        <input type="text" x-model="newCatNom"
                               @keydown.enter.prevent="createCategorie()"
                               x-ref="newCatInput"
                               class="form-input" placeholder="Ex: Soins visage" maxlength="100" autocomplete="off">
                        <p x-show="newCatErreur" x-text="newCatErreur" class="text-xs text-red-500 mt-1"></p>
                    </div>
                    <div class="flex gap-3">
                        <button type="button" @click="showNewCat = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="button" @click="createCategorie()"
                                :disabled="newCatLoading || !newCatNom.trim()"
                                class="btn-primary flex-1 justify-center disabled:opacity-60 disabled:cursor-not-allowed">
                            <template x-if="newCatLoading">
                                <svg class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                </svg>
                            </template>
                            <span x-show="!newCatLoading">Créer et sélectionner</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('prestationsPage', () => ({
                // Modale de création / édition
                show: false,
                isEdit: false,
                catFixe: false,
                formAction: '{{ route('dashboard.prestations.store') }}',
                form: { categorie_prestation_id: '', nom: '', prix: '', duree: '', description: '', actif: true },
                categories: @js($categoriesModal),
                erreurs: {},
                erreurGlobale: '',
                enCours: false,

                // Sous-modale « Créer une catégorie »
                showNewCat: false,
                newCatNom: '',
                newCatLoading: false,
                newCatErreur: '',

                // Actions unitaires de la liste (basculer, supprimer, catégories)
                actionEnCours: false,
                zone: null,
                retour: null,

                init() {
                    this.zone = this.$el.querySelector('[data-prestations-zone]');
                    this.retour = this.$el.querySelector('[data-prestations-retour]');

                    // Formulaires de la liste marqués `data-ajax` (basculer,
                    // supprimer, renommer / créer une catégorie) : même route,
                    // le serveur répond le fragment re-rendu + le message.
                    this.$el.addEventListener('submit', (e) => {
                        const form = e.target;

                        if (!(form instanceof HTMLFormElement) || ! form.hasAttribute('data-ajax')) return;
                        if (! this.zone || ! this.zone.contains(form)) return;

                        e.preventDefault();
                        this.envoyerAction(form);
                    });
                },

                // ── Modale de création / édition ─────────────────────────────
                ouvrirCreation() {
                    this.isEdit = false;
                    this.catFixe = false;
                    this.formAction = '{{ route('dashboard.prestations.store') }}';
                    this.form = { categorie_prestation_id: '', nom: '', prix: '', duree: '', description: '', actif: true };
                    this.erreurs = {};
                    this.erreurGlobale = '';
                    this.show = true;
                },

                ouvrirCreationDansCategorie(categorieId) {
                    this.ouvrirCreation();
                    this.form.categorie_prestation_id = categorieId;
                    this.catFixe = true;
                },

                ouvrirEdition(detail) {
                    this.isEdit = true;
                    this.catFixe = false;
                    this.formAction = '{{ url('dashboard/prestations') }}/' + detail.id;
                    this.form = {
                        categorie_prestation_id: detail.categorie_prestation_id,
                        nom: detail.nom,
                        prix: detail.prix,
                        duree: detail.duree || '',
                        description: detail.description || '',
                        actif: !! detail.actif,
                    };
                    this.erreurs = {};
                    this.erreurGlobale = '';
                    this.show = true;
                },

                fermer() {
                    if (this.enCours) return;
                    this.show = false;
                    this.showNewCat = false;
                },

                async soumettre() {
                    if (this.enCours) return;

                    this.enCours = true;
                    this.erreurs = {};
                    this.erreurGlobale = '';

                    const resultat = await window.maelyaAjax.envoyer(this.formAction, {
                        body: new FormData(this.$refs.formulaire),
                    });

                    if (resultat.ok) {
                        this.appliquer(resultat);
                        this.show = false;
                        window.maelyaAjax.message(this.retour, resultat.message);
                    } else if (resultat.status === 422) {
                        // Messages de lang/fr/validation.php, champ par champ.
                        this.erreurs = resultat.data.errors || {};
                        this.erreurGlobale = 'Veuillez corriger les champs signalés.';
                    } else {
                        this.erreurGlobale = resultat.message;
                    }

                    this.enCours = false;
                },

                // ── Actions unitaires de la liste ────────────────────────────
                async envoyerAction(form) {
                    if (this.actionEnCours) return;

                    this.actionEnCours = true;
                    const bouton = form.querySelector('button[type="submit"]');
                    if (bouton) bouton.disabled = true;

                    const resultat = await window.maelyaAjax.envoyer(form.action, { body: new FormData(form) });

                    if (resultat.ok) {
                        this.appliquer(resultat);
                        window.maelyaAjax.message(this.retour, resultat.message);
                    } else {
                        if (bouton) bouton.disabled = false;
                        window.maelyaAjax.message(this.retour, resultat.message, 'error');
                    }

                    this.actionEnCours = false;
                },

                // ── Création éclair d'une catégorie depuis la modale ─────────
                async createCategorie() {
                    if (! this.newCatNom.trim() || this.newCatLoading) return;

                    this.newCatLoading = true;
                    this.newCatErreur = '';

                    const donnees = new FormData();
                    donnees.append('nom', this.newCatNom.trim());

                    const resultat = await window.maelyaAjax.envoyer('{{ route('dashboard.categories-prestations.store') }}', { body: donnees });

                    if (! resultat.ok) {
                        this.newCatErreur = resultat.data?.errors?.nom?.[0] || resultat.message || 'Erreur lors de la création.';
                        this.newCatLoading = false;
                        return;
                    }

                    this.appliquer(resultat);
                    this.form.categorie_prestation_id = resultat.data.id || '';
                    this.newCatNom = '';
                    this.showNewCat = false;
                    this.newCatLoading = false;
                },

                /** Remplace la liste par le fragment serveur et resynchronise la modale. */
                appliquer(resultat) {
                    if (resultat.data.html && this.zone) {
                        this.zone.innerHTML = resultat.data.html;
                        // La ligne ajoutée ou modifiée est mise en évidence dans la liste.
                        window.maelyaAjax.surligner(this.zone, resultat.data.cible);
                    }

                    if (Array.isArray(resultat.data.categories)) this.categories = resultat.data.categories;
                },
            }));
        });
    </script>
    @endpush
</x-dashboard-layout>
