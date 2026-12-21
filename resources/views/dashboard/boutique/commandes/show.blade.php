<x-dashboard-layout>
{{-- Fiche commande boutique : statut, paiement, notes, modification et
     suppression renvoient la fiche re-rendue, remplacée sans rechargement. --}}
<div x-data="maelyaAjax.page('[data-commande-zone]')">
    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-commande-zone class="space-y-8">
        @include('dashboard.boutique.commandes._show')
    </div>
</div>
</x-dashboard-layout>
