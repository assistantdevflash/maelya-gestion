<x-dashboard-layout>
    {{-- Fiche vente : annuler la vente, créer un avoir ou envoyer le sondage
         renvoient la fiche re-rendue, remplacée ici sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-vente-zone]', '[data-vente-retour]')">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-vente-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-vente-zone class="max-w-5xl mx-auto space-y-6 px-3 sm:px-4">
            @include('dashboard.caisse._show')
        </div>
    </div>
</x-dashboard-layout>
