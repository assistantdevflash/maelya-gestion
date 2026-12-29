<x-dashboard-layout>
{{-- Modération des avis produits : approuver / refuser / répondre renvoient
     la liste re-rendue (fragment serveur), remplacée sans rechargement. --}}
<div x-data="maelyaAjax.page('[data-avis-zone]')">
    <div data-avis-zone class="space-y-8">
        @include('dashboard.boutique.avis._contenu')
    </div>
</div>
</x-dashboard-layout>
