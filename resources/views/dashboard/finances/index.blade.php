<x-dashboard-layout>
    {{-- Page finances : ajouter / modifier / supprimer une dépense renvoie la
         page re-rendue (totaux, résultat, liste), sans rechargement. --}}
    <div x-data="{ ...maelyaAjax.page('[data-finances-zone]', '[data-finances-retour]'), onglet: new URLSearchParams(window.location.search).get('onglet') || 'depenses' }">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-finances-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-finances-zone class="space-y-5">
            @include('dashboard.finances._contenu')
        </div>

    {{-- Modal dépense --}}
    <div x-data="{
            show: false,
            fichierExistant: '',
            formAction: '{{ route('dashboard.depenses.store') }}',
            method: 'POST',
            form: { description: '', categorie: 'autres', montant: '', date: '{{ today()->format('Y-m-d') }}', notes: '', justificatif: '' },
            init() {
                window.addEventListener('maelya-ajax-succes', () => { this.show = false; });
                window.addEventListener('open-depense-modal', () => {
                    this.formAction = '{{ route('dashboard.depenses.store') }}';
                    this.method = 'POST';
                    this.fichierExistant = '';
                    this.form = { description: '', categorie: 'autres', montant: '', date: '{{ today()->format('Y-m-d') }}', notes: '', justificatif: '' };
                    this.show = true;
                });
                window.addEventListener('edit-depense', (e) => {
                    this.formAction = `/dashboard/depenses/${e.detail.id}`;
                    this.method = 'PUT';
                    this.fichierExistant = e.detail.justificatif_url || '';
                    this.form = { description: e.detail.description, categorie: e.detail.categorie, montant: e.detail.montant, date: e.detail.date, notes: e.detail.notes, justificatif: e.detail.justificatif || '' };
                    this.show = true;
                });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title">Dépense</h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form :action="formAction" method="POST" enctype="multipart/form-data" data-ajax data-fragment="finances" class="space-y-4">
                    @csrf
                    <template x-if="method === 'PUT'">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="form-group">
                        <label class="form-label">Description *</label>
                        <input type="text" name="description" required maxlength="200"
                               x-model="form.description" class="form-input"
                               placeholder="Achat produits soins">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Catégorie *</label>
                        <select name="categorie" required x-model="form.categorie" class="form-select">
                            <option value="produits">Achat produits</option>
                            <option value="salaires">Salaires</option>
                            <option value="loyer">Loyer</option>
                            <option value="fournitures">Fournitures (eau/élec)</option>
                            <option value="equipement">Matériel / équipement</option>
                            <option value="marketing">Marketing</option>
                            <option value="autres">Autres charges</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="form-group">
                            <label class="form-label">Montant (FCFA) *</label>
                            <input type="number" name="montant" required min="1" step="1"
                                   x-model="form.montant" class="form-input" placeholder="15000">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Date *</label>
                            <input type="date" name="date" required
                                   x-model="form.date" class="form-input">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" maxlength="500"
                                  x-model="form.notes" class="form-textarea"></textarea>
                    </div>

                    {{-- Justificatif : référence écrite et/ou reçu scanné --}}
                    <div class="form-group">
                        <label class="form-label">
                            Référence du justificatif
                            <span class="text-xs text-gray-400 font-normal">— facultatif</span>
                        </label>
                        <input type="text" name="justificatif" maxlength="255"
                               x-model="form.justificatif" class="form-input"
                               placeholder="Ex : Reçu n° 412 – Boutique Adjamé">
                        <p class="text-[11px] text-gray-400 mt-1">
                            Ce qui permet de retrouver la pièce : numéro de reçu, fournisseur, bon de commande.
                        </p>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            Photo ou PDF du reçu
                            <span class="text-xs text-gray-400 font-normal">— 5 Mo max</span>
                        </label>
                        <input type="file" name="justificatif_fichier"
                               accept="image/jpeg,image/png,image/webp,application/pdf"
                               class="form-input file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                        <template x-if="fichierExistant">
                            <p class="text-[11px] mt-1">
                                <a :href="fichierExistant" target="_blank" rel="noopener"
                                   class="text-primary-600 hover:underline">Voir la pièce jointe actuelle</a>
                                <span class="text-gray-400"> — laisser vide pour la conserver.</span>
                            </p>
                        </template>
                    </div>

                    <div class="flex gap-3 pt-2">
                        <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('chartTreso');
        if (ctx) {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: @json($jourLabel),
                    datasets: [
                        {
                            label: 'Entrées (F)',
                            data: @json($jourEntrees),
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16,185,129,0.1)',
                            tension: 0.3
                        },
                        {
                            label: 'Sorties (F)',
                            data: @json($jourSorties),
                            borderColor: '#ef4444',
                            backgroundColor: 'rgba(239,68,68,0.1)',
                            tension: 0.3
                        },
                    ]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { position: 'top' }
                    }
                }
            });
        }
    });
    </script>
    @endpush
</x-dashboard-layout>
