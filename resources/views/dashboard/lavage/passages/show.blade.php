<x-dashboard-layout>
    {{-- Fiche lavage : statut, annulation et encaissement renvoient la fiche re-rendue. --}}
    <div x-data="maelyaAjax.page('[data-lavage-zone]', '[data-lavage-retour]')">
        <div data-lavage-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-lavage-zone class="max-w-5xl mx-auto space-y-5">
            @include('dashboard.lavage.passages._show')
        </div>
    </div>
</x-dashboard-layout>
