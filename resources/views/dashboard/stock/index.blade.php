<x-dashboard-layout>
    {{-- Gestion du stock : entrée et correction renvoient la liste re-rendue,
         remplacée sans rechargement ; les modales se referment sur succès. --}}
    <div x-data="maelyaAjax.page('[data-stock-zone]', '[data-stock-retour]')">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-stock-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-stock-zone class="space-y-5">
            @include('dashboard.stock._contenu')
        </div>
    </div>

    {{-- Modal Entrée Stock --}}
    <div x-data="{
            show: false,
            produit_id: '',
            nom: 'Entrée de stock',
            init() {
                window.addEventListener('maelya-ajax-succes', () => { this.show = false });
                window.addEventListener('open-modal', e => { if(e.detail === 'entree-stock') { this.produit_id = ''; this.nom = 'Entrée de stock'; this.show = true; } });
                window.addEventListener('ouvrir-entree', e => { this.produit_id = e.detail.produit_id; this.nom = e.detail.nom; this.show = true });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">Entrée de stock</h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST" x-bind:action="'{{ url('dashboard/stock') }}/' + produit_id + '/entree'" data-ajax class="space-y-4">
                    @csrf
                    <div class="form-group">
                        <label class="form-label">Produit</label>
                        <template x-if="produit_id">
                            <p class="font-medium text-gray-900" x-text="nom"></p>
                        </template>
                        <template x-if="!produit_id">
                            <select x-model="produit_id" class="form-select" required>
                                <option value="">Choisir un produit...</option>
                                @foreach($tousLesProduits as $p)
                                    <option value="{{ $p->id }}">{{ $p->nom }}</option>
                                @endforeach
                            </select>
                        </template>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Quantité à ajouter *</label>
                        <input type="number" name="quantite" required min="1" class="form-input" placeholder="10">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Prix d'achat unitaire (FCFA) <span class="text-xs text-gray-400">— recalcule le CMP</span></label>
                        <input type="number" name="prix_unitaire" min="0" class="form-input" placeholder="Ex: 1500">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Note</label>
                        <input type="text" name="note" maxlength="200" class="form-input" placeholder="Ex: Livraison fournisseur">
                    </div>
                    <div class="flex gap-3 pt-2">
                        <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center" :disabled="!produit_id">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal Correction Stock --}}
    <div x-data="{
            show: false,
            produit_id: '',
            nom: '',
            stock_actuel: 0,
            init() {
                window.addEventListener('maelya-ajax-succes', () => { this.show = false });
                window.addEventListener('ouvrir-correction', e => { this.produit_id = e.detail.produit_id; this.nom = e.detail.nom; this.stock_actuel = e.detail.stock; this.show = true });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">Corriger le stock</h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST" x-bind:action="'{{ url('dashboard/stock') }}/' + produit_id + '/correction'" data-ajax class="space-y-4">
                    @csrf
                    <input type="hidden" name="produit_id" :value="produit_id">
                    <p class="text-sm text-gray-600">Produit : <strong x-text="nom"></strong></p>
                    <p class="text-sm text-gray-600">Stock actuel : <strong x-text="stock_actuel"></strong></p>
                    <div class="form-group">
                        <label class="form-label">Nouveau stock réel *</label>
                        <input type="number" name="stock_corrige" required min="0" class="form-input" :placeholder="stock_actuel">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Motif *</label>
                        <input type="text" name="note" required maxlength="200" class="form-input" placeholder="Ex: Inventaire physique">
                    </div>
                    <div class="flex gap-3 pt-2">
                        <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center">Corriger</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-dashboard-layout>
