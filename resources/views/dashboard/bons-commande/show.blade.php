<x-dashboard-layout>
    <x-slot name="title">Bon de commande {{ $bon->numero }}</x-slot>

    {{-- Fiche bon de commande : réceptionner, envoyer, annuler ou supprimer
         renvoient la fiche re-rendue, remplacée ici sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-bon-zone]', '[data-bon-retour]')">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-bon-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-bon-zone class="space-y-4">
            @include('dashboard.bons-commande._show')
        </div>
    </div>
</x-dashboard-layout>
