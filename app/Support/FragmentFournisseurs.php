<?php

namespace App\Support;

use App\Models\Fournisseur;
use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX de la liste « Fournisseurs » : la liste est re-rendue after
 * création / modification / suppression, la modale se referme sur le signal
 * `maelya-ajax-succes`.
 */
class FragmentFournisseurs
{
    /** @return array<string, mixed> */
    public static function donnees(): array
    {
        return ['fournisseurs' => Fournisseur::orderBy('nom')->paginate(30)];
    }

    /** @return array<string, mixed> */
    public static function charge(string $message, ?string $cible = null, string $etat = 'modifiee'): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.fournisseurs._contenu', self::donnees())->render(),
            'cible' => $cible ? ['type' => 'fournisseur', 'id' => $cible, 'etat' => $etat] : null,
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
