<x-dashboard-layout>
    {{-- Fiche abonnement : paiement, renouvellement, suspension et annulation
         renvoient la fiche re-rendue (ou naviguent vers le nouvel abonnement). --}}
    <div x-data="maelyaAjax.page('[data-abonnement-zone]')">

        <div data-abonnement-zone class="space-y-5">
            @include('dashboard.sport.abonnements._show')
        </div>
    </div>
</x-dashboard-layout>
