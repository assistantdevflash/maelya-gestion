<x-dashboard-layout>
    {{-- Retraits du jour : statut et retrait renvoient la page re-rendue. --}}
    <div x-data="maelyaAjax.page('[data-retraits-zone]')">

        <div data-retraits-zone class="space-y-5">
            @include('dashboard.pressing._retraits')
        </div>
    </div>
</x-dashboard-layout>
