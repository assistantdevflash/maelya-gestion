<x-dashboard-layout>
    {{-- Fiche vente : annuler la vente, créer un avoir ou envoyer le sondage
         renvoient la fiche re-rendue, remplacée ici sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-vente-zone]')">
        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-vente-zone class="max-w-5xl mx-auto space-y-6 px-3 sm:px-4">
            @include('dashboard.caisse._show')
        </div>
    </div>
</x-dashboard-layout>
