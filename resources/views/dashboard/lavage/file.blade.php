<x-dashboard-layout>
    {{-- File d'attente : « Démarrer » / « Terminer » renvoient la file re-rendue. --}}
    <div x-data="maelyaAjax.page('[data-lavage-file-zone]')">

        <div data-lavage-file-zone class="space-y-5">
            @include('dashboard.lavage._file')
        </div>
    </div>
</x-dashboard-layout>
