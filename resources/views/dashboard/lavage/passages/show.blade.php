<x-dashboard-layout>
    {{-- Fiche lavage : statut, annulation et encaissement renvoient la fiche re-rendue. --}}
    <div x-data="maelyaAjax.page('[data-lavage-zone]')">

        <div data-lavage-zone class="max-w-5xl mx-auto space-y-5">
            @include('dashboard.lavage.passages._show')
        </div>
    </div>
</x-dashboard-layout>
