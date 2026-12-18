<?php

namespace App\Support;

use App\Models\Devis;
use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX de la fiche « Devis ».
 *
 * La fiche entière (en-tête, statut, actions, totaux) est re-rendue : accepter
 * ou refuser un devis change le badge et fait disparaître les boutons de
 * décision. Le fragment vient de la même vue partielle que le rendu initial.
 */
class FragmentDevis
{
    /** @return array<string, mixed> */
    public static function donnees(Devis $devis): array
    {
        $devis->load(['items', 'client', 'createur', 'facture']);

        return ['devis' => $devis];
    }

    /** @return array<string, mixed> */
    public static function charge(Devis $devis, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.devis-factures.devis._contenu', self::donnees($devis))->render(),
        ];
    }

    /** Mutation qui change de page (suppression, transformation en facture). */
    public static function redirection(string $message, string $url): JsonResponse
    {
        return response()->json(['ok' => true, 'message' => $message, 'redirect' => $url]);
    }

    /** Refus affiché dans le bandeau de la fiche (règle métier, pas une erreur de saisie). */
    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
