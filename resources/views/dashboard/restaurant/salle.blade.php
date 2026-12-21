<x-dashboard-layout>
    {{-- Salle : ajout, modification, activation et suppression des tables
         renvoient la salle re-rendue, sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-salle-zone]')">

        <div data-salle-zone class="space-y-5">
            @include('dashboard.restaurant._salle')
        </div>
    </div>
</x-dashboard-layout>
