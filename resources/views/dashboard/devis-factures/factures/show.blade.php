<x-dashboard-layout>
{{-- Fiche facture : paiement, statut, relance, email, pied de page et
     annulation renvoient la fiche re-rendue, remplacée ici sans rechargement. --}}
<div class="max-w-5xl mx-auto" x-data="facturePage">
    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-facture-zone class="space-y-6">
        @include('dashboard.devis-factures.factures._contenu')
    </div>

</div>

@push('scripts')
<script>
// Modales de confirmation (composant `x-modal-confirm`, masquées par `hidden`).
function openModal(id) { document.getElementById(id)?.classList.remove('hidden'); }

document.addEventListener('alpine:init', () => {
    Alpine.data('facturePage', () => ({
        zone: null,
        enCours: false,

        init() {
            this.zone = this.$el.querySelector('[data-facture-zone]');

            this.$el.addEventListener('submit', (e) => {
                const form = e.target;

                if (! (form instanceof HTMLFormElement) || ! form.hasAttribute('data-ajax')) return;

                e.preventDefault();
                this.envoyer(form);
            });
        },

        async envoyer(form) {
            if (this.enCours) return;

            this.enCours = true;
            const bouton = form.querySelector('button');
            if (bouton) bouton.disabled = true;

            const resultat = await window.maelyaAjax.envoyer(form.action, { body: new FormData(form) });

            if (bouton) bouton.disabled = false;
            this.enCours = false;

            if (! resultat.ok) {
                window.maelyaAjax.toast(resultat.message, 'error');
                return;
            }

            // Modale de paiement (hors zone) : refermée une fois le paiement pris.
            if (form.dataset.fermer) {
                document.querySelector(form.dataset.fermer)?.classList.add('hidden');
            }

            if (resultat.data.html && this.zone) {
                this.zone.innerHTML = resultat.data.html;
            }

            window.maelyaAjax.toast(resultat.message);
        },
    }));
});
</script>
@endpush
</x-dashboard-layout>
