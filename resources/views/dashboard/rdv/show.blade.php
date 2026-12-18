<x-dashboard-layout>
{{-- Fiche d'un rendez-vous : confirmer, terminer ou annuler renvoient la fiche
     re-rendue, remplacée ici sans rechargement. --}}
<div x-data="maelyaAjax.page('[data-rdv-zone]', '[data-rdv-retour]')">
    {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
    <div data-rdv-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-rdv-zone class="max-w-2xl mx-auto space-y-5">
        @include('dashboard.rdv._show')
    </div>
</div>
</x-dashboard-layout>
