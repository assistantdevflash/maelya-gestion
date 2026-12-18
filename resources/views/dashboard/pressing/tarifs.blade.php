<x-dashboard-layout>
    @php
        $categoriesActives = $categoriesTarif->where('actif', true)->values();
    @endphp

    {{-- Tarifs du pressing : création, modification, activation, suppression et
         catégories de prestation renvoient le fragment re-rendu, sans rechargement. --}}
    <div class="max-w-5xl mx-auto"
         x-data="{ ...maelyaAjax.page('[data-tarifs-zone]', '[data-tarifs-retour]'), ...pressingTarifsPage(
             @js(url('dashboard/pressing/tarifs')),
             @js(url('dashboard/pressing/categories-tarif')),
             @js($categoriesActives->map(fn ($c) => ['id' => $c->id, 'nom' => $c->nom])->values())
         ) }"
         @maelya-ajax-succes="fermerCreation(); edition = null; renommage = null">
        <div data-tarifs-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-tarifs-zone class="space-y-5">
            @include('dashboard.pressing._tarifs')
        </div>
    </div>

    @push('scripts')
    <script>
        function pressingTarifsPage(baseUrl, categoriesUrl, categories) {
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
                renommer(id, nom, prix) {
                    this.renommage = { id, nom, prix };
                },
                ouvrirEdition(tarif) {
                    this.edition = { ...tarif, prix_categories: { ...(tarif.prix_categories || {}) } };
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
