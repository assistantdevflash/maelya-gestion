/**
 * Formulaires AJAX du tableau de bord — motif « fragment serveur ».
 *
 * Un formulaire marqué `data-ajax` est envoyé en `fetch` (même route, même
 * validation, mêmes messages `lang/fr/validation.php`). En cas de succès le
 * serveur renvoie du JSON :
 *
 *   { ok: true, message: "…", html: "…", … }
 *
 * `html` est le fragment re-rendu par Blade (les mêmes vues que le rendu
 * initial) : la page remplace une zone par ce fragment, sans rechargement et
 * sans réécrire le rendu en JavaScript.
 *
 * En cas d'échec, `message` est lisible tel quel ; en 422, `errors` donne les
 * messages champ par champ.
 */

import { toast } from './toast.js';

export { toast };

/** Ajoute les filtres de la page courante (search, categorie_id…) à une URL de mutation. */
export function urlAvecFiltres(url) {
    try {
        const cible = new URL(url, window.location.origin);
        const filtres = new URLSearchParams(window.location.search);

        filtres.forEach((valeur, cle) => {
            if (!cible.searchParams.has(cle)) {
                cible.searchParams.set(cle, valeur);
            }
        });

        return cible.pathname + cible.search + cible.hash;
    } catch (e) {
        return url;
    }
}

function enTetes() {
    return {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
    };
}

function messageEchec(reponse, data) {
    if (data && typeof data.message === 'string' && data.message !== '') {
        return data.message;
    }

    switch (reponse.status) {
        case 401:
        case 419:
            return 'Votre session a expiré. Rechargez la page pour vous reconnecter.';
        case 403:
            return 'Action non autorisée.';
        case 404:
            return 'Élément introuvable : il a peut-être déjà été supprimé.';
        case 429:
            return 'Trop de tentatives. Patientez quelques instants puis réessayez.';
        default:
            return reponse.status >= 500
                ? 'Erreur serveur. Réessayez dans un instant.'
                : 'Action impossible.';
    }
}

/**
 * Envoie une requête AJAX et normalise la réponse.
 *
 * @param {string} url
 * @param {{body?: FormData|null, method?: string, fusionner?: boolean}} options
 *        `fusionner: false` : n'ajoute pas les paramètres de la page courante à
 *        l'URL (indispensable pour un filtre GET, qui remplace les filtres).
 * @returns {Promise<{ok: boolean, status: number, data: object, message: string}>}
 */
export async function envoyer(url, { body = null, method = 'POST', fusionner = true } = {}) {
    let reponse;

    try {
        reponse = await fetch(fusionner ? urlAvecFiltres(url) : url, {
            method,
            body,
            headers: enTetes(),
            credentials: 'same-origin',
        });
    } catch (e) {
        return {
            ok: false,
            status: 0,
            data: {},
            message: 'Connexion perdue. Vérifiez votre réseau puis réessayez.',
        };
    }

    const type = reponse.headers.get('content-type') || '';

    // Une redirection non gérée (session expirée → /login) renvoie du HTML en
    // 200 : sans ce garde-fou, elle passerait pour un succès.
    if (! type.includes('application/json')) {
        return {
            ok: false,
            status: reponse.status,
            data: {},
            message: reponse.redirected
                ? 'Votre session a expiré. Rechargez la page pour vous reconnecter.'
                : 'Réponse inattendue du serveur. Rechargez la page puis réessayez.',
        };
    }

    const data = await reponse.json().catch(() => ({}));

    if (! reponse.ok || data.ok === false) {
        return { ok: false, status: reponse.status, data, message: messageEchec(reponse, data) };
    }

    return { ok: true, status: reponse.status, data, message: data.message || '' };
}

/**
 * Met en évidence l'élément qui vient d'être ajouté ou modifié par une mutation.
 *
 * @param {HTMLElement|null} zone   Zone qui vient d'être remplacée par le fragment serveur
 * @param {{type?: string, id?: string, etat?: 'nouvelle'|'modifiee'}|null} cible
 */
export function surligner(zone, cible) {
    if (! zone || ! cible || ! cible.type || ! cible.id) return;

    // Un même élément peut exister dans plusieurs vues (grille + tableau) :
    // on met en évidence chaque occurrence, seule la visible défile.
    const elements = zone.querySelectorAll(`[data-${cible.type}="${cible.id}"]`);

    if (! elements.length) return;

    const classe = cible.etat === 'nouvelle' ? 'maelya-ligne-nouvelle' : 'maelya-ligne-modifiee';

    elements.forEach((element) => {
        element.classList.add(classe);
        element.addEventListener('animationend', () => element.classList.remove(classe), { once: true });
    });

    const visible = Array.from(elements).find((element) => element.offsetParent !== null);

    if (! visible) return;

    // Ligne hors de l'écran (liste longue) : on l'amène au centre pour que
    // l'animation soit vue.
    const rect = visible.getBoundingClientRect();
    if (rect.top < 0 || rect.bottom > window.innerHeight) {
        const doux = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        visible.scrollIntoView({ block: 'center', behavior: doux ? 'smooth' : 'auto' });
    }
}

/**
 * `FormData` d'un formulaire, bouton de soumission inclus.
 *
 * `new FormData(form)` ignore le bouton qui a soumis : un
 * `<button name="action" value="accepter">` disparaissait de la requête.
 * `new FormData(form, submitter)` le prend en compte ; le repli couvre les
 * navigateurs qui ne connaissent pas le second argument.
 */
