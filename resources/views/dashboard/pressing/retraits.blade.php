<x-dashboard-layout>
    {{-- Retraits du jour : statut et retrait renvoient la page re-rendue. --}}
    <div x-data="maelyaAjax.page('[data-retraits-zone]', '[data-retraits-retour]')">
        <div data-retraits-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-retraits-zone class="space-y-5">
            @include('dashboard.pressing._retraits')
        </div>
    </div>
</x-dashboard-layout>
