<x-dashboard-layout>
    {{-- Carnets de lavages : création, modification, suspension et suppression
         renvoient la liste re-rendue par le serveur (fragment `_abonnements`). --}}
    <div
         x-data="{ ...maelyaAjax.page('[data-carnets-zone]', '[data-carnets-retour]'), ...carnetsPage(@js(url('dashboard/lavage/carnets')), @js($prestations->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom, 'prix' => (int) $p->prix])->values())) }"
         @maelya-ajax-succes="fermerCreation(); edition = null">
        <div data-carnets-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-carnets-zone class="space-y-5">
            @include('dashboard.lavage._abonnements')
        </div>
    </div>

    @push('scripts')
    <script>
        function carnetsPage(base, prestations) {
            return {
                base,
                prestations,
                creation: {{ $errors->any() ? 'true' : 'false' }},
                edition: null,
                ouvrirCreation() {
                    this.creation = true;
                    this.$nextTick(() => this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },
                fermerCreation() {
                    this.creation = false;
                },
                ouvrirEdition(carnet) {
                    this.edition = { ...carnet };
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
