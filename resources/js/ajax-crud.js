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
 * Affiche un message d'action au-dessus de la zone (succès ou erreur).
 *
 * @param {HTMLElement|null} conteneur
 * @param {string} texte
 * @param {'success'|'error'} type
 */
export function message(conteneur, texte, type = 'success') {
    if (! conteneur || ! texte) return;

    clearTimeout(conteneur._minuteur);
    conteneur.innerHTML = '';

    const alerte = document.createElement('div');
    alerte.className = (type === 'error' ? 'alert-error' : 'alert-success') + ' animate-slide-down';
    alerte.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const texteElement = document.createElement('span');
    texteElement.className = 'flex-1';
    texteElement.textContent = texte;

    const fermer = document.createElement('button');
    fermer.type = 'button';
    fermer.className = 'flex-shrink-0 opacity-70 transition-opacity hover:opacity-100';
    fermer.setAttribute('aria-label', 'Fermer le message');
    fermer.textContent = '✕';
    fermer.addEventListener('click', () => {
        conteneur.classList.add('hidden');
        conteneur.innerHTML = '';
    });

    alerte.append(texteElement, fermer);
    conteneur.appendChild(alerte);
    conteneur.classList.remove('hidden');

    if (type !== 'error') {
        conteneur._minuteur = setTimeout(() => {
            conteneur.classList.add('hidden');
            conteneur.innerHTML = '';
        }, 5000);
    }
}
