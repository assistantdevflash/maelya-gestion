<x-dashboard-layout>
    {{-- Fiche dépôt pressing : retrait, paiement, statut et annulation
         renvoient la fiche re-rendue, sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-pressing-zone]', '[data-pressing-retour]')">
        <div data-pressing-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-pressing-zone class="max-w-5xl mx-auto space-y-5">
            @include('dashboard.pressing.depots._show')
        </div>
    </div>

    @push('scripts')
    <script>
        function copierLien(id) {
            const input = document.getElementById(id);
            if (!input) return;

            input.select();
            input.setSelectionRange(0, 99999);

            if (navigator.clipboard) {
                navigator.clipboard.writeText(input.value);
            } else {
                document.execCommand('copy');
            }
        }
    </script>
    @endpush
</x-dashboard-layout>
