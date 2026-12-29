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
        slug: config.slug || '',
        fraisLivraison: Number(config.fraisLivraison) || 0,
        aZonesLivraison: Boolean(config.aZonesLivraison),
        seuilLivraisonGratuite: Number(config.seuilLivraisonGratuite) || 0,
    };

    window.formatFcfa = formaterMontant;

    // Favoris : liste d'identifiants conservée dans le navigateur (aucun compte
    // requis). À la connexion d'un compte client (lot 4), la liste est fusionnée.
    const cleFavoris = 'favoris_' + cfg.institutId;

    Alpine.store('favoris', {
        ids: [],

        charger() {
            try {
                const brut = JSON.parse(localStorage.getItem(cleFavoris) || '[]');
                this.ids = Array.isArray(brut) ? brut.map(String) : [];
            } catch (e) {
                this.ids = [];
            }
        },

        /** Recharge les articles d'un panier abandonné depuis son jeton. */
        async _restaurer(jeton) {
            try {
                const reponse = await fetch('/shop/' + encodeURIComponent(cfg.slug) + '/panier/' + encodeURIComponent(jeton), {
                    headers: { 'Accept': 'application/json' },
                });

                if (! reponse.ok) return;

                const data = await reponse.json();
                const articles = Array.isArray(data.articles) ? data.articles : [];

                if (articles.length) {
                    this.articles = articles;
                    this.sauvegarder();
                    this.ouvrirPanier();
                }
            } catch (e) { /* restauration silencieuse */ }
        },

        sauvegarder() {
            try {
                localStorage.setItem(cleFavoris, JSON.stringify(this.ids));
            } catch (e) { /* stockage indisponible */ }
        },

        a(id) {
            return this.ids.includes(String(id));
        },

        basculer(id) {
            const cle = String(id);

            if (this.ids.includes(cle)) {
                this.ids = this.ids.filter((x) => x !== cle);
            } else {
                this.ids = [...this.ids, cle];
            }

            this.sauvegarder();
        },

        retirer(id) {
            this.ids = this.ids.filter((x) => x !== String(id));
            this.sauvegarder();
        },

        vider() {
            this.ids = [];
            this.sauvegarder();
        },

        get total() {
            return this.ids.length;
        },
    });

    // Hors boutique (pages d'authentification, vitrine…), public.js est aussi
    // chargé : sans identifiant d'établissement, pas de store panier.
    if (! cfg.institutId) return null;

    const cle = 'panier_' + cfg.institutId;
    const cleCode = 'panier_code_' + cfg.institutId;

    Alpine.store('panier', {
        articles: [],
        panierOuvert: false,
        codePromo: '',
        remise: 0,
        libelleRemise: '',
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

            try {
                this.codePromo = localStorage.getItem(cleCode) || '';
            } catch (e) {
                this.codePromo = '';
            }

            // Lien de relance : `?paniers={token}` restaure le panier enregistré.
            try {
                const params = new URLSearchParams(location.search);
                const jeton = params.get('paniers');

                if (jeton && ! this._restaurationTraitee && cfg.slug) {
                    this._restaurationTraitee = true;
                    this._restaurer(jeton);
                }
            } catch (e) { /* URL non standard */ }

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
            // Une remise est calculée sur un sous-total précis : elle doit être
            // revalidée dès que le panier bouge.
            this.remise = 0;
            this.libelleRemise = '';

            try {
                localStorage.setItem(cle, JSON.stringify(this.articles));
            } catch (e) {
                // Stockage plein ou refusé : le panier reste utilisable le temps de la visite.
            }
        },

        /** Mémorise le code promo appliqué (le montant de remise est revalidé par le serveur). */
        appliquerCode(code, remise = 0, libelle = '') {
            this.codePromo = code || '';
            this.remise = Number(remise) || 0;
            this.libelleRemise = libelle || '';

            try {
                if (this.codePromo) localStorage.setItem(cleCode, this.codePromo);
                else localStorage.removeItem(cleCode);
            } catch (e) { /* stockage indisponible */ }
        },

        retirerCode() {
            this.appliquerCode('', 0, '');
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
            this.retirerCode();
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

        /** Remise réellement applicable (jamais plus que le sous-total). */
        get remiseAppliquee() {
            return Math.min(this.remise, this.sousTotal);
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
            return Math.max(0, this.sousTotal - this.remiseAppliquee)
                + (this.aZonesLivraison ? 0 : this.fraisEffectif);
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
    Alpine.store('favoris').charger();

    return store;
}
