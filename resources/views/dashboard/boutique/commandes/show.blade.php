<x-dashboard-layout>
{{-- Fiche commande boutique : statut, paiement, notes, modification et
     suppression renvoient la fiche re-rendue, remplacée sans rechargement. --}}
<div x-data="maelyaAjax.page('[data-commande-zone]', '[data-commande-retour]')">
    {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
    <div data-commande-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-commande-zone class="space-y-8">
        @include('dashboard.boutique.commandes._show')
    </div>
</div>
</x-dashboard-layout>
