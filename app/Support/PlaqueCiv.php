<?php

namespace App\Support;

/**
 * Immatriculations ivoiriennes.
 *
 * Le stockage est toujours normalisé (majuscules, sans séparateur) pour que la
 * recherche et l'unicité fonctionnent ; l'affichage et la saisie utilisent une
 * forme lisible avec tirets.
 *
 * Les formats repris sont indicatifs (cf. nomenclature ivoirienne) : on ne
 * bloque jamais une saisie, on la met simplement en forme quand elle est
 * reconnue.
 */
final class PlaqueCiv
{
    /** Garde les lettres et les chiffres, en majuscules. */
    public static function normaliser(?string $valeur): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $valeur)) ?? '';
    }

    /**
     * Forme lisible : AB-123-CD, 4550-EG-01, D-10-700, 135-CMD-01, BAD-0000…
     * Une plaque non reconnue est renvoyée telle quelle (normalisée).
     */
    public static function formater(?string $valeur): string
    {
        $plaque = self::normaliser($valeur);

        if ($plaque === '') {
            return '';
        }

        $regles = [
            // Civile, nouveau format (depuis 2023) : AA-123-AA (+ zone)
            '/^([A-Z]{2})(\d{3})([A-Z]{2})(\d{2})?$/' => fn ($m) => $m[1].'-'.$m[2].'-'.$m[3].(isset($m[4]) && $m[4] !== '' ? '-'.$m[4] : ''),
            // Civile, ancien format : 1234-AA-01
            '/^(\d{4})([A-Z]{2})(\d{2})$/' => fn ($m) => $m[1].'-'.$m[2].'-'.$m[3],
            // Gouvernementale : D-XX-XXX ou D-XX-XXXX
            '/^(D)(\d{2})(\d{3,4})$/' => fn ($m) => $m[1].'-'.$m[2].'-'.$m[3],
            // Diplomatique / consulaire / coopération / étudiants
            '/^(\d{3})(CMD|CD|MD|CC|TTE|TTA|TT)(\d{2,3})$/' => fn ($m) => $m[1].'-'.$m[2].'-'.$m[3],
            // Temporaire IT : 123-IT-01
            '/^(\d{3})(IT)(\d{2})$/' => fn ($m) => $m[1].'-'.$m[2].'-'.$m[3],
            // Série provisoire / vente : W-1234, WW-1234
            '/^(WW|W)(\d+)$/' => fn ($m) => $m[1].'-'.$m[2],
            // Institution internationale : BAD-0000
            '/^([A-Z]{2,4})(\d{3,5})$/' => fn ($m) => $m[1].'-'.$m[2],
        ];

        foreach ($regles as $motif => $rendu) {
            if (preg_match($motif, $plaque, $matches) === 1) {
                return $rendu($matches);
            }
        }

        return $plaque;
    }
}
