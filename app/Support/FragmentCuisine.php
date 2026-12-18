<?php

namespace App\Support;

use App\Models\RestaurantCommandeLigne;

/**
 * Réponse AJAX de l'écran « Cuisine » (KDS) : la liste des plats à préparer
 * est re-rendue, sans rechargement (l'écran reste affiché en cuisine).
 */
class FragmentCuisine
{
    /** @return array<string, mixed> */
    public static function donnees(): array
    {
        $lignes = RestaurantCommandeLigne::query()
            ->whereIn('statut', ['en_preparation', 'pret'])
            ->whereHas('commande', fn ($q) => $q->whereIn('statut', ['en_cours', 'servie']))
            ->with(['commande.tableSalle', 'commande.user'])
            ->orderBy('envoye_le')
            ->orderBy('created_at')
            ->get()
            ->groupBy('commande_id');

        return compact('lignes');
    }

    /** @return array<string, mixed> */
    public static function charge(?string $message = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.restaurant._cuisine', self::donnees())->render(),
        ];
    }
}
