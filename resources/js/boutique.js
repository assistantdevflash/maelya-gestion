/**
 * Panier de la boutique publique — store Alpine partagé par toutes les pages.
 *
 * La clé de stockage reste `panier_{institutId}` : les paniers déjà présents
 * dans les navigateurs restent valides (mêmes articles, même format).
 *
 * Le total du panier n'inclut les frais de livraison que lorsqu'ils sont
 * connus (pas de zones de livraison). Avec des zones, le frais dépend du
 * choix du client au checkout : le panier affiche « selon votre zone ».
 */
import { toast } from './toast.js';

/** Montant formaté à la française (espaces insécables, sans décimale). */
/** Clé unique d'un article : un produit et un plat peuvent partager le même id. */
function cleArticle(article) {
    return String(article.type || 'produit') + ':' + String(article.id);
}

export function formaterMontant(valeur) {
    return new Intl.NumberFormat('fr-FR').format(Math.max(0, Math.round(Number(valeur) || 0)));
}

export function enregistrerBoutique(config = {}) {
    const cfg = {
        institutId: config.institutId != null ? String(config.institutId) : '',
        fraisLivraison: Number(config.fraisLivraison) || 0,
        aZonesLivraison: Boolean(config.aZonesLivraison),
        seuilLivraisonGratuite: Number(config.seuilLivraisonGratuite) || 0,
    };

    window.formatFcfa = formaterMontant;

    // Hors boutique (pages d'authentification, vitrine…), public.js est aussi
    // chargé : sans identifiant d'établissement, pas de store panier.
    if (! cfg.institutId) return null;

    const cle = 'panier_' + cfg.institutId;

    Alpine.store('panier', {
        articles: [],
        panierOuvert: false,
        fraisLivraison: cfg.fraisLivraison,
        aZonesLivraison: cfg.aZonesLivraison,
        seuilLivraisonGratuite: cfg.seuilLivraisonGratuite,
        _paramTraite: false,

        /** Lit le panier local (tolérant : stockage corrompu ou indisponible). */
        charger() {
            try {
                const brut = JSON.parse(localStorage.getItem(cle) || '[]');
                this.articles = Array.isArray(brut)
                    ? brut.filter((item) => item && item.prix && item.prix > 0 && item.quantite > 0)
                    : [];
            } catch (e) {
                this.articles = [];
            }

            // Retour d'une fiche produit avec `?panier=1` : on ouvre le panier
            // et on retire uniquement ce paramètre de l'URL.
            if (! this._paramTraite) {
                this._paramTraite = true;
                try {
                    const params = new URLSearchParams(location.search);
                    if (params.get('panier') === '1') {
                        this.ouvrirPanier();
                        params.delete('panier');
                        const reste = params.toString();
                        history.replaceState(null, '', location.pathname + (reste ? '?' + reste : '') + location.hash);
                    }
                } catch (e) { /* URL non standard : sans effet */ }
            }
        },

        sauvegarder() {
            try {
                localStorage.setItem(cle, JSON.stringify(this.articles));
            } catch (e) {
                // Stockage plein ou refusé : le panier reste utilisable le temps de la visite.
            }
        },

        /** Quantité maximale commandable (stock nul = illimité). */
        stockMax(item) {
            return (item.stock === null || item.stock === undefined) ? Infinity : item.stock;
        },

        /**
         * Ajoute un article (ou augmente sa quantité).
         * Retourne `true` si l'article a été ajouté, `false` si le stock bloque.
         */
        ajouter(produit, quantite = 1) {
            if (! produit || ! produit.id) return false;

            if (! produit.type) produit = { ...produit, type: 'produit' };
            const index = this.articles.findIndex((item) => cleArticle(item) === cleArticle(produit));

            if (index >= 0) {
                const item = this.articles[index];
                item.prix = produit.prix;
                item.nom = produit.nom;
                item.stock = produit.stock;
                if (produit.photo) item.photo = produit.photo;

                const max = this.stockMax(item);
                const nouvelle = item.quantite + quantite;

                if (nouvelle > max) {
                    toast(`Stock insuffisant (max : ${produit.stock})`, 'error');
                    return false;
                }
                item.quantite = nouvelle;
            } else {
                this.articles.push({ ...produit, quantite });
            }

            this.sauvegarder();
            return true;
        },

        augmenter(index) {
            const item = this.articles[index];
            if (! item) return;
            if (item.quantite < this.stockMax(item)) {
                item.quantite++;
                this.sauvegarder();
            }
        },

        diminuer(index) {
            const item = this.articles[index];
            if (! item) return;
            if (item.quantite > 1) {
                item.quantite--;
                this.sauvegarder();
            } else {
                this.retirer(index);
            }
        },

        retirer(index) {
            this.articles.splice(index, 1);
            this.sauvegarder();
        },

        vider() {
            this.articles = [];
            this.sauvegarder();
        },

        /**
         * Aligne le panier sur un catalogue dont les prix/stocks ont pu changer.
         *
         * @param {Array<object>|object} catalogue liste d'articles ou carte {id: article}
         * @param {{retirerInconnus?: boolean}} options
         * @returns {{retires: string[], prixChanges: string[]}}
         */
        synchroniser(catalogue, { retirerInconnus = false } = {}) {
            const fiches = {};
            if (Array.isArray(catalogue)) {
                catalogue.forEach((p) => { fiches[cleArticle(p)] = p; });
            } else if (catalogue && typeof catalogue === 'object') {
                Object.keys(catalogue).forEach((id) => {
                    fiches[cleArticle({ id, type: catalogue[id]?.type }) ] = catalogue[id];
                });
            }

            const retires = [];
            const prixChanges = [];
            const conserve = [];

            this.articles.forEach((item) => {
                const fiche = fiches[cleArticle(item)];

                if (! fiche) {
                    if (retirerInconnus) retires.push(item.nom || 'un article');
                    else conserve.push(item);
                    return;
                }

                if (fiche.stock !== null && fiche.stock !== undefined && fiche.stock <= 0) {
                    retires.push(fiche.nom);
                    return;
                }

                if (item.prix !== fiche.prix) {
                    prixChanges.push(fiche.nom);
                    item.prix = fiche.prix;
                }

                if (fiche.stock !== null && fiche.stock !== undefined && item.quantite > fiche.stock) {
                    item.quantite = fiche.stock;
                }

                item.nom = fiche.nom;
                item.type = fiche.type || item.type || 'produit';
                if (fiche.photo) item.photo = fiche.photo;

                conserve.push(item);
            });

            this.articles = conserve;
            this.sauvegarder();

            return { retires, prixChanges };
        },

        ouvrirPanier() {
            this.panierOuvert = true;
            document.body.style.overflow = 'hidden';
        },

        fermerPanier() {
            this.panierOuvert = false;
            document.body.style.overflow = '';
        },

        get totalArticles() {
            return this.articles.reduce((sum, item) => sum + item.quantite, 0);
        },

        get sousTotal() {
            return this.articles.reduce((sum, item) => sum + (item.prix * item.quantite), 0);
        },

        /** Frais de livraison effectifs (seuil de livraison offerte appliqué). */
        get fraisEffectif() {
            if (this.seuilLivraisonGratuite > 0 && this.sousTotal >= this.seuilLivraisonGratuite) {
                return 0;
            }

            return this.fraisLivraison;
        },

        /**
         * Total affiché dans le panier : sans frais fixes quand la livraison
         * dépend de la zone (le montant sera connu au checkout).
         */
        get total() {
            return this.sousTotal + (this.aZonesLivraison ? 0 : this.fraisEffectif);
        },

        /** Montant restant pour atteindre la livraison offerte (0 = atteinte ou inactive). */
        get resteLivraisonOfferte() {
            if (this.seuilLivraisonGratuite <= 0) return 0;
            if (this.sousTotal >= this.seuilLivraisonGratuite) return 0;

            return this.seuilLivraisonGratuite - this.sousTotal;
        },
    });

    const store = Alpine.store('panier');
    store.charger();

    return store;
}
