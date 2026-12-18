<x-dashboard-layout>
{{-- Liste des commandes boutique : accepter une commande ou les actions
     groupées renvoient la liste re-rendue, remplacée sans rechargement. --}}
<div x-data="maelyaAjax.page('[data-commandes-zone]', '[data-commandes-retour]', { apres: () => window.rafraichirSelectionCommandes && window.rafraichirSelectionCommandes() })">
    {{-- Message d'action (succès / erreur) : hors de la zone remplacée --}}
    <div data-commandes-retour class="maelya-retour" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

    {{-- Zone remplacée par le fragment serveur après chaque mutation --}}
    <div data-commandes-zone class="space-y-8">
        @include('dashboard.boutique.commandes._contenu')
    </div>
</div>
@push('scripts')
<script>
// ── Sélection multiple : la barre d'actions n'apparaît qu'à la sélection ──
// Les éléments sont relus à chaque passage : la liste est remplacée par le
// fragment serveur après chaque mutation.
(function () {
    const cases = () => Array.from(document.querySelectorAll('[data-selection]'));

    window.rafraichirSelectionCommandes = function () {
        const barre   = document.getElementById('form-actions-groupees');
        const tout    = document.getElementById('cocher-tout');
        const compter = document.getElementById('compteur-selection');
        const toutes  = cases();
        const cochees = toutes.filter(c => c.checked).length;

        if (barre) barre.classList.toggle('hidden', cochees === 0);
        if (compter) {
            compter.textContent = cochees + ' sélectionnée(s)';
            compter.classList.toggle('hidden', cochees === 0);
        }
        if (tout) {
            tout.checked = toutes.length > 0 && cochees === toutes.length;
            tout.indeterminate = cochees > 0 && cochees < toutes.length;
        }
    };

    document.addEventListener('change', (e) => {
        if (e.target.id === 'cocher-tout') {
            cases().forEach(c => { c.checked = e.target.checked; });
        }
        if (e.target.id === 'cocher-tout' || e.target.matches('[data-selection]')) {
            window.rafraichirSelectionCommandes();
        }
    });

    window.rafraichirSelectionCommandes();
})();

// ── Nouvelle commande en attente : rafraîchissement du compteur ──────
(function () {
    const badge = document.getElementById('badge-nouvelles');
    if (! badge) return;

    const url = @json(route('dashboard.boutique.commandes.count-nouvelles'));
    let dernier = {{ (int) ($stats['nouvelles'] ?? 0) }};

    setInterval(async () => {
        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (! res.ok) return;
            const data = await res.json();

            if (data.count > dernier) {
                badge.textContent = data.count;
                badge.classList.remove('hidden');
                badge.classList.add('animate-pulse');
            }
            dernier = data.count;
        } catch (e) { /* hors ligne : on réessaiera */ }
    }, 30000);
})();
</script>
@endpush
</x-dashboard-layout>
