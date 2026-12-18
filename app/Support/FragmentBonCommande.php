<?php

namespace App\Support;

use App\Models\BonCommande;
use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX de la fiche « Bon de commande ».
 *
 * Réceptionner (stock + quantités reçues), envoyer, annuler ou supprimer
 * changent le statut et les lignes de la fiche : le serveur renvoie la fiche
 * re-rendue par la même vue partielle que le rendu initial.
 */
class FragmentBonCommande
{
    /** @return array<string, mixed> */
    public static function donnees(BonCommande $bon): array
    {
        $bon->load('fournisseur', 'lignes.produit', 'user', 'institut');

        return ['bon' => $bon];
    }

    /** @return array<string, mixed> */
    public static function charge(BonCommande $bon, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.bons-commande._show', self::donnees($bon))->render(),
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
