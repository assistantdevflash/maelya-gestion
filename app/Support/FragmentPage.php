<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Réponse AJAX générique d'une page « fragment serveur ».
 *
 * La vue partielle (`dashboard.xxx._contenu`) est rendue avec les mêmes
 * variables que la page : `charge()` construit la charge utile
 * `{ ok, message, html, cible }` attendue par `maelyaAjax.page()`.
 */
class FragmentPage
{
    /**
     * @param  array<string, mixed>  $donnees
     * @param  array{type:string, id:string, etat:string}|null  $cible
     * @return array<string, mixed>
     */
    public static function charge(string $vue, array $donnees, string $message, ?array $cible = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view($vue, $donnees)->render(),
            'cible' => $cible,
        ];
    }

    /**
     * @return array{type:string, id:string, etat:string}
     */
    public static function cible(string $type, string $id, string $etat = 'modifiee'): array
    {
        return ['type' => $type, 'id' => $id, 'etat' => $etat];
    }

    /** Refus métier : 422 en JSON (message dans le bandeau), redirection sinon. */
    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
