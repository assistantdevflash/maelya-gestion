<x-dashboard-layout>
    {{-- Mes établissements : vitrine, réservation, logo et réactivation renvoient
         la liste re-rendue par le serveur, sans rechargement. Le changement
         d'établissement (switch) recharge la page : tout l'espace de travail change. --}}
    <div x-data="maelyaAjax.page('[data-instituts-zone]', '[data-instituts-retour]')">
        <div data-instituts-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-instituts-zone class="space-y-5">
            @include('dashboard.mes-instituts._index')
        </div>
    </div>


    {{-- ═══ Modal création ═══ --}}
    @if($peutCreer)
    <div x-data="{ show: false, init() { window.addEventListener('open-create-modal', () => this.show = true); } }"
         x-show="show" x-cloak class="modal-backdrop" @keydown.escape.window="show = false">
        <div class="modal max-w-md" x-transition @click.stop>
            <div class="modal-header">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: linear-gradient(135deg, rgba(147,51,234,0.1), rgba(236,72,153,0.1));">
                        <svg class="w-4 h-4 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <h3 class="modal-title">Créer un nouvel établissement</h3>
                </div>
                <button @click="show = false" class="btn-icon">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                @if($errors->any())
                <div class="mb-4 p-3 bg-red-50 rounded-xl text-sm text-red-600">
                    {{ $errors->first() }}
                </div>
                @endif
                <form method="POST" action="{{ route('dashboard.mes-instituts.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div class="col-span-2 form-group mb-0">
                            <label class="form-label">Logo</label>
                            <input type="file" name="logo" accept="image/*" class="form-input">
                            <p class="text-xs text-gray-400 mt-1">Image carrée recommandée (max 2 Mo)</p>
                        </div>
                        <div class="col-span-2 form-group mb-0">
                            <label class="form-label">Nom de l'établissement *</label>
                            <input type="text" name="nom" required maxlength="100" class="form-input"
                                   placeholder="Ex: Maëlya Cocody" value="{{ old('nom') }}">
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Ville</label>
                            <input type="text" name="ville" maxlength="100" class="form-input"
                                   placeholder="Ex: Abidjan" value="{{ old('ville') }}">
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Téléphone</label>
                            <input type="text" name="telephone" maxlength="20" class="form-input"
                                   placeholder="Ex: +225 07 00 00 00" value="{{ old('telephone') }}">
                        </div>
                        <div class="col-span-2 form-group mb-0">
                            <label class="form-label">Adresse</label>
                            <input type="text" name="adresse" maxlength="255" class="form-input"
                                   placeholder="Ex: 8ème, en face de la Pharmacie des Arums" value="{{ old('adresse') }}">
                        </div>
                        <div class="col-span-2 form-group mb-0">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" maxlength="150" class="form-input"
                                   placeholder="contact@maelya-cocody.ci" value="{{ old('email') }}">
                        </div>
                        <div class="col-span-2 form-group mb-0">
                            <label class="form-label">Type d'établissement *</label>
                            <select name="type" required class="form-input">
                                <option value="">-- Choisir un type --</option>
                                @foreach($etablissementTypes as $type)
                                    <option value="{{ $type->code }}" {{ old('type') === $type->code ? 'selected' : '' }}>
                                        {{ $type->libelle }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <p class="text-xs text-gray-400">Le nouvel établissement sera automatiquement activé et vous basculerez dessus.</p>
                    <div class="flex gap-3 pt-1">
                        <button type="button" @click="show = false" class="btn btn-outline flex-1 justify-center">Annuler</button>
                        <button type="submit" class="btn-primary flex-1 justify-center">Créer l'établissement</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if($errors->any())
    <script>
        document.addEventListener('alpine:init', () => {
            setTimeout(() => window.dispatchEvent(new CustomEvent('open-create-modal')), 100);
        });
    </script>
    @endif
    @endif
</x-dashboard-layout>
