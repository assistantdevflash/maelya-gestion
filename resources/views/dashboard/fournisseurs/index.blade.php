<x-dashboard-layout>
    <x-slot name="title">Fournisseurs</x-slot>

    {{-- Liste fournisseurs : création, modification et suppression renvoient
         la liste re-rendue ; la modale se referme sur `maelya-ajax-succes`. --}}
    <div class="space-y-4"
         x-data="{ ...maelyaAjax.page('[data-fournisseurs-zone]', '[data-fournisseurs-retour]'), showForm: false, editing: null }"
         @maelya-ajax-succes="showForm = false">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-fournisseurs-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-fournisseurs-zone class="space-y-4">
            @include('dashboard.fournisseurs._contenu')
        </div>

        {{-- Modal form --}}
        <div x-show="showForm" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/50" @click="showForm = false"></div>
            <div class="relative bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-lg p-6" @click.stop>
                <h3 class="font-bold text-gray-900 dark:text-gray-100 mb-4" x-text="editing ? 'Modifier fournisseur' : 'Nouveau fournisseur'"></h3>
                <form :action="editing ? '{{ url('dashboard/fournisseurs') }}/' + editing.id : '{{ route('dashboard.fournisseurs.store') }}'" method="POST" data-ajax class="space-y-3">
                    @csrf
                    <template x-if="editing">@method('PUT')</template>
                    <div><label class="form-label">Nom *</label><input type="text" name="nom" :value="editing?.nom" required class="form-input"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="form-label">Contact</label><input type="text" name="contact_principal" :value="editing?.contact_principal" class="form-input"></div>
                        <div><label class="form-label">Téléphone</label><input type="text" name="telephone" :value="editing?.telephone" class="form-input"></div>
                    </div>
                    <div><label class="form-label">Email</label><input type="email" name="email" :value="editing?.email" class="form-input"></div>
                    <div><label class="form-label">Adresse</label><input type="text" name="adresse" :value="editing?.adresse" class="form-input"></div>
                    <div><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-input" x-text="editing?.notes"></textarea></div>
                    <template x-if="editing">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="actif" value="1" :checked="editing?.actif"> Actif</label>
                    </template>
                    <div class="flex gap-3 pt-2">
                        <button type="button" @click="showForm = false" class="btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center">Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-dashboard-layout>
