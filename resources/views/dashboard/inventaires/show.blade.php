<x-dashboard-layout>
    <x-slot name="title">Inventaire {{ $inventaire->date_inventaire->format('d/m/Y') }}</x-slot>

    {{-- Fiche inventaire : valider applique les écarts au stock et renvoie la
         fiche re-rendue, remplacée ici sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-inventaire-zone]', '[data-inventaire-retour]')">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-inventaire-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-inventaire-zone class="space-y-4">
            @include('dashboard.inventaires._show')
        </div>
    </div>
</x-dashboard-layout>
