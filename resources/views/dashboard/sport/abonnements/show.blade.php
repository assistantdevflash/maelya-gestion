<x-dashboard-layout>
    {{-- Fiche abonnement : paiement, renouvellement, suspension et annulation
         renvoient la fiche re-rendue (ou naviguent vers le nouvel abonnement). --}}
    <div x-data="maelyaAjax.page('[data-abonnement-zone]', '[data-abonnement-retour]')">
        <div data-abonnement-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-abonnement-zone class="space-y-5">
            @include('dashboard.sport.abonnements._show')
        </div>
    </div>
</x-dashboard-layout>
