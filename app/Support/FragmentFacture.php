<?php

namespace App\Support;

use App\Models\Facture;
use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX de la fiche « Facture ».
 *
 * Paiements, statut, relances et pied de page modifient tous l'en-tête de la
 * fiche : le serveur renvoie la fiche re-rendue par la même vue partielle que
 * le chargement initial, la page remplace la zone sans rechargement.
 */
class FragmentFacture
{
    /** @return array<string, mixed> */
    public static function donnees(Facture $facture): array
    {
        $facture->load(['items', 'client', 'devis', 'paiements.encaisseur', 'vente', 'relances', 'avoirs']);

        return ['facture' => $facture];
    }

    /** @return array<string, mixed> */
    public static function charge(Facture $facture, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.devis-factures.factures._contenu', self::donnees($facture))->render(),
        ];
    }

    /** Refus affiché dans le bandeau de la fiche (règle métier, pas une erreur de saisie). */
    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
