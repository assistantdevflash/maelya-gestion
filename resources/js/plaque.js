// Masque de saisie pour les immatriculations ivoiriennes.
// La logique doit rester alignée avec app/Support/PlaqueCiv.php.
// Les formats sont indicatifs : une plaque non reconnue n'est jamais bloquée.

const REGLES = [
    // Civile, nouveau format (2023) : AA-123-AA (+ code de zone)
    { regex: /^([A-Z]{2})(\d{3})([A-Z]{2})(\d{2})?$/, rendu: (m) => `${m[1]}-${m[2]}-${m[3]}${m[4] ? '-' + m[4] : ''}` },
    // Civile, ancien format : 1234-AA-01
    { regex: /^(\d{4})([A-Z]{2})(\d{2})$/, rendu: (m) => `${m[1]}-${m[2]}-${m[3]}` },
    // Gouvernementale : D-XX-XXX(X)
    { regex: /^(D)(\d{2})(\d{3,4})$/, rendu: (m) => `${m[1]}-${m[2]}-${m[3]}` },
    // Diplomatique / consulaire / coopération / étudiants
    { regex: /^(\d{3})(CMD|CD|MD|CC|TTE|TTA|TT)(\d{2,3})$/, rendu: (m) => `${m[1]}-${m[2]}-${m[3]}` },
    // Temporaire IT
    { regex: /^(\d{3})(IT)(\d{2})$/, rendu: (m) => `${m[1]}-${m[2]}-${m[3]}` },
    // Série provisoire / vente
    { regex: /^(WW|W)(\d+)$/, rendu: (m) => `${m[1]}-${m[2]}` },
    // Institution internationale
    { regex: /^([A-Z]{2,4})(\d{3,5})$/, rendu: (m) => `${m[1]}-${m[2]}` },
];

export function normaliserPlaque(valeur) {
    return (valeur || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}

export function formaterPlaque(valeur) {
    const plaque = normaliserPlaque(valeur);

    if (!plaque) return '';

    for (const regle of REGLES) {
        const m = plaque.match(regle.regex);
        if (m) return regle.rendu(m);
    }

    return plaque;
}

/**
 * Applique le masque à un champ : majuscules, caractères autorisés, tirets
 * automatiques. Le curseur est maintenu après le même nombre de caractères
 * significatifs pour ne pas gêner une correction au milieu.
 */
export function masquerPlaque(input) {
    if (!input || input.dataset.plaquePrete === '1') return;
    input.dataset.plaquePrete = '1';

    let enCours = false;

    input.addEventListener('input', () => {
        if (enCours) return;

        const valeur = input.value;
        const position = input.selectionStart ?? valeur.length;
        const avant = normaliserPlaque(valeur.slice(0, position)).length;
        const formate = formaterPlaque(valeur);

        if (formate === valeur) return;

        enCours = true;
        input.value = formate;

        // Replace le curseur après le Nième caractère significatif.
        let index = 0;
        let compte = 0;
        while (index < formate.length && compte < avant) {
            if (/[A-Z0-9]/.test(formate[index])) compte++;
            index++;
        }
        try {
            input.setSelectionRange(index, index);
        } catch (e) { /* champ non texte */ }

        // Propage la valeur formatée (Alpine x-model, autres écouteurs).
        input.dispatchEvent(new Event('input', { bubbles: true }));
        enCours = false;
    });

    input.addEventListener('blur', () => {
        const formate = formaterPlaque(input.value);
        if (formate !== input.value) {
            input.value = formate;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });
}

export function initialiserMasquePlaques(racine = document) {
    racine.querySelectorAll('[data-plaque]').forEach(masquerPlaque);
}

document.addEventListener('DOMContentLoaded', () => initialiserMasquePlaques());
