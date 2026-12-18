<x-dashboard-layout>
    {{-- Salle : ajout, modification, activation et suppression des tables
         renvoient la salle re-rendue, sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-salle-zone]', '[data-salle-retour]')">
        <div data-salle-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-salle-zone class="space-y-5">
            @include('dashboard.restaurant._salle')
        </div>
    </div>
</x-dashboard-layout>
