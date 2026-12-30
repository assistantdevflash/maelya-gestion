<x-dashboard-layout>
    @php
        // Ouverture par lien : les anciens onglets (devis, factures, commandes,
        // credits, remises, timeline) ramènent sur leur groupe + son sous-onglet.
        $aliases = [
            'devis'     => ['documents', 'devis'],
            'factures'  => ['documents', 'factures'],
            'commandes' => ['achats', 'commandes'],
            'credits'   => ['finances', 'credits'],
            'remises'   => ['finances', 'remises'],
            'timeline'  => ['activite', null],
        ];
        $demande = (string) request('onglet', 'achats');
        [$ongletInitial, $sousInitial] = $aliases[$demande] ?? [$demande, null];

        $sousParDefaut = [
            'achats'    => 'ventes',
            'documents' => 'devis',
            'finances'  => auth()->user()?->aFonctionnalite('credits') ? 'credits' : 'remises',
        ];

        if ($sousInitial) {
            $sousParDefaut[$ongletInitial] = $sousInitial;
        }
    @endphp

    {{-- Fiche client : photos (ajout / suppression) et régénération de la carte
         de fidélité renvoient la fiche re-rendue par le serveur, sans rechargement.
         L'onglet, les sous-onglets et le filtre d'activité sont conservés (état
         Alpine sur ce conteneur, hors zone remplacée). --}}
    <div x-data="{ ...maelyaAjax.page('[data-client-zone]'),
        tab: @js($ongletInitial),
        sous: @js($sousParDefaut),
        filtreActivite: 'tous',
        setTab(t) {
            this.tab = t;
            history.replaceState(null, '', '?onglet=' + t);
            this.$nextTick(() => this.centrerOnglet());
        },
        setSous(groupe, valeur) {
            this.sous[groupe] = valeur;
        },
        centrerOnglet() {
            const el = this.$refs.tabsScroll;
            const b = el ? el.querySelector('.onglet-actif') : null;
            if (!el || !b || !el.clientWidth) return;
            el.scrollTo({ left: b.offsetLeft - el.clientWidth / 2 + b.offsetWidth / 2, behavior: 'smooth' });
        }
    }" class="max-w-6xl mx-auto space-y-5 py-4">

        <div data-client-zone class="space-y-5">
            @include('dashboard.clients._show')
        </div>
    </div>
</x-dashboard-layout>
