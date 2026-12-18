<x-dashboard-layout>
{{-- Fiche devis : accepter / refuser, envoyer par email, transformer ou
     supprimer renvoient un fragment de la fiche, remplacé ici sans
     rechargement (les actions qui changent de page naviguent). --}}
<div class="max-w-5xl mx-auto" x-data="devisPage">
    {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
    <div data-devis-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-devis-zone class="space-y-6">
        @include('dashboard.devis-factures.devis._contenu')
    </div>

    {{-- ═══ MODALS ═══ --}}
    <x-modal-confirm id="modal-transformer" title="Transformer en facture ?"
        message="Le devis &laquo;&nbsp;{{ $devis->numero }}&nbsp;&raquo; sera converti en facture de <strong>{{ number_format($devis->total_ttc, 0, ',', ' ') }} F</strong>."
        action="{{ route('dashboard.devis.transformer', ['devis' => $devis->id]) }}" method="POST" confirm="Confirmer" ajax="true" />

    <x-modal-confirm id="modal-dupliquer" title="Dupliquer ce devis ?"
        message="Un nouveau devis sera créé avec les mêmes lignes et le même client.<br>Le devis actuel ne sera pas modifié."
        :href="route('dashboard.devis.dupliquer', ['devis' => $devis->id])" confirm="Dupliquer" />

    <x-modal-confirm id="modal-supprimer" title="Supprimer ce devis ?"
        message="Cette action est irréversible. Le devis &laquo;&nbsp;{{ $devis->numero }}&nbsp;&raquo; sera définitivement supprimé."
        action="{{ route('dashboard.devis.destroy', ['devis' => $devis->id]) }}" method="DELETE" confirm="Supprimer" danger="true" ajax="true" />
</div>

@push('scripts')
<script>
// Modales de confirmation (composant `x-modal-confirm`, masquées par `hidden`).
function openModal(id) { document.getElementById(id)?.classList.remove('hidden'); }

document.addEventListener('alpine:init', () => {
    Alpine.data('devisPage', () => ({
        zone: null,
        retour: null,
        enCours: false,

        init() {
            this.zone = this.$el.querySelector('[data-devis-zone]');
            this.retour = this.$el.querySelector('[data-devis-retour]');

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
                window.maelyaAjax.message(this.retour, resultat.message, 'error');
                return;
            }

            // Suppression, transformation : la suite se passe sur une autre page.
            if (resultat.data.redirect) {
                window.location.href = resultat.data.redirect;
                return;
            }

            if (resultat.data.html && this.zone) {
                this.zone.innerHTML = resultat.data.html;
            }

            window.maelyaAjax.message(this.retour, resultat.message);
        },
    }));
});
</script>
@endpush
</x-dashboard-layout>
