<x-dashboard-layout>
    @php
        $currentTab = request('onglet', 'achats');
    @endphp

    {{-- Fiche client : photos (ajout / suppression) et régénération de la carte
         de fidélité renvoient la fiche re-rendue par le serveur, sans rechargement.
         L'onglet affiché est conservé (état Alpine sur ce conteneur). --}}
    <div x-data="{ ...maelyaAjax.page('[data-client-zone]', '[data-client-retour]'), tab: @js($currentTab), setTab(t) {
            this.tab = t;
            history.replaceState(null, '', '?onglet=' + t);
            this.$nextTick(() => this.centrerOnglet());
        },
        centrerOnglet() {
            const el = this.$refs.tabsScroll;
            const b = el ? el.querySelector('.onglet-actif') : null;
            if (!el || !b || !el.clientWidth) return;
            el.scrollTo({ left: b.offsetLeft - el.clientWidth / 2 + b.offsetWidth / 2, behavior: 'smooth' });
        }
    }" class="max-w-6xl mx-auto space-y-5 py-4">
        <div data-client-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-client-zone class="space-y-5">
            @include('dashboard.clients._show')
        </div>
    </div>
</x-dashboard-layout>
