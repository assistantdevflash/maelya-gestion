<x-dashboard-layout>
    @php
        $typeDemande = request('type');
        // Une seule « Séance à l'unité » : on ne la propose plus à la création.
        $typeDemande = $typeDemande === 'seance' && $seanceExistante ? null : $typeDemande;
    @endphp
    <div class="space-y-5"
     x-data="{ ...maelyaAjax.page('[data-formules-zone]', '[data-formules-retour]'), creation: {{ $errors->any() || $typeDemande ? 'true' : 'false' }} }"
     @maelya-ajax-succes="creation = false">
    <div data-formules-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    <div data-formules-zone class="space-y-5">
        @include('dashboard.sport._formules')
    </div>
</x-dashboard-layout>
