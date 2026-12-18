<x-dashboard-layout>
    <x-slot name="title">Depenses</x-slot>

    {{-- Page dépenses : ajout, modification et suppression renvoient la liste
         re-rendue ; les modales se referment sur `maelya-ajax-succes`. --}}
    <div x-data="maelyaAjax.page('[data-depenses-zone]', '[data-depenses-retour]')">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-depenses-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-depenses-zone class="space-y-5">
            @include('dashboard.finances._depenses')
        </div>

    {{-- ═══ MODAL AJOUT ═══ --}}
    <div x-data="{ show: false }"
         @open-modal.window="if ($event.detail === 'add-depense') show = true"
         @maelya-ajax-succes="show = false"
         x-show="show" x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false"
         @click.self="show = false">
        <div class="modal max-w-md" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">Nouvelle depense</h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST" action="{{ route('dashboard.depenses.store') }}" enctype="multipart/form-data" data-ajax class="space-y-4">
                    @csrf
                    <div class="form-group">
                        <label class="form-label">Description *</label>
                        <input type="text" name="description" required maxlength="255" class="form-input"
                               placeholder="Ex: Achat de fournitures...">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Categorie *</label>
                        <select name="categorie" required class="form-input">
                            <option value="">Choisir...</option>
                            @foreach(['loyer'=>'Loyer','salaires'=>'Salaires','fournitures'=>'Fournitures','produits'=>'Produits','equipement'=>'Equipement','marketing'=>'Marketing','autres'=>'Autres'] as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Montant (FCFA) *</label>
                        <input type="number" name="montant" required min="1" class="form-input" placeholder="0">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date *</label>
                        <input type="date" name="date" required value="{{ now()->toDateString() }}" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" maxlength="500" class="form-input resize-none" placeholder="Optionnel..."></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Référence du justificatif</label>
                        <input type="text" name="justificatif" maxlength="255" class="form-input"
                               placeholder="Ex : Reçu n° 412 – Boutique Adjamé">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Photo ou PDF du reçu <span class="text-xs text-gray-400">— 5 Mo max</span></label>
                        <input type="file" name="justificatif_fichier"
                               accept="image/jpeg,image/png,image/webp,application/pdf"
                               class="form-input file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                    </div>
                    <div class="flex gap-3 pt-1">
                        <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ═══ MODAL EDITION ═══ --}}
    <div x-data="{ show: false, edit: {} }"
         @open-edit-depense.window="edit = $event.detail; show = true"
         @maelya-ajax-succes="show = false"
         x-show="show" x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false"
         @click.self="show = false">
        <div class="modal max-w-md" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">Modifier la depense</h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST" :action="'/dashboard/depenses/' + edit.id" enctype="multipart/form-data" data-ajax class="space-y-4">
                    @csrf @method('PUT')
                    <div class="form-group">
                        <label class="form-label">Description *</label>
                        <input type="text" name="description" required maxlength="255" class="form-input" x-model="edit.description">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Categorie *</label>
                        <select name="categorie" required class="form-input" x-model="edit.categorie">
                            <option value="">Choisir...</option>
                            @foreach(['loyer'=>'Loyer','salaires'=>'Salaires','fournitures'=>'Fournitures','produits'=>'Produits','equipement'=>'Equipement','marketing'=>'Marketing','autres'=>'Autres'] as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Montant (FCFA) *</label>
                        <input type="number" name="montant" required min="1" class="form-input" x-model.number="edit.montant">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date *</label>
                        <input type="date" name="date" required class="form-input" x-model="edit.date">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" maxlength="500" class="form-input resize-none" x-model="edit.notes"></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Référence du justificatif</label>
                        <input type="text" name="justificatif" maxlength="255" class="form-input"
                               x-model="edit.justificatif" placeholder="Ex : Reçu n° 412">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Remplacer le reçu <span class="text-xs text-gray-400">— facultatif</span></label>
                        <input type="file" name="justificatif_fichier"
                               accept="image/jpeg,image/png,image/webp,application/pdf"
                               class="form-input file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                    </div>
                    <div class="flex gap-3 pt-1">
                        <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-dashboard-layout>
