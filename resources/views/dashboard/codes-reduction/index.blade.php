<x-dashboard-layout>
    @php
        $js = fn ($valeur) => json_encode($valeur, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    @endphp

    {{-- Données des codes de la page, lues par Alpine via un bloc JSON.
         Évite d'injecter du JSON dans un attribut HTML. Mis à jour par chaque
         réponse AJAX (`donnees` de la charge utile). --}}
    <script type="application/json" id="codes-donnees">{!! json_encode($codesDonnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    {{-- Remises & Avoirs : création, modification, duplication, activation,
         suppression, génération en lot et avoirs renvoient le fragment re-rendu
         par le serveur, sans rechargement. --}}
    <div class="space-y-5"
         x-data="remisesAvoirs()"
         @keydown.escape.window="fermerTout()"
         @maelya-ajax-succes="
             if ($event.detail.data.donnees) donnees = $event.detail.data.donnees;
             if ($event.detail.data.clients) clientsListe = $event.detail.data.clients;
             fermerModal();
         ">
        <div data-remises-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-remises-zone class="space-y-5">
            @include('dashboard.codes-reduction._index')
        </div>
    </div>

    @push('scripts')
    <script>
        function remisesAvoirs() {
            const page = maelyaAjax.page('[data-remises-zone]', '[data-remises-retour]');

            return {
                ...page,
                init() {
                    page.init.call(this);
                    this.initRemises();
                },
                onglet: '{{ $onglet ?? 'codes' }}',
                modal: null,
                panier: 10000,
                donnees: {},
                toast: { visible: false, message: '' },
                historique: { ouvert: false, chargement: false, code: '', lignes: [] },
                form: {},

                clientsListe: {!! $js($clientsListe) !!},
                rechercheClient: '',
                listeOuverte: false,

                get clientsFiltres() {
                    const q = (this.rechercheClient || '').toLowerCase().trim();
                    const liste = this.clientsListe || [];

                    if (q.length < 2) return liste.slice(0, 8);

                    return liste.filter(c => c.search.includes(q)).slice(0, 8);
                },

                get clientChoisi() {
                    if (! this.form.client_id) return null;

                    return (this.clientsListe || []).find(c => c.id === this.form.client_id) || null;
                },

                choisirClient(client) {
                    this.form.client_id = client.id;
                    this.rechercheClient = '';
                    this.listeOuverte = false;
                },

                retirerClient() {
                    this.form.client_id = '';
                    this.rechercheClient = '';
                },
                initRemises() {
                    this.form = this.formVide();

                    const bloc = document.getElementById('codes-donnees');
                    try {
                        this.donnees = bloc ? JSON.parse(bloc.textContent || '{}') : {};
                    } catch (e) {
                        this.donnees = {};
                    }

                    @if($errors->any())
                    // Retour de validation : on rouvre la modale avec les valeurs saisies.
                    this.form = Object.assign(this.formVide(), {
                        id: {{ $js(old('_id')) }},
                        code: {{ $js(old('code', '')) }},
                        description: {{ $js(old('description', '')) }},
                        type: {{ $js(old('type', 'pourcentage')) }},
                        valeur: {{ $js(old('valeur', 10)) }},
                        plafond_remise: {{ $js(old('plafond_remise', '')) }},
                        montant_minimum: {{ $js(old('montant_minimum', '')) }},
                        date_debut: {{ $js(old('date_debut', '')) }},
                        date_fin: {{ $js(old('date_fin', '')) }},
                        limite_utilisation: {{ $js(old('limite_utilisation', '')) }},
                        client_id: {{ $js(old('client_id', '')) }},
                    });
                    this.modal = 'code';
                    @endif
                },

                formVide() {
                    return {
                        id: null, code: '', description: '', type: 'pourcentage',
                        valeur: 10, plafond_remise: '', montant_minimum: '',
                        date_debut: '', date_fin: '', limite_utilisation: '', client_id: '',
                    };
                },

                ouvrirCreation() {
                    this.form = this.formVide();
                    this.rechercheClient = '';
                    this.listeOuverte = false;
                    this.modal = 'code';
                },

                ouvrirEdition(id) {
                    this.form = Object.assign(this.formVide(), this.donnees[id] || {});
                    this.rechercheClient = '';
                    this.listeOuverte = false;
                    this.modal = 'code';
                },

                ouvrirLot() {
                    this.modal = 'lot';
                },

                fermerTout() {
                    this.modal = null;
                    this.listeOuverte = false;
                    this.historique.ouvert = false;
                },

                // Après une action réussie : la modale de saisie se referme.
                fermerModal() {
                    this.modal = null;
                    this.listeOuverte = false;
                },

                genererCode() {
                    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
                    let resultat = '';
                    for (let i = 0; i < 8; i++) {
                        resultat += chars.charAt(Math.floor(Math.random() * chars.length));
                    }
                    return resultat;
                },

                formatPrix(valeur) {
                    return new Intl.NumberFormat('fr-FR').format(Math.max(0, Math.round(valeur || 0)));
                },

                get remiseApercu() {
                    const panier = Number(this.panier) || 0;
                    const valeur = Number(this.form.valeur) || 0;

                    let remise = this.form.type === 'pourcentage'
                        ? Math.round(panier * valeur / 100)
                        : Math.min(valeur, panier);

                    if (this.form.type === 'pourcentage' && Number(this.form.plafond_remise) > 0) {
                        remise = Math.min(remise, Number(this.form.plafond_remise));
                    }

                    return Math.max(0, Math.min(remise, panier));
                },

                copier(code) {
                    const confirmer = () => this.afficherToast(code + ' copié');

                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(code).then(confirmer).catch(confirmer);
                    } else {
                        const champ = document.createElement('textarea');
                        champ.value = code;
                        document.body.appendChild(champ);
                        champ.select();
                        try { document.execCommand('copy'); } catch (e) {}
                        document.body.removeChild(champ);
                        confirmer();
                    }
                },

                afficherToast(message) {
                    this.toast = { visible: true, message: message };
                    clearTimeout(this._toast);
                    this._toast = setTimeout(() => { this.toast.visible = false; }, 2000);
                },

                ouvrirHistorique(code, url) {
                    this.historique = { ouvert: true, chargement: true, code: code, lignes: [] };

                    fetch(url, { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json())
                        .then(d => {
                            this.historique.chargement = false;
                            this.historique.lignes = d.lignes || [];
                        })
                        .catch(() => {
                            this.historique.chargement = false;
                            this.historique.lignes = [];
                        });
                },
            };
        }
    </script>
    @endpush
</x-dashboard-layout>
