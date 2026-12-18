<x-dashboard-layout>
    {{-- Fiche commande restaurant : envoyer en cuisine, servir, encaisser,
         ajouter / retirer un plat, commande en ligne — chaque action renvoie
         la fiche re-rendue, sans rechargement. --}}
    <div x-data="maelyaAjax.page('[data-commande-zone]', '[data-commande-retour]')">
        <div data-commande-retour class="maelya-retour mb-3" role="status" aria-live="polite"><div class="maelya-retour-interieur"></div></div>

        <div data-commande-zone class="max-w-5xl mx-auto space-y-5">
            @include('dashboard.restaurant.commandes._show')
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('restaurantAjoutArticle', (menu, produits, oldPrestation, oldProduit) => ({
                menu: menu || [],
                produits: produits || [],
                recherche: '',
                selection: null,

                init() {
                    // Après une erreur de validation, on remet l'article choisi.
                    const id = oldProduit || oldPrestation;
                    if (id) this.selection = this.tous.find((a) => a.id === id) ?? null;
                },

                get tous() {
                    return [
                        ...this.menu.map((plat) => ({ ...plat, type: 'carte', rupture: false })),
                        ...this.produits.map((produit) => ({ ...produit, type: 'bar', rupture: produit.stock <= 0 })),
                    ];
                },

                get resultats() {
                    const q = this.recherche.trim().toLowerCase();
                    if (q === '') return [];

                    return this.tous
                        .filter((a) => a.nom.toLowerCase().includes(q) || a.section.toLowerCase().includes(q))
                        .slice(0, 8);
                },

                choisir(article) {
                    if (article.rupture) return;
                    this.selection = article;
                    this.recherche = '';
                },

                effacer() {
                    this.selection = null;
                },

                format(montant) {
                    return new Intl.NumberFormat('fr-FR').format(parseInt(montant) || 0);
                },
            }));
        });
    </script>
    @endpush
</x-dashboard-layout>
