<?php

namespace App\Support;

/**
 * Pays d'Afrique de l'Ouest proposés à l'inscription, dans l'ordre
 * alphabétique, avec leur indicatif téléphonique international.
 *
 * « Autre » n'a pas d'indicatif : le numéro doit alors être saisi au format
 * international (+...).
 */
final class PaysAfriqueOuest
{
    public const PAYS_DEFAUT = "Côte d'Ivoire";

    /** Nom du pays (tel que stocké dans `instituts.pays`) => indicatif. */
    public const PAYS = [
        'Bénin' => '+229',
        'Burkina Faso' => '+226',
        'Cap-Vert' => '+238',
        "Côte d'Ivoire" => '+225',
        'Gambie' => '+220',
        'Ghana' => '+233',
        'Guinée' => '+224',
        'Guinée-Bissau' => '+245',
        'Liberia' => '+231',
        'Mali' => '+223',
        'Niger' => '+227',
        'Nigeria' => '+234',
        'Sénégal' => '+221',
        'Sierra Leone' => '+232',
        'Togo' => '+228',
        'Autre' => '',
    ];

    /**
     * Code ISO 3166-1 alpha-2 => nom du pays tel que stocké dans `instituts.pays`.
     */
    public const CODES_ISO = [
        'BJ' => 'Bénin',
        'BF' => 'Burkina Faso',
        'CV' => 'Cap-Vert',
        'CI' => "Côte d'Ivoire",
        'GM' => 'Gambie',
        'GH' => 'Ghana',
        'GN' => 'Guinée',
        'GW' => 'Guinée-Bissau',
        'LR' => 'Liberia',
        'ML' => 'Mali',
        'NE' => 'Niger',
        'NG' => 'Nigeria',
        'SN' => 'Sénégal',
        'SL' => 'Sierra Leone',
        'TG' => 'Togo',
    ];

    /** @return list<string> */
    public static function noms(): array
    {
        return array_keys(self::PAYS);
    }

    /**
     * Traduit un code ISO 3166-1 alpha-2 en nom de pays de la liste.
     * Un pays hors Afrique de l'Ouest valide renvoie « Autre » ;
     * un code absent ou invalide renvoie null (aucune détection).
     */
    public static function paysDepuisCodeIso(?string $codeIso): ?string
    {
        $code = strtoupper(trim((string) $codeIso));

        if (! preg_match('/^[A-Z]{2}$/', $code)) {
            return null;
        }

        return self::CODES_ISO[$code] ?? 'Autre';
    }

    public static function indicatif(?string $pays): string
    {
        return self::PAYS[$pays] ?? '';
    }

    /**
     * Normalise un numéro saisi sans indicatif en lui préfixant l'indicatif
     * du pays. Un numéro déjà international (+... ou 00...) est conservé
     * (converti en +...).
     */
    public static function normaliserTelephone(?string $telephone, ?string $pays): string
    {
        $telephone = trim(preg_replace('/\s+/u', ' ', (string) $telephone) ?? '');

        if ($telephone === '') {
            return '';
        }

        if (str_starts_with($telephone, '+')) {
            return $telephone;
        }

        if (str_starts_with($telephone, '00')) {
            return '+'.substr($telephone, 2);
        }

        $indicatif = self::indicatif($pays);

        return $indicatif !== '' ? $indicatif.' '.$telephone : $telephone;
    }
}
