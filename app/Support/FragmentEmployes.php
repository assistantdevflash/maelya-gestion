<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Réponse AJAX de la liste « Employés » : la liste (et le compteur du quota)
 * est re-rendue, la modale se referme sur le signal `maelya-ajax-succes`.
 */
class FragmentEmployes
{
    /** @return array<string, mixed> */
    public static function donnees(): array
    {
        $user = Auth::user();
        $institutId = $user->currentInstitutId();

        $employes = User::where('institut_id', $institutId)
            ->whereIn('role', ['employe', 'gerant', 'admin'])
            ->where('id', '!=', $user->id)
            ->orderBy('prenom')
            ->paginate(20);

        $abonnement = $user->abonnementActif;
        $maxEmployes = $abonnement?->plan?->max_employes;
        $nbEmployes = $employes->total();
        $limitAtteinte = $maxEmployes !== null && $nbEmployes >= $maxEmployes;

        return compact('employes', 'maxEmployes', 'nbEmployes', 'limitAtteinte');
    }

    /** @return array<string, mixed> */
    public static function charge(string $message, ?string $cible = null, string $etat = 'modifiee'): array
    {
        return [
            'ok' => true,
            'message' => $message,
            'html' => view('dashboard.employes._contenu', self::donnees())->render(),
            'cible' => $cible ? ['type' => 'employe', 'id' => $cible, 'etat' => $etat] : null,
        ];
    }

    public static function refus(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
