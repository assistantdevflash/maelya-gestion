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
 * @param {{body?: FormData|null, method?: string}} options
 * @returns {Promise<{ok: boolean, status: number, data: object, message: string}>}
 */
export async function envoyer(url, { body = null, method = 'POST' } = {}) {
    let reponse;

    try {
        reponse = await fetch(urlAvecFiltres(url), {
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
 * Toasts — messages de retour flottants (succès / erreur).
 *
 * Un message affiché en haut de page passe inaperçu quand l'action se fait en
 * bas d'une longue liste ou dans une modale : le retour de l'action s'affiche
 * donc dans un empilement fixe, toujours visible, en bas à droite de l'écran.
 */
const DUREE_TOAST = 5000;
const DUREE_TOAST_ERREUR = 8000;
const TOASTS_MAX = 4;

const ICONE_SUCCES = '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>';
const ICONE_ERREUR = '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
const ICONE_FERMER = '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"/></svg>';

let conteneurToasts = null;

/** Conteneur unique des toasts, créé à la demande et rattaché au <body>. */
function conteneurToast() {
    if (conteneurToasts && conteneurToasts.isConnected) return conteneurToasts;

    conteneurToasts = document.createElement('div');
    conteneurToasts.className = 'maelya-toasts';
    conteneurToasts.setAttribute('aria-live', 'polite');
    conteneurToasts.setAttribute('aria-atomic', 'false');
    document.body.appendChild(conteneurToasts);

    return conteneurToasts;
}

/**
 * Affiche un toast de retour d'action, où que l'action ait été déclenchée.
 *
 * - succès : disparaît après 5 s ; erreur : reste 8 s (et se ferme au clic) ;
 * - le minuteur est suspendu tant que le pointeur ou le focus est sur le toast,
 *   pour laisser le temps de lire ;
 * - un même message déjà affiché est remplacé au lieu d'être empilé.
 *
 * @param {string} texte
 * @param {'success'|'error'} type
 */
export function toast(texte, type = 'success') {
    if (! texte || typeof texte !== 'string') return;

    const erreur = type === 'error';
    const conteneur = conteneurToast();

    // Double envoi (double clic, deux étapes rapprochées) : on remplace le
    // toast identique au lieu d'en empiler un second.
    Array.from(conteneur.children)
        .filter((t) => t.dataset.type === type && t.dataset.message === texte)
        .forEach((t) => t.remove());

    while (conteneur.children.length >= TOASTS_MAX) {
        conteneur.firstElementChild.remove();
    }

    const element = document.createElement('div');
    element.className = `maelya-toast ${erreur ? 'maelya-toast-erreur' : 'maelya-toast-succes'}`;
    element.dataset.type = type;
    element.dataset.message = texte;
    element.setAttribute('role', erreur ? 'alert' : 'status');

    const icone = document.createElement('span');
    icone.className = 'maelya-toast-icone';
    icone.setAttribute('aria-hidden', 'true');
    icone.innerHTML = erreur ? ICONE_ERREUR : ICONE_SUCCES;

    const texteElement = document.createElement('span');
    texteElement.className = 'maelya-toast-texte';
    texteElement.textContent = texte;

    const fermer = document.createElement('button');
    fermer.type = 'button';
    fermer.className = 'maelya-toast-fermer';
    fermer.setAttribute('aria-label', 'Fermer le message');
    fermer.innerHTML = ICONE_FERMER;

    element.append(icone, texteElement, fermer);
    conteneur.appendChild(element);

    let restant = erreur ? DUREE_TOAST_ERREUR : DUREE_TOAST;
    let depart = Date.now();
    let minuteur = null;

    const retirer = () => {
        if (element.dataset.sortie) return;
        element.dataset.sortie = '1';
        clearTimeout(minuteur);
        element.classList.add('maelya-toast-sortie');
        setTimeout(() => element.remove(), 220);
    };

    const reprendre = () => {
        depart = Date.now();
        minuteur = setTimeout(retirer, restant);
    };

    const suspendre = () => {
        clearTimeout(minuteur);
        restant = Math.max(0, restant - (Date.now() - depart));
    };

    fermer.addEventListener('click', retirer);
    element.addEventListener('mouseenter', suspendre);
    element.addEventListener('mouseleave', reprendre);
    element.addEventListener('focusin', suspendre);
    element.addEventListener('focusout', reprendre);

    reprendre();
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
            if (bouton) bouton.disabled = true;

            let url = form.getAttribute('action');

            // Actions partagées avec une autre page : `?fragment=…` demande le
            // fragment de cette page-ci au serveur.
            if (form.dataset.fragment) {
                const cible = new URL(url, window.location.origin);
                cible.searchParams.set('fragment', form.dataset.fragment);
                url = cible.href;
            }

            const resultat = await window.maelyaAjax.envoyer(url, { body: donnees });

            if (bouton) bouton.disabled = false;
            this.enCours = false;

            if (! resultat.ok) {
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
            window.maelyaAjax.toast(texte, type);
        },
    };
}
