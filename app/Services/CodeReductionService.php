<?php

namespace App\Services;

use App\Models\Avoir;
use App\Models\CodeReduction;
use App\Models\CodeReductionUtilisation;

/**
 * Résolution et traçabilité d'un code de réduction (ou d'un avoir) saisi par
 * un opérateur.
 *
 * La caisse gère déjà ses codes dans son propre flux ; les modules métier
 * (pressing, restaurant) ont besoin de la même logique sans dépendre de la
 * feature de plan `caisse_code_promo`. Le code doit donc être vérifié et
 * consommé de la même façon partout : une seule règle, un seul historique.
 */
class CodeReductionService
{
    /**
     * Retrouve un code utilisable pour un montant brut.
     *
     * @throws \InvalidArgumentException code inconnu, expiré, épuisé, réservé
     *                                   à un autre client, ou minimum non atteint
     */
    public function resoudre(string $code, int $brut, ?string $clientId, string $institutId): CodeReduction
    {
        $code = strtoupper(trim($code));

        if ($code === '') {
            throw new \InvalidArgumentException('Saisissez un code de réduction.');
        }

        $reduction = CodeReduction::query()
            ->where('institut_id', $institutId)
            ->where('code', $code)
            ->first();

        if (! $reduction) {
            throw new \InvalidArgumentException('Code de réduction inconnu.');
        }

        $erreur = $reduction->validerPourTotal($brut, $clientId);

        if ($erreur) {
            throw new \InvalidArgumentException($erreur);
        }

        return $reduction;
    }

    /**
     * Consomme le code : compteur, historique et avoir lié.
     *
     * @param  array<string, mixed>  $attributs  colonnes de rattachement
     *                                           (`vente_id`, `pressing_depot_id`,
     *                                           `restaurant_commande_id`…)
     */
    public function enregistrerUtilisation(CodeReduction $code, array $attributs, int $remise): CodeReductionUtilisation
    {
        $utilisation = CodeReductionUtilisation::create(array_merge([
            'code_reduction_id' => $code->id,
            'institut_id' => $code->institut_id,
            'code' => $code->code,
            'montant_remise' => $remise,
        ], $attributs));

        $code->increment('nb_utilisations');

        // Un avoir passe de « émis » à « utilisé » dès qu'il sert de remise.
        Avoir::query()
            ->where('code_reduction_id', $code->id)
            ->where('statut', 'emis')
            ->update(['statut' => 'utilise']);

        return $utilisation;
    }

    /**
     * Rend le code disponible quand l'opération qui l'utilisait est annulée :
     * le compteur redescend, l'historique est retiré et l'avoir redevient
     * utilisable.
     *
     * @param  string  $colonne  colonne de rattachement (`pressing_depot_id`, `restaurant_commande_id`…)
     * @param  string  $id  identifiant de l'opération annulée
     */
    public function liberer(string $colonne, string $id): void
    {
        $utilisations = CodeReductionUtilisation::query()
            ->where($colonne, $id)
            ->get();

        if ($utilisations->isEmpty()) {
            return;
        }

        $parCode = $utilisations->countBy('code_reduction_id');

        foreach ($utilisations as $utilisation) {
            $utilisation->delete();
        }

        foreach ($parCode as $codeId => $nombre) {
            $code = CodeReduction::query()->find($codeId);

            if (! $code) {
                continue;
            }

            $code->update(['nb_utilisations' => max(0, (int) $code->nb_utilisations - $nombre)]);

            $encoreUtilise = CodeReductionUtilisation::query()
                ->where('code_reduction_id', $code->id)
                ->exists();

            if (! $encoreUtilise) {
                Avoir::query()
                    ->where('code_reduction_id', $code->id)
                    ->where('statut', 'utilise')
                    ->update(['statut' => 'emis']);
            }
        }
    }
}
