<x-dashboard-layout>
    {{-- Cours collectifs : création, modification, retrait du planning,
         inscriptions et présences renvoient le planning re-rendu par le
         serveur (fragment `_index`), sans rechargement de la page. --}}
    <div x-data="{ ...maelyaAjax.page('[data-cours-zone]'), creation: {{ $errors->any() ? 'true' : 'false' }} }"
         @maelya-ajax-succes="creation = false">

        <div data-cours-zone class="space-y-5">
            @include('dashboard.sport.cours._index')
        </div>
    </div>
</x-dashboard-layout>
