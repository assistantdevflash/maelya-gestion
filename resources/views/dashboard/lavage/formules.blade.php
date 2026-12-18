<x-dashboard-layout>
    @php
        $categoriesActives = $categoriesVehicule->where('actif', true)->values();
    @endphp

    {{-- Formules de lavage : création, modification, activation, suppression et
         catégories de véhicule renvoient le fragment re-rendu, sans rechargement. --}}
    <div class="max-w-5xl mx-auto"
         x-data="{ ...maelyaAjax.page('[data-formules-zone]', '[data-formules-retour]'), ...formulesPage(@js(url('dashboard/lavage/formules')), @js(url('dashboard/lavage/categories-vehicules')), @js($categoriesActives->map(fn ($c) => ['id' => $c->id, 'nom' => $c->nom])->values())) }"
         @maelya-ajax-succes="fermerCreation(); edition = null; renommage = null">
        <div data-formules-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-formules-zone class="space-y-5">
            @include('dashboard.lavage._formules')
        </div>
    </div>

    @push('scripts')
    <script>
        function formulesPage(baseUrl, categoriesUrl, categories) {
            return {
                baseUrl,
                categoriesUrl,
                categories,
                renommage: null,
                creation: {{ $errors->any() ? 'true' : 'false' }},
                edition: null,
                ouvrirCreation() {
                    this.creation = true;
                    this.$nextTick(() => this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },
                fermerCreation() {
                    this.creation = false;
                },
                renommer(id, nom) {
                    this.renommage = { id, nom };
                },
                ouvrirEdition(formule) {
                    this.edition = { ...formule, prix_categories: { ...(formule.prix_categories || {}) } };
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
