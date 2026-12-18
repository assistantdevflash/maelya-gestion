<x-dashboard-layout>
<div class="space-y-5" x-data="{ ...maelyaAjax.page('[data-fidelite-zone]', '[data-fidelite-retour]'),
    showConfig: false,
    showAjuster: false,
    ajusterClient: null,
    ajusterNom: '',
    showRecompenser: false,
    recompenserClient: null,
    recompenserNom: '',
    recompenserPoints: 0,
    baseHistorique: '{{ url('/dashboard/fidelite') }}',
    histo: { ouvert: false, chargement: false, nom: '', solde: 0, lignes: [] },

    ouvrirHistorique(id, nom) {
        this.histo = { ouvert: true, chargement: true, nom: nom, solde: 0, lignes: [] };

        fetch(this.baseHistorique + '/' + id + '/historique', { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(d => {
                this.histo.chargement = false;
                this.histo.solde = d.solde;
                this.histo.lignes = d.lignes || [];
            })
            .catch(() => { this.histo.chargement = false; });
    },
}"
     @maelya-ajax-succes="showConfig = false; showRecompenser = false; showAjuster = false">
    <div data-fidelite-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    <div data-fidelite-zone class="space-y-5">
        @include('dashboard.fidelite._index')
    </div>
</div>
</x-dashboard-layout>
