<?php

namespace App\Support;

use App\Models\PressingCategorieTarif;
use App\Models\Prestation;
use App\Scopes\InstitutScope;

/**
 * Calcul du prix d'une ligne de dépôt pressing.
 *
 * Le prix se compose à partir des services cochés : pour chaque service, le
 * prix de la grille du tarif s'il existe, sinon le prix par défaut de la
 * catégorie de prestation. À défaut de service valorisé, le prix de base du
 * tarif s'applique.
 */
final class TarificationPressing
{
    /**
     * @param  array<string, mixed>  $options  code du service => coché ou non
     */
    public static function prixUnitaire(?string $prestationId, array $options, ?string $institutId): int
    {
        $codes = array_keys(array_filter($options, fn ($valeur) => (bool) $valeur));

        $prestation = $prestationId
            ? Prestation::query()->with('pressingPrix')->find($prestationId)
            : null;

        if ($codes === [] || ! $institutId) {
            return (int) ($prestation->prix ?? 0);
        }

        $categories = PressingCategorieTarif::withoutGlobalScope(InstitutScope::class)
            ->where('institut_id', $institutId)
            ->whereIn('code', $codes)
            ->get(['id', 'prix']);

        $grille = $prestation
            ? $prestation->pressingPrix->pluck('prix', 'categorie_tarif_id')->all()
            : [];

        $total = 0;
        $valorise = false;

        foreach ($categories as $categorie) {
            if (array_key_exists($categorie->id, $grille)) {
                // Un tarif peut volontairement offrir un service : 0 explicite.
                $total += (int) $grille[$categorie->id];
                $valorise = true;

                continue;
            }

            if ((int) $categorie->prix > 0) {
                $total += (int) $categorie->prix;
                $valorise = true;
            }
        }

        return $valorise ? $total : (int) ($prestation->prix ?? 0);
    }
}
