<x-dashboard-layout>
    <x-slot name="title">Crédit #{{ substr($credit->id, 0, 8) }}</x-slot>

    {{-- Fiche crédit : encaisser / reporter / réaménager / relancer renvoient
         la fiche re-rendue, remplacée ici sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-credits-zone]', '[data-credits-retour]')">
        {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
        <div data-credits-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
        <div data-credits-zone class="space-y-5">
            @include('dashboard.credits._contenu')
        </div>
    </div>

    <script>function openModal(id){document.getElementById(id)?.classList.remove('hidden');}</script>
</x-dashboard-layout>
