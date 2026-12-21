<x-dashboard-layout>
    <meta http-equiv="refresh" content="30">

    {{-- Écran cuisine : « Prêt » / « Tout est prêt » renvoient la liste
         re-rendue, sans perdre la position dans la file. --}}
    <div x-data="maelyaAjax.page('[data-cuisine-zone]')">

        <div data-cuisine-zone class="space-y-5">
            @include('dashboard.restaurant._cuisine')
        </div>
    </div>
</x-dashboard-layout>