function donneesFormulaire(form, submitter) {
    if (! submitter) return new FormData(form);

    try {
        return new FormData(form, submitter);
    } catch (e) {
        const donnees = new FormData(form);
        if (submitter.name) donnees.append(submitter.name, submitter.value);
        return donnees;
    }
}

/**
 * Composant Alpine générique d'une page « fragment serveur ».
 *
 *   <div x-data="maelyaAjax.page('[data-credits-zone]')">
 *
 * Il branche, par délégation sur la racine de la page, tous les formulaires
 * `data-ajax` (y compris ceux des modales), envoie leur `FormData` à leur
 * `action`, puis :
 *  - navigue si la réponse porte `redirect` ;
 *  - referme la modale désignée par `data-fermer="#id"` ;
 *  - remplace la zone par `html` et met en évidence `cible` ;
 *  - affiche `message` en toast (ou l'erreur, sans navigation).
 *
 * `options.apres(resultat, composant)` permet une mise à jour complémentaire.
 */
export function page(zoneSelector, options = {}) {
    return {
        enCours: false,
        zone: null,

        init() {
            this.zone = this.$el.querySelector(zoneSelector);

            this.$el.addEventListener('submit', (e) => {
                const form = e.target;

                if (! (form instanceof HTMLFormElement) || ! form.hasAttribute('data-ajax')) return;

                e.preventDefault();
                // Le bouton qui a soumis (`name="action"` des actions groupées)
                // ne fait pas partie de `new FormData(form)` : on le transmet.
                this.envoyer(form, e.submitter || null);
            });
        },

        async envoyer(form, submitter = null) {
            if (this.enCours) return;

            // Actions groupées : rien à envoyer tant qu'aucune ligne n'est cochée.
            if (form.hasAttribute('data-selection-requise') && ! document.querySelector('[data-selection]:checked')) {
                return;
            }

            this.enCours = true;

            // ⚠️ Le corps est construit AVANT de désactiver le bouton : un
            // contrôle désactivé est exclu du FormData, le bouton `name="action"`
            // disparaissait donc des actions groupées.
            const donnees = donneesFormulaire(form, submitter);

            const bouton = form.querySelector('button[type="submit"], button:not([type])');
            if (bouton) {
                bouton.disabled = true;
                // Spinner dans le bouton : l'action est visible même si la
                // réponse arrive en quelques dizaines de millisecondes.
                bouton.classList.add('btn-chargement');
            }

            // La zone remplacée est estompée pendant la requête (les filtres
            // n'affichent plus un écran figé sans indicateur).
            if (this.zone) this.zone.classList.add('maelya-zone-chargement');

            let url = form.getAttribute('action');
            const estFiltre = (form.getAttribute('method') || '').toLowerCase() === 'get';

            let resultat;

            if (estFiltre) {
                // Filtres et recherche : formulaire GET rejoué en AJAX (les
                // valeurs vides sont retirées pour garder une URL propre).
                const params = new URLSearchParams();

                donnees.forEach((valeur, cle) => {
                    if (String(valeur).trim() !== '') params.append(cle, valeur);
                });

                const cible = url + (params.toString() ? '?' + params.toString() : '');

                resultat = await window.maelyaAjax.envoyer(cible, { method: 'GET', fusionner: false });

                if (resultat.ok) {
                    window.history.replaceState(null, '', cible);
                }
            } else {
                // Actions partagées avec une autre page : `?fragment=…` demande
                // le fragment de cette page-ci au serveur.
                if (form.dataset.fragment) {
                    const cible = new URL(url, window.location.origin);
                    cible.searchParams.set('fragment', form.dataset.fragment);
                    url = cible.href;
                }

                resultat = await window.maelyaAjax.envoyer(url, { body: donnees });
            }

            if (bouton) {
                bouton.disabled = false;
                bouton.classList.remove('btn-chargement');
            }
            this.enCours = false;

            if (! resultat.ok) {
                if (this.zone) this.zone.classList.remove('maelya-zone-chargement');

                // Une erreur dans une `<dialog>` modale resterait cachée derrière
                // elle : on la referme pour que le message soit lisible.
                if (form.closest('dialog')?.open) form.closest('dialog').close();
                this.message(resultat.message, 'error');
                return;
            }

            if (resultat.data.redirect) {
                window.location.href = resultat.data.redirect;
                return;
            }

            if (form.dataset.fermer) {
                document.querySelector(form.dataset.fermer)?.classList.add('hidden');
            }

            this.appliquer(resultat);

            if (this.zone) this.zone.classList.remove('maelya-zone-chargement');

            // Les modales de la page (x-show) peuvent se refermer sur ce signal.
            this.$el.dispatchEvent(new CustomEvent('maelya-ajax-succes', { detail: resultat, bubbles: true }));

            if (typeof options.apres === 'function') options.apres(resultat, this);
        },

        appliquer(resultat) {
            const data = resultat.data || {};

            if (data.html && this.zone) {
                this.zone.innerHTML = data.html;
                window.maelyaAjax.surligner(this.zone, data.cible);
            }

            if (resultat.message) this.message(resultat.message);
        },

        message(texte, type = 'success') {
            toast(texte, type);
        },
    };
}
