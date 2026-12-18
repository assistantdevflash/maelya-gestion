<x-dashboard-layout>
<div x-data="rdvPage">
    {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
    <div data-rdv-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    {{-- Zone remplacée par le fragment serveur après chaque action --}}
    <div data-rdv-zone class="space-y-5">
        @include('dashboard.rdv._contenu')
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('rdvPage', () => ({
                actionEnCours: false,
                zone: null,
                retour: null,

                init() {
                    this.zone = this.$el.querySelector('[data-rdv-zone]');
                    this.retour = this.$el.querySelector('[data-rdv-retour]');

                    // Actions rapides de la liste (confirmer / terminer / annuler) :
                    // le serveur renvoie le fragment re-rendu + le message.
                    this.$el.addEventListener('submit', (e) => {
                        const form = e.target;

                        if (!(form instanceof HTMLFormElement) || ! form.hasAttribute('data-ajax')) return;
                        if (! this.zone || ! this.zone.contains(form)) return;

                        e.preventDefault();
                        this.envoyerAction(form);
                    });
                },

                async envoyerAction(form) {
                    if (this.actionEnCours) return;
                    this.actionEnCours = true;

                    const bouton = form.querySelector('button[type="submit"]');
                    if (bouton) bouton.disabled = true;

                    // Les mêmes actions servent la fiche du RDV : le fragment de
                    // la liste n'est demandé que depuis cette page.
                    let url = form.action;
                    if (form.dataset.fragment) {
                        const cible = new URL(url, window.location.origin);
                        cible.searchParams.set('fragment', form.dataset.fragment);
                        url = cible.href;
                    }

                    const resultat = await window.maelyaAjax.envoyer(url, { body: new FormData(form) });

                    if (resultat.ok) {
                        this.appliquer(resultat);
                        window.maelyaAjax.message(this.retour, resultat.message);
                    } else {
                        if (bouton) bouton.disabled = false;
                        window.maelyaAjax.message(this.retour, resultat.message, 'error');
                    }

                    this.actionEnCours = false;
                },

                /** Remplace la liste par le fragment serveur et met le RDV en évidence. */
                appliquer(resultat) {
                    if (resultat.data.html && this.zone) {
                        this.zone.innerHTML = resultat.data.html;
                        window.maelyaAjax.surligner(this.zone, resultat.data.cible);
                    }
                },
            }));
        });
    </script>
    @endpush
</div>
</x-dashboard-layout>
