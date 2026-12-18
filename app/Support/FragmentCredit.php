<?php

namespace App\Support;

use App\Models\Credit;
use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX de la fiche « Crédit ».
 *
 * Encaisser une échéance, la reporter, réaménager l'échéancier ou relancer
 * modifient la fiche entière (statut du crédit, échéancier, reste à payer,
 * reçu de paiement) : le serveur renvoie la fiche re-rendue par la même vue
 * partielle que le rendu initial.
 */
class FragmentCredit
{
    /**
     * Variables de la fiche : `$recu` / `$recuWhatsapp` viennent de la session
     * au chargement de la page, ou du paiement qui vient d'être encaissé.
     *
     * @return array<string, mixed>
     */
    public static function donnees(Credit $credit, ?string $recu = null, ?string $recuWhatsapp = null): array
    {
        $credit->load(['client', 'vente.items', 'echeances', 'paiements.encaisseur']);

        return compact('credit', 'recu', 'recuWhatsapp');
    }

    /**
     * @return array<string, mixed>
     */
    public static function charge(Credit $credit, string $message, ?string $recu = null, ?string $recuWhatsapp = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.credits._contenu', self::donnees($credit, $recu, $recuWhatsapp))->render(),
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
