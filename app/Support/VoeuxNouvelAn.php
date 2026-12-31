<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Fenêtre d'affichage des vœux de nouvel an dans le tableau de bord.
 *
 * Le message apparaît à tous les utilisateurs des établissements du 1er au
 * 7 janvier (inclus), une seule fois par appareil (le refus est mémorisé
 * dans le navigateur).
 */
class VoeuxNouvelAn
{
    public const ANNEE = 2027;

    public const DEBUT = '2027-01-01 00:00:00';

    public const FIN = '2027-01-08 00:00:00';

    public static function debut(): Carbon
    {
        return Carbon::parse(self::DEBUT);
    }

    public static function fin(): Carbon
    {
        return Carbon::parse(self::FIN);
    }

    /** La période des vœux est-elle en cours ? */
    public static function estActif(?Carbon $instant = null): bool
    {
        $instant ??= now();

        return $instant->greaterThanOrEqualTo(self::debut()) && $instant->lessThan(self::fin());
    }
}
