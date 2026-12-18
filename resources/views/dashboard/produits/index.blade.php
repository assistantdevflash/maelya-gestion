<x-dashboard-layout>
    {{-- Page « Produits » : les mutations (formulaire produit, actions groupées,
         suppression, catégories) renvoient un fragment serveur remplacé ici,
         sans rechargement. --}}
    <div x-data="produitsPage" @toast.window="afficherToast($event)" @produits-maj="appliquer($event.detail)">
        @if(session('import_erreurs') && count(session('import_erreurs')))
        <div class="alert-error">
            <p class="font-semibold mb-1">Lignes ignorées :</p>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach(session('import_erreurs') as $err)
                <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-produits-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-produits-zone class="space-y-5">
            @include('dashboard.produits._contenu')
        </div>

    {{-- Modal Produit (création / édition) --}}
    <div x-data="{
            show: false,
            isEdit: false,
            enCours: false,
            erreurs: {},
            erreurGlobale: '',
            categories: @js($categories->map(fn ($cat) => ['id' => $cat->id, 'nom' => $cat->nom])->values()),
            formAction: '{{ route('dashboard.produits.store') }}',
            form: { categorie_id: '', nom: '', reference: '', code_barre: '', prix_achat: '', prix_vente: '', stock: 0, seuil_alerte: 5, unite: 'pièce', description: '', description_courte: '', visible_boutique: true, featured: false, photo_url: '' },
            resetForm() {
                this.isEdit = false;
                this.erreurs = {};
                this.erreurGlobale = '';
                this.formAction = '{{ route('dashboard.produits.store') }}';
                this.form = { categorie_id: '', nom: '', reference: '', code_barre: '', prix_achat: '', prix_vente: '', stock: 0, seuil_alerte: 5, unite: 'pièce', description: '', description_courte: '', visible_boutique: true, featured: false, photo_url: '' };
            },
            /** Enregistre le produit sans recharger : le serveur renvoie le fragment de la liste. */
            async enregistrer(e) {
                if (this.enCours) return;

                this.enCours = true;
                this.erreurs = {};
                this.erreurGlobale = '';

                const resultat = await window.maelyaAjax.envoyer(this.formAction, { body: new FormData(e.target) });

                if (resultat.ok) {
                    this.show = false;
                    this.$dispatch('produits-maj', resultat);
                } else if (resultat.status === 422 && resultat.data.errors) {
                    this.erreurs = resultat.data.errors;
                    this.erreurGlobale = Object.values(resultat.data.errors).flat().join(' ');
                } else {
                    this.erreurGlobale = resultat.message;
                }

                this.enCours = false;
            },
            init() {
                window.addEventListener('open-produit', () => { this.resetForm(); this.show = true; });
                // Catégories ajoutées / renommées pendant que la page est ouverte
                window.addEventListener('produits-categories', (e) => {
                    this.categories = e.detail;
                    if (! this.categories.some((cat) => cat.id === this.form.categorie_id)) {
                        this.form.categorie_id = '';
                    }
                });
                window.addEventListener('edit-produit', (e) => {
                    this.isEdit = true;
                    this.formAction = '{{ url('dashboard/produits') }}/' + e.detail.id;
                    this.form = {
                        categorie_id: e.detail.categorie_id,
                        nom: e.detail.nom,
                        reference: e.detail.reference,
                        code_barre: e.detail.code_barre || '',
                        prix_achat: e.detail.prix_achat || '',
                        prix_vente: e.detail.prix_vente,
                        stock: e.detail.stock,
                        seuil_alerte: e.detail.seuil_alerte,
                        unite: e.detail.unite,
                        description: e.detail.description,
                        description_courte: e.detail.description_courte || '',
                        visible_boutique: e.detail.visible_boutique !== false,
                        featured: e.detail.featured === true || e.detail.featured === 'true',
                        photo_url: e.detail.photo_url || ''
                    };
                    this.show = true;
                    // Charger les images de galerie
                    setTimeout(() => loadGalerie(e.detail.id), 100);
                });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal max-w-lg" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title" x-text="isEdit ? 'Modifier le produit' : 'Nouveau produit'"></h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form id="produit-form" :action="formAction" method="POST" enctype="multipart/form-data"
                      class="space-y-4" @submit.prevent="enregistrer($event)">
                    @csrf
                    <template x-if="isEdit">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="alert-error" x-show="erreurGlobale" x-cloak x-text="erreurGlobale"></div>

                    <div class="form-group">
                        <label class="form-label">Catégorie *</label>
                        <select name="categorie_id" required x-model="form.categorie_id" class="form-select"
                                :class="erreurs.categorie_id ? 'border-red-400' : ''">
                            <option value="">Choisir une catégorie...</option>
                            <template x-for="cat in categories" :key="cat.id">
                                <option :value="cat.id" x-text="cat.nom"></option>
                            </template>
                        </select>
                        <p x-show="erreurs.categorie_id" x-text="erreurs.categorie_id?.[0]" class="form-error"></p>
                        <p x-show="categories.length === 0" x-cloak class="text-xs text-amber-600 mt-1">Aucune catégorie. Fermez et cliquez sur « Catégories » pour en créer.</p>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Nom du produit *</label>
                        <input type="text" name="nom" required maxlength="150"
                               x-model="form.nom" class="form-input"
                               :class="erreurs.nom ? 'border-red-400' : ''"
                               placeholder="Ex: Shampooing kératine 500ml">
                        <p x-show="erreurs.nom" x-text="erreurs.nom?.[0]" class="form-error"></p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs">Référence</label>
                            <input type="text" name="reference" maxlength="50"
                                   x-model="form.reference" class="form-input" placeholder="SKU-001">
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Code-barres</label>
                            <input type="text" name="code_barre" maxlength="50"
                                   x-model="form.code_barre" class="form-input" placeholder="EAN-13">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs">Prix d'achat (FCFA)</label>
                            <input type="number" name="prix_achat" min="0" step="1"
                                   x-model="form.prix_achat" class="form-input" placeholder="5000">
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Prix de vente (FCFA) *</label>
                            <input type="number" name="prix_vente" required min="0" step="1"
                                   x-model="form.prix_vente" class="form-input"
                                   :class="erreurs.prix_vente ? 'border-red-400' : ''" placeholder="8000">
                            <p x-show="erreurs.prix_vente" x-text="erreurs.prix_vente?.[0]" class="form-error"></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs" x-text="isEdit ? 'Stock actuel' : 'Stock initial *'"></label>
                            <input type="number" name="stock" min="0"
                                   x-model="form.stock" class="form-input"
                                   :required="!isEdit" :disabled="isEdit">
                            <template x-if="isEdit">
                                <p class="text-xs text-gray-400 mt-1">Modifiable via Entrée / Correction.</p>
                            </template>
                            <p x-show="erreurs.stock" x-text="erreurs.stock?.[0]" class="form-error"></p>
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Seuil d'alerte *</label>
                            <input type="number" name="seuil_alerte" required min="0"
                                   x-model="form.seuil_alerte" class="form-input"
                                   :class="erreurs.seuil_alerte ? 'border-red-400' : ''">
                            <p x-show="erreurs.seuil_alerte" x-text="erreurs.seuil_alerte?.[0]" class="form-error"></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="form-group">
                            <label class="form-label text-xs">Unité</label>
                            <select name="unite" x-model="form.unite" class="form-select">
                                <option value="pièce">pièce</option>
                                <option value="flacon">flacon</option>
                                <option value="tube">tube</option>
                                <option value="kg">kg</option>
                                <option value="litre">litre</option>
                                <option value="boîte">boîte</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label text-xs">Description</label>
                            <textarea name="description" rows="2" maxlength="500"
                                      x-model="form.description" class="form-textarea text-sm"></textarea>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label text-xs">Description courte (boutique)</label>
                        <input type="text" name="description_courte" maxlength="255"
                               x-model="form.description_courte" class="form-input text-sm"
                               placeholder="Résumé affiché dans la boutique en ligne...">
                    </div>

                    <div class="flex items-center gap-6">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="visible_boutique" value="0">
                            <input type="checkbox" name="visible_boutique" value="1" x-model="form.visible_boutique" class="rounded">
                            <span class="text-sm font-medium text-gray-700 dark:text-slate-300">Visible en boutique</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="featured" value="0">
                            <input type="checkbox" name="featured" value="1" x-model="form.featured" class="rounded">
                            <span class="text-sm font-medium text-gray-700 dark:text-slate-300">★ En vedette</span>
                        </label>
                    </div>

                     {{-- Photo principale --}}
                    <div class="form-group">
                        <label class="form-label text-xs">Photo principale</label>
                        <template x-if="isEdit && form.photo_url">
                            <div class="flex items-center gap-3 mb-2">
                                <img :src="form.photo_url" alt="Photo actuelle"
                                     class="w-16 h-16 rounded-xl object-cover ring-2 ring-gray-200">
                                <div class="flex flex-col gap-1">
                                    <span class="text-xs text-gray-400">Photo actuelle</span>
                                    <label class="flex items-center gap-1.5 text-xs text-red-500 hover:text-red-700 cursor-pointer">
                                        <input type="checkbox" name="supprimer_photo" value="1" class="rounded">
                                        Supprimer la photo
                                    </label>
                                </div>
                            </div>
                        </template>
                        <input type="file" name="photo" accept="image/*" class="form-input text-sm">
                        <p x-show="erreurs.photo" x-text="erreurs.photo?.[0]" class="form-error"></p>
                        <p class="text-xs text-gray-400 mt-1">JPG, PNG ou WebP · Max 2 Mo · Optionnelle</p>
                    </div>

                    {{-- Galerie multi-images (uniquement en édition) --}}
                    <template x-if="isEdit">
                        <div class="form-group border-t border-gray-100 dark:border-slate-700 pt-4">
                            <div class="flex items-center justify-between mb-3">
                                <label class="form-label text-xs mb-0">Galerie photos (jusqu'à 5)</label>
                                <span class="text-[10px] text-gray-400">⭐ = couverture</span>
                            </div>
                            {{-- Images existantes --}}
                            <div class="galerie-images-container" :data-produit-id="form.id">
                                <p class="text-xs text-gray-400 italic" id="galerie-loading-msg">Chargement des images...</p>
                            </div>
                            {{-- Upload nouvelles images --}}
                            <form :action="'/dashboard/produits/' + form.id + '/images'" method="POST" enctype="multipart/form-data" class="mt-3 flex items-center gap-2">
                                @csrf
                                <input type="file" name="images[]" accept="image/*" multiple class="form-input text-xs flex-1" onchange="this.form.submit()">
                                <span class="text-xs text-gray-400 whitespace-nowrap">Max 5, 2 Mo/img</span>
                            </form>
                        </div>
                    </template>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" @click="show = false" :disabled="enCours" class="btn btn-outline flex-1 justify-center">Annuler</button>
                <button type="submit" form="produit-form" :disabled="enCours" class="btn-primary flex-1 justify-center disabled:opacity-60">
                    <span x-text="enCours ? 'Enregistrement…' : 'Enregistrer'"></span>
                </button>
            </div>
        </div>
    </div>

    {{-- Modal Gestion des catégories --}}
    <div x-data="{ show: false }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @open-categories.window="show = true"
         @keydown.escape.window="show = false">
        <div class="modal" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">Catégories de produits</h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body space-y-4">
                <form method="POST" action="{{ route('dashboard.categories-produits.store') }}" data-ajax class="flex gap-2">
                    @csrf
                    <input type="text" name="nom" required maxlength="100" class="form-input flex-1" placeholder="Nouvelle catégorie...">
                    <button type="submit" class="btn-primary">Ajouter</button>
                </form>

                {{-- Liste remplacée par le fragment serveur après chaque mutation --}}
                <div data-produits-categories>
                    @include('dashboard.produits._categories')
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Détails produit --}}
    <div x-data="{
            show: false,
            produit: {},
            init() {
                window.addEventListener('show-produit', (e) => {
                    this.produit = e.detail;
                    this.show = true;
                });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal max-w-md" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title" x-text="produit.nom"></h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <template x-if="produit.photo_url">
                    <img :src="produit.photo_url" :alt="produit.nom"
                         class="w-full h-40 object-cover rounded-xl mb-4 ring-1 ring-gray-200">
                </template>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Référence</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.reference"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Catégorie</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.categorie"></dd>
                    </div>
                    <div class="border-t border-gray-100 pt-3 flex justify-between">
                        <dt class="text-gray-500">Prix d'achat</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.prix_achat"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Prix de vente</dt>
                        <dd class="font-semibold text-primary-600" x-text="produit.prix_vente"></dd>
                    </div>
                    <div class="border-t border-gray-100 pt-3 flex justify-between">
                        <dt class="text-gray-500">Stock actuel</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.stock"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Seuil d'alerte</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.seuil_alerte"></dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Unité</dt>
                        <dd class="font-medium text-gray-900" x-text="produit.unite"></dd>
                    </div>
                    <div class="border-t border-gray-100 pt-3">
                        <dt class="text-gray-500 mb-1">Description</dt>
                        <dd class="text-gray-700" x-text="produit.description"></dd>
                    </div>
                </dl>
                <div class="pt-4">
                    <button @click="show = false" class="btn-outline w-full justify-center">Fermer</button>
                </div>
            </div>
        </div>

    {{-- Notification flottante : les bascules ne rechargent plus la page --}}
    <div x-show="toast.show" x-cloak x-transition
         class="fixed bottom-6 right-6 z-[80] max-w-sm">
        <div class="flex items-start gap-3 px-4 py-3 rounded-xl shadow-lg text-sm font-medium"
             :class="toast.type === 'error'
                ? 'bg-rose-600 text-white'
                : 'bg-emerald-600 text-white'">
            <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path x-show="toast.type !== 'error'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                <path x-show="toast.type === 'error'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <span class="flex-1" x-text="toast.message"></span>
            <button type="button" @click="toast.show = false" class="opacity-70 hover:opacity-100" aria-label="Fermer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>
    </div>

    @if(request('action') === 'categories')
    <script>
        document.addEventListener('alpine:init', () => {
            setTimeout(() => window.dispatchEvent(new CustomEvent('open-categories')), 300);
        });
    </script>
    @endif

    <script>
    function loadGalerie(produitId) {
        if (!produitId) return;
        const container = document.querySelector('.galerie-images-container[data-produit-id="' + produitId + '"]');
        if (!container) return;
        container.innerHTML = '<p class="text-xs text-gray-400 italic">Chargement...</p>';

        fetch('/dashboard/produits/' + produitId + '/images-json', {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(images => {
            if (!images.length) {
                container.innerHTML = '<p class="text-xs text-gray-400 italic">Aucune image dans la galerie.</p>';
                return;
            }
            container.innerHTML = images.map(img => `
                <div class="flex items-center gap-2 p-2 bg-gray-50 dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700">
                    <img src="${img.url}" alt="" class="w-14 h-14 rounded-lg object-cover flex-shrink-0">
                    <div class="flex-1 min-w-0">
                        ${img.is_principale ? '<span class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-700 bg-amber-100 px-2 py-0.5 rounded-full">⭐ Couverture</span>' : ''}
                    </div>
                    <div class="flex items-center gap-1 flex-shrink-0">
                        ${!img.is_principale ? `
                        <form method="POST" action="/dashboard/produits/${produitId}/images/${img.id}/principale">
                            <input type="hidden" name="_token" value="${document.querySelector('meta[name=csrf-token]').content}">
                            <button type="submit" title="Définir comme couverture" class="p-1.5 text-amber-500 hover:text-amber-700 hover:bg-amber-50 rounded-lg transition-colors">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                            </button>
                        </form>` : ''}
                        <form method="POST" action="/dashboard/produits/${produitId}/images/${img.id}" data-confirm="Supprimer cette image ?">
                            <input type="hidden" name="_token" value="${document.querySelector('meta[name=csrf-token]').content}">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" title="Supprimer" class="p-1.5 text-red-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </form>
                    </div>
                </div>
            `).join('<div class="h-1.5"></div>');
        })
        .catch(() => {
            container.innerHTML = '<p class="text-xs text-red-400">Erreur de chargement.</p>';
        });
    }
    </script>

@push('scripts')
<script>
/**
 * Page « Produits » : remplace la zone par le fragment renvoyé par le serveur
 * après chaque mutation (actions groupées, suppression, catégories) et met en
 * évidence la ligne touchée. Le formulaire produit est géré par la modale,
 * qui relaie ici son résultat (`produits-maj`).
 */
document.addEventListener('alpine:init', () => {
    Alpine.data('produitsPage', () => ({
        selection: [],
        actionGroupee: '',
        ids: @js($produits->pluck('id')->values()),
        toast: { show: false, type: 'success', message: '' },
        _toastTimer: null,
        zone: null,
        retour: null,
        categories: null,
        enCours: false,

        get tous() { return this.ids.length > 0 && this.selection.length === this.ids.length; },

        afficherToast(e) {
            this.toast = { show: true, type: e.detail.type || 'success', message: e.detail.message };
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => this.toast.show = false, 3500);
        },

        init() {
            this.zone = this.$el.querySelector('[data-produits-zone]');
            this.retour = this.$el.querySelector('[data-produits-retour]');
            this.categories = this.$el.querySelector('[data-produits-categories]');

            // Les formulaires `data-ajax` de la page : liste, actions groupées,
            // suppressions et modale des catégories (hors zone).
            this.$el.addEventListener('submit', (e) => {
                const form = e.target;

                if (! (form instanceof HTMLFormElement) || ! form.hasAttribute('data-ajax')) return;

                e.preventDefault();
                this.envoyerFormulaire(form);
            });
        },

        async envoyerFormulaire(form) {
            if (this.enCours) return;

            this.enCours = true;
            const bouton = form.querySelector('button[type="submit"]');
            if (bouton) bouton.disabled = true;

            // `form.action` est masqué par le champ `name="action"` du formulaire
            // des actions groupées : on lit l'attribut de l'élément.
            const resultat = await window.maelyaAjax.envoyer(form.getAttribute('action'), { body: new FormData(form) });

            if (bouton) bouton.disabled = false;
            this.enCours = false;

            if (resultat.ok) {
                this.appliquer(resultat);
            } else {
                window.maelyaAjax.message(this.retour, resultat.message, 'error');
            }
        },

        /** Remplace la liste (et celle des catégories) par le fragment serveur. */
        appliquer(resultat) {
            const data = resultat.data || {};

            if (data.html && this.zone) {
                this.zone.innerHTML = data.html;
                this.ids = Array.isArray(data.ids) ? data.ids : [];
                // Une ligne supprimée ne doit pas rester sélectionnée.
                this.selection = this.selection.filter((id) => this.ids.includes(id));
                window.maelyaAjax.surligner(this.zone, data.cible);
            }

            if (data.html_categories && this.categories) {
                this.categories.innerHTML = data.html_categories;
            }

            if (Array.isArray(data.categories)) {
                window.dispatchEvent(new CustomEvent('produits-categories', { detail: data.categories }));
            }

            window.maelyaAjax.message(this.retour, resultat.message);
        },
    }));
});
</script>
<script>
/**
 * Bascules « boutique » et « vedette » d'une ligne produit, sans rechargement.
 *
 * Les deux actions étaient des formulaires POST classiques : chacun rechargeait
 * toute la liste. On appelle maintenant la même route en JSON et on met à jour
 * la ligne, avec retour arrière si le serveur refuse (produit sans image).
 */
function ligneProduit(urlBoutique, urlVedette, urlBar, visible, vedette, auBar) {
    return {
        urlBoutique,
        urlVedette,
        urlBar,
        visible,
        vedette,
        auBar,
        enCours: false,
        feedback: '',
        feedbackErreur: false,
        _feedbackTimer: null,

        /** Affiche un message court à côté de la ligne, auto-effacé. */
        signaler(texte, erreur = false) {
            this.feedback = texte;
            this.feedbackErreur = erreur;
            clearTimeout(this._feedbackTimer);
            this._feedbackTimer = setTimeout(() => this.feedback = '', 2600);
        },

        /**
         * Appelle la route en JSON. Retourne les données en cas de succès,
         * null si le serveur refuse (produit sans image) ou si le réseau
         * échoue — dans les deux cas un message est affiché.
         */
        async appeler(url) {
            if (this.enCours) return null;

            this.enCours = true;

            try {
                const reponse = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const data = await reponse.json().catch(() => ({}));

                if (! reponse.ok || data.ok === false) {
                    this.signaler(data.message || 'Action impossible.', true);

                    window.dispatchEvent(new CustomEvent('toast', {
                        detail: { type: 'error', message: data.message || 'Action impossible.' },
                    }));

                    return null;
                }

                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { type: 'success', message: data.message },
                }));

                return data;
            } catch (e) {
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { type: 'error', message: 'Connexion perdue, réessayez.' },
                }));
                return null;
            } finally {
                this.enCours = false;
            }
        },

        async basculerBoutique() {
            const data = await this.appeler(this.urlBoutique);

            if (data) {
                this.visible = data.visible_boutique;
                this.signaler(data.visible_boutique ? 'Visible en boutique' : 'Masqué de la boutique');
            }
        },

        async basculerVedette() {
            const data = await this.appeler(this.urlVedette);

            if (data) {
                this.vedette = data.featured;
                this.signaler(data.featured ? 'Mis en vedette' : 'Retiré des vedettes');
            }
        },

        /** Module restaurant absent : aucun bouton n'est rendu et urlBar vaut null. */
        async basculerBar() {
            if (! this.urlBar) return;

            const data = await this.appeler(this.urlBar);

            if (data) {
                this.auBar = data.visible_restaurant;
                this.signaler(data.visible_restaurant ? 'Proposé au bar' : 'Retiré du bar');
            }
        },
    };
}
</script>
@endpush

</x-dashboard-layout>
