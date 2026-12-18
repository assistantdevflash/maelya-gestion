<x-dashboard-layout>
    {{-- Liste des employés : création, modification, activation et suppression
         renvoient la liste re-rendue, remplacée sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-employes-zone]', '[data-employes-retour]')">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-employes-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-employes-zone class="space-y-5">
            @include('dashboard.employes._contenu')
        </div>
    </div>

    {{-- Modal Employé (création / édition) --}}
    <div x-data="{
            show: false,
            isEdit: false,
            formAction: '{{ route('dashboard.employes.store') }}',
            form: { prenom: '', nom_famille: '', email: '', telephone: '', role: 'employe', password: '', password_confirmation: '' },
            resetForm() {
                this.isEdit = false;
                this.formAction = '{{ route('dashboard.employes.store') }}';
                this.form = { prenom: '', nom_famille: '', email: '', telephone: '', role: 'employe', password: '', password_confirmation: '' };
            },
            init() {
                window.addEventListener('open-employe', () => { this.resetForm(); this.show = true; });
                // Création / modification enregistrée : la modale se referme.
                window.addEventListener('maelya-ajax-succes', () => { this.show = false; });
                window.addEventListener('edit-employe', (e) => {
                    this.isEdit = true;
                    this.formAction = '{{ url('dashboard/employes') }}/' + e.detail.id;
                    this.form = {
                        prenom: e.detail.prenom,
                        nom_famille: e.detail.nom_famille,
                        email: e.detail.email,
                        telephone: e.detail.telephone || '',
                        role: e.detail.role,
                        password: '',
                        password_confirmation: ''
                    };
                    this.show = true;
                });
            }
         }"
         x-show="show"
         x-cloak
         class="modal-backdrop"
         @keydown.escape.window="show = false">
        <div class="modal max-w-lg" x-transition @click.stop>
            <div class="modal-header">
                <h3 class="modal-title" x-text="isEdit ? 'Modifier l\'employé' : 'Nouvel employé'"></h3>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <form :action="formAction" method="POST" data-ajax class="space-y-4">
                    @csrf
                    <template x-if="isEdit">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="form-group">
                            <label class="form-label">Prénom *</label>
                            <input type="text" name="prenom" required maxlength="80"
                                   x-model="form.prenom" class="form-input"
                                   placeholder="Marie">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nom *</label>
                            <input type="text" name="nom_famille" required maxlength="80"
                                   x-model="form.nom_famille" class="form-input"
                                   placeholder="Koné">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" required maxlength="150"
                               x-model="form.email" class="form-input"
                               placeholder="marie@votre-entreprise.ci">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Téléphone</label>
                        <input type="tel" name="telephone" maxlength="20"
                               x-model="form.telephone" class="form-input" placeholder="+225...">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Rôle *</label>
                        <select name="role" required x-model="form.role" class="form-input">
                            <option value="employe">Employé (accès limité)</option>
                            <option value="gerant">Gérant (accès intermédiaire)</option>
                            <option value="admin">Admin (accès complet)</option>
                        </select>
                        <p class="text-xs text-gray-400 mt-1">Employé : caisse & clients. Gérant : + stocks, finances, équipe. Admin : tout.</p>
                    </div>

                    <template x-if="!isEdit">
                        <div class="space-y-4">
                            <div class="form-group">
                                <label class="form-label">Mot de passe initial *</label>
                                <input type="password" name="password" minlength="8"
                                       x-model="form.password" class="form-input"
                                       placeholder="Minimum 8 caractères" x-bind:required="!isEdit">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Confirmer le mot de passe *</label>
                                <input type="password" name="password_confirmation"
                                       x-model="form.password_confirmation" class="form-input" x-bind:required="!isEdit">
                            </div>
                        </div>
                    </template>

                    <div class="flex gap-3 pt-2">
                        <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-dashboard-layout>
