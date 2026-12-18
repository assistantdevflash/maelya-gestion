<x-dashboard-layout>
    {{-- File d'attente : « Démarrer » / « Terminer » renvoient la file re-rendue. --}}
    <div x-data="maelyaAjax.page('[data-lavage-file-zone]', '[data-lavage-file-retour]')">
        <div data-lavage-file-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-lavage-file-zone class="space-y-5">
            @include('dashboard.lavage._file')
        </div>
    </div>
</x-dashboard-layout>
