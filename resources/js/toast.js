/**
 * Toasts — messages de retour flottants (succès / erreur).
 *
 * Partagés par le tableau de bord (`window.maelyaAjax.toast`) et la boutique
 * publique (`window.boutiqueToast`) : un seul rendu, une seule animation.
 *
 * Un message affiché en haut de page passe inaperçu quand l'action se fait en
 * bas d'une longue liste ou dans une modale : le retour de l'action s'affiche
 * donc dans un empilement fixe, toujours visible, centré en bas de l'écran.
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
