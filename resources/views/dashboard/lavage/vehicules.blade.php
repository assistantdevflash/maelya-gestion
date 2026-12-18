<x-dashboard-layout>
    {{-- Véhicules : création, correction, archivage et suppression renvoient la
         liste re-rendue par le serveur (fragment `_vehicules`), sans rechargement. --}}
    <div
         x-data="{ ...maelyaAjax.page('[data-vehicules-zone]', '[data-vehicules-retour]'), ...vehiculesPage(@js(url('dashboard/lavage/vehicules')), @js($categories->map(fn ($c) => ['id' => $c->id, 'nom' => $c->nom, 'actif' => (bool) $c->actif])->values())) }"
         @maelya-ajax-succes="fermerCreation(); edition = null">
        <div data-vehicules-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-vehicules-zone class="space-y-5">
            @include('dashboard.lavage._vehicules')
        </div>
    </div>

    @push('scripts')
    <script>
        function clientPicker(initialId, initialNom) {
            return {
                query: initialNom || '',
                selected: initialId ? { id: initialId, nom: initialNom } : null,
                resultats: [],
                open: false,
                requete: 0,
                async rechercher() {
                    if (this.selected || this.query.trim().length < 2) {
                        this.resultats = [];
                        return;
                    }

                    const requete = ++this.requete;

                    const reponse = await fetch('{{ route('dashboard.lavage.clients.recherche') }}?q=' + encodeURIComponent(this.query), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    });

                    const resultats = reponse.ok ? await reponse.json() : [];

                    // Réponse obsolète ou client déjà choisi : ne pas rouvrir.
                    if (requete !== this.requete || this.selected) {
                        return;
                    }

                    this.resultats = resultats;
                    this.open = true;
                },
                choisir(client) {
                    this.selected = client;
                    this.query = client.nom;
                    this.open = false;
                    this.resultats = [];
                },
                effacer() {
                    this.selected = null;
                    this.query = '';
                    this.resultats = [];
                    this.open = false;
                },
            };
        }

        function vehiculesPage(baseUrl, categories) {
            return {
                baseUrl,
                categories,
                edition: null,
                creation: {{ $errors->any() ? 'true' : 'false' }},
                ouvrirCreation() {
                    this.creation = true;
                    this.$nextTick(() => {
                        this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        document.querySelectorAll('[data-plaque]').forEach(el => window.masquerPlaque && window.masquerPlaque(el));
                    });
                },
                fermerCreation() {
                    this.creation = false;
                },
                ouvrirEdition(vehicule) {
                    this.edition = { ...vehicule };
                    this.$nextTick(() => {
                        document.querySelectorAll('[data-plaque]').forEach(el => window.masquerPlaque && window.masquerPlaque(el));
                    });
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
