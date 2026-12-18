<?php

namespace App\Support;

use App\Models\AvisClient;
use Illuminate\Http\Request;

/**
 * Réponse AJAX de la page « Avis clients » autonome (`dashboard/avis`).
 *
 * L'onglet Avis de la page « Clients » utilise, lui, `FragmentClients`
 * (`?fragment=clients`).
 */
class FragmentAvis
{
    /** @return array<string, mixed> */
    public static function donnees(Request $request): array
    {
        $statut = $request->input('statut');

        $avis = AvisClient::query()
            ->whereNotNull('repondu_le')
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->orderByDesc('repondu_le')
            ->paginate(25)
            ->withQueryString();

        return compact('avis', 'statut');
    }

    /** @return array<string, mixed> */
    public static function charge(Request $request, string $message, ?string $cible = null): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.avis._contenu', self::donnees($request))->render(),
            'cible' => $cible ? ['type' => 'avis', 'id' => $cible, 'etat' => 'modifiee'] : null,
        ];
    }
}
