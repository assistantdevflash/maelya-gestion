<x-dashboard-layout>
<x-slot name="title">Avis clients</x-slot>

{{-- Page « Avis clients » : approuver / rejeter renvoient la page re-rendue,
     remplacée sans rechargement. --}}
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8"
     x-data="maelyaAjax.page('[data-avis-zone]', '[data-avis-retour]')">
    {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
    <div data-avis-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-avis-zone class="space-y-6">
        @include('dashboard.avis._contenu')
    </div>
</div>
</x-dashboard-layout>
