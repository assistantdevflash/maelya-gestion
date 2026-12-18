@php
    $formulaireErreur = old('_formulaire');
    $modaleInitiale = $formulaireErreur === 'plat' ? 'plat' : ($formulaireErreur ? 'section' : null);
    $ongletInitial = $formulaireErreur === 'rattacher' ? 'rattacher' : 'creer';
@endphp

<x-dashboard-layout>
    {{-- Menu : plats et sections de la carte renvoient le fragment re-rendu par
         le serveur, sans rechargement. Les bascules « menu du jour » et
         « activer / désactiver » gardent leur appel JSON local (platLigneMenu). --}}
    <div class="max-w-5xl mx-auto"
         x-data="{ ...maelyaAjax.page('[data-menu-zone]', '[data-menu-retour]'), modale: @js($modaleInitiale), onglet: @js($ongletInitial) }"
         @maelya-ajax-succes="modale = null">
        <div data-menu-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-menu-zone class="space-y-5">
            @include('dashboard.restaurant._menu')
        </div>
    </div>

    @push('scripts')
        <script>
        /*
         * Ligne d'un plat : bascules « menu du jour » (§3.13) et
         * « activer / désactiver ».
         *
         * Ces bascules passaient par des formulaires qui rechargeaient tout
         * l'écran à chaque clic : on appelle maintenant les mêmes routes en
         * JSON (PATCH) et on met la ligne à jour (badge, étoile, état actif,
         * libellés), sans rechargement.
         */
        document.addEventListener('alpine:init', () => {
            Alpine.data('platLigneMenu', () => ({
                urlJour: '',
                urlActif: '',
                jour: false,
                actif: true,
                enCours: false,
                erreur: '',
                _erreurTimer: null,

                init() {
                    this.urlJour = this.$el.dataset.urlJour || '';
                    this.urlActif = this.$el.dataset.urlActif || '';
                    this.jour = this.$el.dataset.jour === '1';
                    this.actif = this.$el.dataset.actif === '1';
                },

                async basculerJour() {
                    await this.basculer(this.urlJour, 'jour', 'menu_du_jour');
                },

                async basculerActif() {
                    await this.basculer(this.urlActif, 'actif', 'actif');
                },

                /** Appelle la route en JSON et affecte `data.<cle>` à l'état `propriete`. */
                async basculer(url, propriete, cle) {
                    if (this.enCours || ! url) return;

                    this.enCours = true;
                    this.erreur = '';

                    try {
                        const reponse = await fetch(url, {
                            method: 'PATCH',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });

                        const data = await reponse.json().catch(() => ({}));

                        if (! reponse.ok || data.ok === false) {
                            throw new Error(data.message || 'Action impossible.');
                        }

                        this[propriete] = !! data[cle];
                    } catch (e) {
                        this.signalerErreur(e.message || 'Connexion perdue, réessayez.');
                    } finally {
                        this.enCours = false;
                    }
                },

                signalerErreur(texte) {
                    this.erreur = texte;
                    clearTimeout(this._erreurTimer);
                    this._erreurTimer = setTimeout(() => this.erreur = '', 4000);
                },
            }));
        });
        </script>

        @include('partials.telecharger-qr')
    @endpush
</x-dashboard-layout>
