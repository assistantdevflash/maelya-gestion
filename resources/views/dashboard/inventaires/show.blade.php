<x-dashboard-layout>
    <x-slot name="title">Inventaire {{ $inventaire->date_inventaire->format('d/m/Y') }}</x-slot>

    {{-- Fiche inventaire : valider applique les écarts au stock et renvoie la
         fiche re-rendue, remplacée ici sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-inventaire-zone]')">
        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-inventaire-zone class="space-y-4">
            @include('dashboard.inventaires._show')
        </div>
    </div>
</x-dashboard-layout>
