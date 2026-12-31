<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Contrôle de contenu des noms d'établissement (« Test », « azerty »,
 * « aaaa », « Lavage auto »…).
 *
 * La validation de l'inscription n'imposait qu'une longueur (2 à 100
 * caractères) : n'importe quelle suite passait, et la liste des établissements
 * se retrouvait polluée de comptes de test. On applique ici des règles
 * objectives (pas une liste de gros mots — ça, c'est de la modération) pour
 * refuser ce qui ne peut pas être un vrai nom :
 *   - caractères autorisés (lettres, chiffres, ponctuation simple) ;
 *   - au moins 3 lettres et une voyelle ;
 *   - pas de texte répété ni de suite clavier ;
 *   - pas un mot de remplissage seul (« Test 1 », « Mon Institut ») ;
 *   - pas le libellé du type d'activité seul (« Lavage auto »).
 *
 * Un nom refusé à tort reste corrigeable par le super admin (renommage).
 */
class NomEtablissement
{
    public const MESSAGE_REMPLISSAGE = 'Ce nom semble être un nom de test. Indiquez le nom réel de votre établissement (ex. « Salon Beauté Awa »).';

    /** Mots qui, à eux seuls, ne constituent jamais un nom d'établissement. */
    public const MOTS_REMPLISSAGE = [
        // Essais / formulaires
        'test', 'tests', 'testing', 'tester', 'demo', 'demos', 'essai', 'essaie', 'exemple', 'exemples',
        'sample', 'echantillon', 'temp', 'temporaire', 'tmp', 'trial', 'sandbox', 'debug', 'dvlpt',
        'gratuit', 'gratuite', 'free',
        'recette', 'qa', 'toto', 'titi', 'tata', 'foo', 'foobar', 'baz', 'qux', 'lorem', 'ipsum',
        'blabla', 'bla', 'blah', 'truc', 'machin', 'bidule', 'chose',
        // Clavier / frappe
        'azerty', 'qwerty', 'qsdf', 'wxcv', 'asdf', 'zxcv', 'sdfg', 'dfgh', 'hjklm', 'poiuy',
        'abc', 'abcdef', 'xyz', 'xxx', 'zzz', 'aaa', 'iii',
        // Comptes techniques
        'admin', 'administrateur', 'superadmin', 'root', 'user', 'utilisateur',
        // Génériques (le type d'activité porte déjà l'information)
        'etablissement', 'institut', 'salon', 'boutique', 'magasin', 'entreprise', 'societe',
        'commerce', 'activite', 'siteweb', 'site',
    ];

    /** Mots-outils tolérés autour d'un mot de remplissage (« Mon Institut », « Le Salon »). */
    public const MOTS_OUTILS = [
        'le', 'la', 'les', 'l', 'un', 'une', 'des', 'de', 'du', 'd', 'mon', 'ma', 'mes', 'notre', 'nos',
        'chez', 'et', 'en', 'au', 'aux', 'a',
    ];

    /** Suites de touches consécutives d'un clavier AZERTY / QWERTY. */
    public const SUITES_CLAVIER = [
        'azerty', 'qwerty', 'azert', 'qwert', 'qsdfg', 'wxcvb', 'asdfg', 'zxcvb',
        'sdfgh', 'dfghj', 'fghjk', 'ghjkl', 'hjklm', 'tyuiop', 'uiop',
    ];

    /**
     * Forme comparable d'un nom : sans accent, minuscule, ponctuation ramenée
     * à des espaces (« Tèst ! » et « test » donnent la même chose).
     */
    public static function normaliser(string $nom): string
    {
        $minuscule = mb_strtolower(Str::ascii($nom));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $minuscule));
    }

    /** Lettres seules (sans chiffres ni ponctuation). */
    public static function lettres(string $nom): string
    {
        return (string) preg_replace('/[^a-z]/', '', self::normaliser($nom));
    }

    /**
     * Motif du refus, ou null si le nom est acceptable.
     *
     * @param  string|null  $libelleType  libellé du type d'activité choisi
     */
    public static function raisonRejet(string $nom, ?string $libelleType = null): ?string
    {
        $nom = trim($nom);

        if ($nom === '') {
            return "Le nom de l'établissement est requis.";
        }

        if (preg_match('#https?://|www\.|@#i', $nom)) {
            return "Le nom de l'établissement ne peut pas être une adresse web ou un e-mail.";
        }

        if (! preg_match("/^[\p{L}\p{M}\p{N} '’&.,-]+$/u", $nom)) {
            return "Le nom de l'établissement ne peut contenir que des lettres, des chiffres et une ponctuation simple.";
        }

        $lettres = self::lettres($nom);

        if (mb_strlen($lettres) < 3) {
            return "Le nom de l'établissement doit contenir au moins 3 lettres.";
        }

        if (! preg_match('/[aeiouy]/', $lettres)) {
            return "Ce nom ne ressemble pas à un nom d'établissement. Vérifiez l'orthographe.";
        }

        // « aaaaaa », « testtest », « abcabc »
        if (preg_match('/(.)\1{3,}/', $lettres) || preg_match('/^(.{3,})\1+$/', $lettres)) {
            return 'Ce nom semble être du texte répété. Indiquez le nom réel de votre établissement.';
        }

        $mots = explode(' ', self::normaliser($nom));

        foreach ($mots as $mot) {
            foreach (self::SUITES_CLAVIER as $suite) {
                if (str_contains($mot, $suite)) {
                    return self::MESSAGE_REMPLISSAGE;
                }
            }
        }

        $significatifs = array_values(array_filter(
            $mots,
            fn (string $mot) => $mot !== ''
                && ! in_array($mot, self::MOTS_OUTILS, true)
                && ! ctype_digit($mot)
        ));

        if ($significatifs !== []) {
            $tousRemplissage = true;

            foreach ($significatifs as $mot) {
                if (! in_array($mot, self::MOTS_REMPLISSAGE, true)) {
                    $tousRemplissage = false;
                    break;
                }
            }

            if ($tousRemplissage) {
                return self::MESSAGE_REMPLISSAGE;
            }
        }

        if ($libelleType !== null && $libelleType !== ''
            && self::normaliser($nom) === self::normaliser($libelleType)) {
            return "Ce nom est identique au type d'activité. Précisez le nom de votre établissement (ex. « Salon Beauté Awa »).";
        }

        return null;
    }

    public static function estValide(string $nom, ?string $libelleType = null): bool
    {
        return self::raisonRejet($nom, $libelleType) === null;
    }
}
