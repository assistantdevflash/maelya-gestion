<x-dashboard-layout>
<div x-data="maelyaAjax.page('[data-kanban-zone]')">
    <div data-kanban-zone>
        @include('dashboard.boutique.commandes._kanban')
    </div>
</div>
</x-dashboard-layout>
