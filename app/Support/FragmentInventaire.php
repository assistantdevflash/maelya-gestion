<?php

namespace App\Support;

use App\Models\Inventaire;
use App\Models\Produit;
use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX de la fiche « Inventaire » : valider applique les écarts au
 * stock et la fiche entière (statut, écarts réels, boutons) est re-rendue.
 */
class FragmentInventaire
{
    /** @return array<string, mixed> */
    public static function donnees(Inventaire $inventaire): array
    {
        $inventaire->load('lignes.produit', 'user');

        $stocksActuels = Produit::withoutGlobalScopes()
            ->whereIn('id', $inventaire->lignes->pluck('produit_id'))
            ->pluck('stock', 'id');

        $lignesModifiees = $inventaire->lignes->filter(
            fn ($l) => $inventaire->statut === 'en_cours'
                && (int) ($stocksActuels[$l->produit_id] ?? $l->stock_theorique) !== (int) $l->stock_theorique
        );

        return [
            'inventaire' => $inventaire,
            'stocksActuels' => $stocksActuels,
            'lignesModifiees' => $lignesModifiees,
        ];
    }

    /** @return array<string, mixed> */
    public static function charge(Inventaire $inventaire, string $message): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.inventaires._show', self::donnees($inventaire))->render(),
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
