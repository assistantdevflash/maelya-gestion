<x-dashboard-layout>
    {{-- Accueil / pointage : pointage d'une entrée, encaissement d'une séance,
         annulation et inscription aux cours du jour renvoient le comptoir
         re-rendu par le serveur, sans rechargement de la page. --}}
    <div x-data="maelyaAjax.page('[data-accueil-zone]', '[data-accueil-retour]')">
        <div data-accueil-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-accueil-zone class="space-y-5">
            @include('dashboard.sport._accueil')
        </div>
    </div>

    @push('scripts')
    <script>
        function coursInscription(coursId, dateSeance) {
            return {
                ouvert: false,
                q: '',
                resultats: [],
                membreId: '',
                async chercher() {
                    if (this.q.trim().length < 2) { this.resultats = []; return; }
                    const params = new URLSearchParams({ q: this.q, cours_id: coursId, date_seance: dateSeance });
                    const r = await fetch(`{{ route('dashboard.sport.membres.recherche') }}?${params}`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    this.resultats = r.ok ? await r.json() : [];
                },
                choisir(m) {
                    this.membreId = m.id;
                    this.$nextTick(() => this.$refs.formulaire.requestSubmit());
                },
            };
        }

        function sportPointage(initial) {
            return {
                q: '',
                resultats: [],
                membreId: initial?.id ?? '',
                membreNom: initial?.nom ?? '',
                membreNumero: initial?.numero ?? '',
                membreTelephone: initial?.telephone ?? '',
                abonnement: initial?.abonnement ?? null,
                seances: initial?.seances_restantes ?? null,
                autresAbonnements: initial?.autres_abonnements ?? 0,
                async chercher() {
                    if (this.q.trim().length < 2) { this.resultats = []; return; }
                    const r = await fetch(`{{ route('dashboard.sport.membres.recherche') }}?q=${encodeURIComponent(this.q)}`, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    });
                    this.resultats = r.ok ? await r.json() : [];
                },
                choisir(m) {
                    this.membreId = m.id;
                    this.membreNom = m.nom;
                    this.membreNumero = m.numero;
                    this.membreTelephone = m.telephone;
                    this.abonnement = m.abonnement;
                    this.seances = m.seances_restantes ?? null;
                    this.autresAbonnements = Math.max(0, (m.abonnements?.length ?? 0) - 1);
                    this.resultats = [];
                    this.q = '';
                },
                reinitialiser() {
                    this.membreId = '';
                    this.membreNom = '';
                    this.membreNumero = '';
                    this.membreTelephone = '';
                    this.abonnement = null;
                    this.seances = null;
                    this.autresAbonnements = 0;
                    this.q = '';
                    this.resultats = [];
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
