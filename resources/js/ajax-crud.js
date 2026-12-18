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

/** Durée de l'animation de dépliage/repliage (accord avec `.maelya-retour`). */
const DUREE_RETOUR = 260;

/**
 * Prépare le conteneur animé et renvoie son contenu interne.
 *
 * Le conteneur (`class="maelya-retour"`) est un `grid` dont la ligne passe de
 * `0fr` à `1fr` : replié il ne prend aucune place, déployé il pousse la suite
 * de la page. Un conteneur qui ne porte pas encore la classe est converti à la
 * volée pour que l'appel reste unique.
 */
function conteneurRetour(conteneur) {
    conteneur.classList.add('maelya-retour');
    conteneur.classList.remove('hidden');

    let interieur = conteneur.querySelector(':scope > .maelya-retour-interieur');

    if (! interieur) {
        interieur = document.createElement('div');
        interieur.className = 'maelya-retour-interieur';
        conteneur.appendChild(interieur);
    }

    return interieur;
}

/**
 * Affiche un message d'action au-dessus de la zone (succès ou erreur).
 *
 * L'apparition et la disparition animent la hauteur : les éléments en dessous
 * remontent et redescendent au lieu de sauter.
 *
 * @param {HTMLElement|null} conteneur
 * @param {string} texte
 * @param {'success'|'error'} type
 */
export function message(conteneur, texte, type = 'success') {
    if (! conteneur || ! texte) return;

    clearTimeout(conteneur._minuteur);
    clearTimeout(conteneur._nettoyage);

    const interieur = conteneurRetour(conteneur);
    interieur.innerHTML = '';

    const alerte = document.createElement('div');
    alerte.className = (type === 'error' ? 'alert-error' : 'alert-success') + ' animate-slide-down';
    alerte.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const texteElement = document.createElement('span');
    texteElement.className = 'flex-1';
    texteElement.textContent = texte;

    const boutonFermer = document.createElement('button');
    boutonFermer.type = 'button';
    boutonFermer.className = 'flex-shrink-0 opacity-70 transition-opacity hover:opacity-100';
    boutonFermer.setAttribute('aria-label', 'Fermer le message');
    boutonFermer.textContent = '✕';

    alerte.append(texteElement, boutonFermer);
    interieur.appendChild(alerte);

    const fermer = () => {
        conteneur.classList.remove('ouverte');
        // Le contenu n'est vidé qu'une fois replié (sinon le message
        // disparaîtrait d'un coup au lieu de laisser remonter la page).
        conteneur._nettoyage = setTimeout(() => {
            interieur.innerHTML = '';
        }, DUREE_RETOUR + 40);
    };

    boutonFermer.addEventListener('click', fermer);

    // Reflow : sans lui, un conteneur tout juste replié passerait directement à
    // sa hauteur finale et la transition ne serait pas jouée.
    void conteneur.offsetHeight;
    conteneur.classList.add('ouverte');

    if (type !== 'error') {
        conteneur._minuteur = setTimeout(fermer, 5000);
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
 *   <div x-data="maelyaAjax.page('[data-credits-zone]', '[data-credits-retour]')">
 *
 * Il branche, par délégation sur la racine de la page, tous les formulaires
 * `data-ajax` (y compris ceux des modales), envoie leur `FormData` à leur
 * `action`, puis :
 *  - navigue si la réponse porte `redirect` ;
 *  - referme la modale désignée par `data-fermer="#id"` ;
 *  - remplace la zone par `html` et met en évidence `cible` ;
 *  - affiche `message` dans le bandeau (ou l'erreur, sans navigation).
 *
 * `options.apres(resultat, composant)` permet une mise à jour complémentaire.
 */
export function page(zoneSelector, retourSelector, options = {}) {
    return {
        enCours: false,
        zone: null,
        retour: null,

        init() {
            this.zone = this.$el.querySelector(zoneSelector);
            this.retour = this.$el.querySelector(retourSelector);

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
            window.maelyaAjax.message(this.retour, texte, type);
        },
    };
}
