// ⚠️ Ne JAMAIS importer Quill ici : il est chargé à la demande via
// `resources/js/quill-editor.js` (voir produits/form.blade.php).
import caisseApp, { selecteurClient } from './caisse';
import { toasts, ficheProspect, ligneRelance } from './commercial';
import { formaterPlaque, masquerPlaque, initialiserMasquePlaques } from './plaque';
import * as ajaxCrud from './ajax-crud';

// Expose les composants Alpine de la caisse
window.caisseApp = caisseApp;
window.selecteurClient = selecteurClient;

// Composants Alpine de l'espace commercial (prospection / relances)
window.toasts = toasts;
window.ficheProspect = ficheProspect;
window.ligneRelance = ligneRelance;

// Masque des plaques d'immatriculation (module lavage auto).
window.formaterPlaque = formaterPlaque;
window.masquerPlaque = masquerPlaque;

// Formulaires AJAX — motif « fragment serveur » (voir resources/js/ajax-crud.js)
window.maelyaAjax = ajaxCrud;

// Les formulaires injectés après le chargement (modales, Alpine) sont pris en
// charge via `window.masquerPlaque`.
document.addEventListener('DOMContentLoaded', () => initialiserMasquePlaques());

// ═══════════════════════════════════════════════════════════════
//  GLOBAL FORM LOADING — disable bouton + spinner au submit
// ═══════════════════════════════════════════════════════════════
const handleFormSubmit = (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;

    // Formulaire géré en JavaScript (fetch + @submit.prevent) : aucune
    // navigation ne suivra, donc la barre de progression resterait bloquée et
    // les boutons désactivés pour toujours. On ne touche à rien.
    if (form.hasAttribute('data-ajax')) return;

    // Un gestionnaire (Alpine) a annulé l'envoi — validation côté navigateur,
    // par exemple une table oubliée. Sans cette garde, le bouton restait
    // désactivé et la barre de progression tournait dans le vide : l'écran
    // semblait charger indéfiniment alors que rien n'était envoyé.
    if (e.defaultPrevented) return;

    // Ignorer si déjà en cours de soumission (double-click protection)
    if (form.classList.contains('is-submitting')) {
        e.preventDefault();
        return;
    }

    form.classList.add('is-submitting');

    // Trouver tous les boutons submit du formulaire
    const buttons = form.querySelectorAll('button[type="submit"], button:not([type])');
    buttons.forEach(btn => {
        btn.disabled = true;
        // Sauvegarder le contenu original
        btn.dataset.originalHtml = btn.innerHTML;
        // Injecter le spinner en préservant le texte
        const spinnerHtml = '<span class="spinner spinner-sm" aria-hidden="true"></span>';
        const textContent = btn.textContent.trim();
        if (textContent) {
            btn.innerHTML = spinnerHtml + ' ' + textContent;
        } else {
            // Bouton icône seul (ex: logout)
            btn.innerHTML = spinnerHtml;
        }
    });

    // Afficher la barre de progression
    showProgressBar();
};

// Attacher l'événement
document.addEventListener('submit', handleFormSubmit);

// ═══════════════════════════════════════════════════════════════
//  BARRE DE PROGRESSION — navigation & soumission
// ═══════════════════════════════════════════════════════════════
let progressBar = null;
let progressTimer = null;

function showProgressBar() {
    if (progressBar) return;
    progressBar = document.createElement('div');
    progressBar.className = 'page-progress-bar';
    document.body.appendChild(progressBar);
    // Animer la barre
    let width = 15;
    progressTimer = setInterval(() => {
        if (width < 90) {
            width += Math.random() * 10;
            progressBar.style.width = Math.min(width, 90) + '%';
        }
    }, 300);
}

function hideProgressBar() {
    if (progressTimer) clearInterval(progressTimer);
    if (progressBar) {
        progressBar.style.width = '100%';
        setTimeout(() => {
            if (progressBar) {
                progressBar.remove();
                progressBar = null;
            }
        }, 200);
    }
}

// Afficher la barre au clic sur un lien interne
document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href]');
    if (!link) return;
    const href = link.getAttribute('href');
    if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank' || link.hasAttribute('download')) return;
    // Lien interne seulement
    try {
        const url = new URL(href, window.location.origin);
        if (url.origin === window.location.origin) {
            showProgressBar();
        }
    } catch(e) { /* URL invalide, ignorer */ }
});

// Filet de sécurité : aucune barre ne doit survivre au chargement complet.
window.addEventListener('load', hideProgressBar);

// Restaurer les boutons en cas de navigation arrière (bfcache)
window.addEventListener('pageshow', (e) => {
    hideProgressBar();
    if (e.persisted) {
        document.querySelectorAll('form.is-submitting').forEach(form => {
            form.classList.remove('is-submitting');
            form.querySelectorAll('button[disabled]').forEach(btn => {
                if (btn.dataset.originalHtml) {
                    btn.innerHTML = btn.dataset.originalHtml;
                    delete btn.dataset.originalHtml;
                }
                btn.disabled = false;
            });
        });
    }
});
