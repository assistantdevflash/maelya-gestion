<?php

namespace App\Support;

use App\Models\Vente;
use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX de la fiche « Vente » (caisse).
 *
 * Annuler la vente, créer un avoir ou envoyer le sondage d'avis modifient la
 * fiche (bandeau d'annulation, avoirs listés, boutons du sondage) : le serveur
 * renvoie la fiche re-rendue par la même vue partielle que le rendu initial.
 */
class FragmentVente
{
    /**
     * @return array<string, mixed>
     */
    public static function donnees(Vente $vente): array
    {
        $vente->load([
            'items', 'client', 'user', 'codeReduction',
            'avoirs.codeReduction', 'avoirs.user',
            'annuleePar',
            'mouvementsStock.produit',
            'credit.echeances',
        ]);

        // Navigation dans l'historique : vente précédente / suivante de
        // l'établissement. L'identifiant départage deux ventes enregistrées
        // dans la même seconde.
        $precedente = Vente::where('institut_id', $vente->institut_id)
            ->where(function ($q) use ($vente) {
                $q->where('created_at', '<', $vente->created_at)
                    ->orWhere(function ($q2) use ($vente) {
                        $q2->where('created_at', $vente->created_at)
                            ->where('id', '<', $vente->id);
                    });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(['id', 'numero']);

        $suivante = Vente::where('institut_id', $vente->institut_id)
            ->where(function ($q) use ($vente) {
                $q->where('created_at', '>', $vente->created_at)
                    ->orWhere(function ($q2) use ($vente) {
                        $q2->where('created_at', $vente->created_at)
                            ->where('id', '>', $vente->id);
                    });
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->first(['id', 'numero']);

        return compact('vente', 'precedente', 'suivante');
    }

    /**
     * @return array<string, mixed>
     */
    public static function charge(Vente $vente, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.caisse._show', self::donnees($vente))->render(),
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
