<?php

namespace App\Services;

use App\Models\CodeReduction;
use App\Models\CodeReductionUtilisation;
use App\Models\Commande;

/**
 * Code promo de la boutique en ligne.
 *
 * Enveloppe `CodeReductionService` (déjà utilisé par la caisse, le pressing et
 * le restaurant) pour le panier web : résolution pour un sous-total, puis
 * consommation rattachée à la commande, libération en cas d'annulation.
 */
class BoutiquePromoService
{
    public function __construct(private CodeReductionService $codes) {}

    /**
     * @throws \InvalidArgumentException message lisible pour le client
     */
    public function resoudre(string $code, int $sousTotal, ?string $clientId, string $institutId): CodeReduction
    {
        return $this->codes->resoudre($code, $sousTotal, $clientId, $institutId);
    }

    /** Consomme le code pour une commande boutique (même transaction que la commande). */
    public function enregistrer(CodeReduction $code, Commande $commande, int $remise): CodeReductionUtilisation
    {
        return $this->codes->enregistrerUtilisation($code, [
            'commande_id' => $commande->id,
            'client_id' => $commande->client_id,
        ], $remise);
    }

    /** Annulation / refus : le code redevient disponible. */
    public function liberer(Commande $commande): void
    {
        $this->codes->liberer('commande_id', $commande->id);
    }

    /**
     * À l'encaissement, l'utilisation est rattachée à la vente créée pour que
     * l'historique de la caisse la retrouve.
     */
    public function rattacherVente(Commande $commande, string $venteId): void
    {
        CodeReductionUtilisation::withoutGlobalScopes()
            ->where('commande_id', $commande->id)
            ->whereNull('vente_id')
            ->update(['vente_id' => $venteId]);
    }
}
